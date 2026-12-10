<?php

namespace Tests\Feature;

use App\Console\Commands\EnvoyerProspectionRelais;
use App\Console\Commands\ProspecterRelais;
use App\Models\Listing;
use App\Models\RelaisProspect;
use App\Models\RelayPoint;
use App\Models\User;
use App\Support\ProspectionRelais;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\FormulaireRelais;
use Tests\TestCase;

/** Prospection des points relais : commerces OpenStreetMap, e-mail du site, mail de présentation. */
class ProspectionRelaisTest extends TestCase
{
    use RefreshDatabase, FormulaireRelais;

    private function fauxOpenStreetMap(): void
    {
        Http::fake([
            'overpass-api.de/*' => Http::response(['elements' => [
                ['type' => 'node', 'id' => 1, 'lat' => -21.3, 'lon' => 55.4, 'tags' => [
                    'shop' => 'tobacco', 'name' => 'Tabac du Port', 'addr:city' => 'Saint-Pierre', 'addr:street' => 'Rue Désiré Barquisseau',
                    'phone' => '0262 11 22 33', 'email' => 'tabacduport@exemple-re.fr',
                ]],
                ['type' => 'way', 'id' => 2, 'center' => ['lat' => -21.0, 'lon' => 55.3], 'tags' => [
                    'shop' => 'laundry', 'name' => 'Laverie Bleue', 'addr:city' => 'Saint-Paul', 'website' => 'laverie-bleue.re',
                ]],
                ['type' => 'node', 'id' => 3, 'lat' => -21.1, 'lon' => 55.5, 'tags' => ['amenity' => 'fuel', 'name' => 'Station Relais Déjà']],
                ['type' => 'node', 'id' => 4, 'lat' => -21.1, 'lon' => 55.5, 'tags' => ['shop' => 'convenience']], // sans nom : ignoré
            ]]),
            'laverie-bleue.re/*' => Http::response('<html><a href="mailto:contact@laverie-bleue.re">Écrivez-nous</a><img src="logo@2x.png"></html>'),
            'laverie-bleue.re' => Http::response('<html><a href="mailto:contact@laverie-bleue.re">Écrivez-nous</a></html>'),
        ]);
    }

    public function test_import_sans_doublon_et_email_du_site(): void
    {
        $this->fauxOpenStreetMap();
        RelayPoint::create(['name' => 'Station Relais Déjà', 'territoire' => 'La Réunion', 'address' => '1 rue', 'city' => 'Saint-Denis', 'is_active' => true]);

        $r = ProspectionRelais::importer('La Réunion');
        $this->assertSame(['trouves' => 4, 'nouveaux' => 3], $r);
        // Une deuxième recherche ne crée pas de doublon.
        $this->assertSame(0, ProspectionRelais::importer('La Réunion')['nouveaux']);

        $tabac = RelaisProspect::where('nom', 'Tabac du Port')->firstOrFail();
        $this->assertSame('tabacduport@exemple-re.fr', $tabac->email);
        $this->assertSame('Saint-Pierre', $tabac->ville);
        $this->assertSame('relais', RelaisProspect::where('nom', 'Station Relais Déjà')->value('statut'));

        $this->assertSame(1, ProspectionRelais::chercherEmails());
        $this->assertSame('contact@laverie-bleue.re', RelaisProspect::where('nom', 'Laverie Bleue')->value('email'));
    }

    public function test_emails_invalides_ecartes(): void
    {
        $this->assertNull(ProspectionRelais::emailValide('logo@2x.png'));
        $this->assertNull(ProspectionRelais::emailValide('nom@example.com'));
        $this->assertNull(ProspectionRelais::emailValide('pas-un-email'));
        $this->assertSame('boutique@commerce.re', ProspectionRelais::emailValide(' Boutique@Commerce.re. '));
    }

    public function test_envoi_par_ville_la_plus_demandee_plafond_et_desinscription(): void
    {
        Mail::fake();
        config()->set('relais.prospection_par_jour', 1);
        $vendeur = User::create(['name' => 'Lea', 'email' => 'lea@ex.com', 'password' => bcrypt('secret1234'), 'territoire' => 'La Réunion']);
        Listing::create(['user_id' => $vendeur->id, 'title' => 'Robe', 'description' => 'Description de test assez longue.', 'price' => 10,
            'status' => 'published', 'listing_type' => 'achat', 'territoire' => 'La Réunion', 'pickup_city' => 'Saint-Paul']);

        $calme = RelaisProspect::create(['source_id' => 'osm:node/10', 'nom' => 'Épicerie Calme', 'ville' => 'Cilaos', 'territoire' => 'La Réunion', 'email' => 'calme@commerce.re']);
        $demandee = RelaisProspect::create(['source_id' => 'osm:node/11', 'nom' => 'Laverie Bleue', 'ville' => 'Saint-Paul', 'territoire' => 'La Réunion', 'email' => 'bleue@commerce.re']);

        $this->artisan('relais:prospection-envoyer')->assertSuccessful();

        // Plafond de 1 : seule la ville où il y a des annonces est contactée.
        $this->assertSame('contacte', $demandee->fresh()->statut);
        $this->assertSame('nouveau', $calme->fresh()->statut);
        $this->assertSame(1, ProspectionRelais::envoyesAujourdhui());
        $this->assertFalse(ProspectionRelais::envoyer($calme->fresh()));
        // Jamais deux fois le même commerce.
        config()->set('relais.prospection_par_jour', 10);
        $this->assertFalse(ProspectionRelais::envoyer($demandee->fresh()));

        // Lien « Ne plus être contacté ».
        $this->get(route('relais.prospection.desinscription', $calme->jeton))->assertOk()->assertSee('C’est noté', false);
        $this->assertSame('desinscrit', $calme->fresh()->statut);
        $this->assertFalse(ProspectionRelais::envoyer($calme->fresh()));
    }

    public function test_le_mail_contient_l_offre_et_le_lien_de_desinscription(): void
    {
        $p = RelaisProspect::create(['source_id' => 'osm:node/12', 'nom' => 'Tabac du Port', 'ville' => 'Saint-Pierre', 'territoire' => 'La Réunion', 'email' => 'tabac@commerce.re']);

        $html = view('emails.prospection-relais', [
            'p' => $p, 'commission' => 1.0, 'garde' => 10, 'lienPartenaire' => route('relay.partner'),
            'lienDesinscription' => route('relais.prospection.desinscription', $p->jeton), 'contact' => config('partenaires.contact'),
        ])->render();

        $this->assertStringContainsString('Tabac du Port', $html);
        $this->assertStringContainsString('1 € par colis', $html);
        $this->assertStringContainsString('Ne plus être contacté', $html);
        $this->assertStringContainsString($p->jeton, $html);
    }

    public function test_pause_et_recherche_demandee_depuis_l_admin(): void
    {
        Mail::fake();
        RelaisProspect::create(['source_id' => 'osm:node/13', 'nom' => 'Presse', 'ville' => 'Saint-Denis', 'territoire' => 'La Réunion', 'email' => 'presse@commerce.re']);

        Cache::forever(EnvoyerProspectionRelais::PAUSE, true);
        $this->artisan('relais:prospection-envoyer')->assertSuccessful();
        $this->assertSame(0, ProspectionRelais::envoyesAujourdhui());
        // Le bouton de l'admin envoie quand même.
        $this->artisan('relais:prospection-envoyer', ['--force' => true])->assertSuccessful();
        $this->assertSame(1, ProspectionRelais::envoyesAujourdhui());

        // Sans demande, la vérification de chaque minute ne fait rien.
        $this->fauxOpenStreetMap();
        $this->artisan('relais:prospects', ['--si-demande' => true])->assertSuccessful();
        Http::assertNothingSent();

        Cache::put(ProspecterRelais::DEMANDE, 'La Réunion', now()->addHour());
        $this->artisan('relais:prospects', ['--si-demande' => true])->assertSuccessful();
        $this->assertTrue(RelaisProspect::where('nom', 'Tabac du Port')->exists());
        $this->assertNull(Cache::get(ProspecterRelais::DEMANDE));
    }

    public function test_demande_triable_ville_retrouvee_par_la_position(): void
    {
        $vendeur = User::create(['name' => 'Lea', 'email' => 'lea@ex.com', 'password' => bcrypt('secret1234'), 'territoire' => 'La Réunion']);
        foreach (['St Pierre', 'Saint-Pierre', 'saint pierre'] as $ville) {
            Listing::create(['user_id' => $vendeur->id, 'title' => 'Robe', 'description' => 'Description de test assez longue.', 'price' => 10,
                'status' => 'published', 'listing_type' => 'achat', 'territoire' => 'La Réunion', 'pickup_city' => $ville]);
        }
        // Commerce sans adresse, situé près du centre de Saint-Pierre.
        $sansVille = RelaisProspect::create(['source_id' => 'osm:node/20', 'nom' => 'Supérette du front de mer', 'territoire' => 'La Réunion', 'latitude' => -21.340, 'longitude' => 55.480]);
        $ailleurs = RelaisProspect::create(['source_id' => 'osm:node/21', 'nom' => 'Épicerie Cilaos', 'ville' => 'Cilaos', 'territoire' => 'La Réunion']);

        ProspectionRelais::recalculerDemande();

        $this->assertSame('Saint-Pierre', $sansVille->fresh()->ville);
        $this->assertSame(3, $sansVille->fresh()->demande);
        $this->assertSame(0, $ailleurs->fresh()->demande);
        $this->assertSame(['Supérette du front de mer', 'Épicerie Cilaos'], RelaisProspect::orderByDesc('demande')->pluck('nom')->all());
    }

    public function test_clic_parcours_et_formulaire(): void
    {
        Mail::fake();
        $p = RelaisProspect::create(['source_id' => 'osm:node/30', 'nom' => 'Tabac du Port', 'ville' => 'Saint-Pierre', 'territoire' => 'La Réunion', 'email' => 'tabac@commerce.re']);
        $this->assertTrue(ProspectionRelais::envoyer($p->fresh()));

        $this->get(route('relais.prospection.clic', $p->jeton))->assertRedirect();
        $this->get(route('relay.partner'))->assertOk()->assertSee('data-suivi-formulaire', false)->assertSee(route('relais.prospection.action'), false);
        $this->post(route('relais.prospection.action'), ['a' => 'devenir'])->assertNoContent();
        $this->post(route('relais.prospection.action'), ['a' => 'pirate'])->assertNoContent();
        $this->get(route('relay.charte'))->assertOk();

        $p->refresh();
        $this->assertNotNull($p->clique_at);
        $this->assertSame(1, $p->nb_clics);
        $this->assertSame([
            '✉️ A cliqué sur le bouton du mail',
            '📄 Page « Devenir point relais »',
            '👉 A touché « Devenir partenaire »',
            '📄 Charte des points relais',
        ], collect($p->parcours)->pluck('e')->all());

        \Illuminate\Support\Facades\Storage::fake('public');
        $this->annuairesPublics();
        $this->post(route('relay.partner.contact'), $this->formulaireRelais(['email' => 'jean@autre.re']))->assertRedirect()->assertSessionHasNoErrors();
        $p->refresh();
        $this->assertSame('interesse', $p->statut);
        $this->assertNotNull($p->formulaire_at);
        $this->assertSame('✅ A envoyé le formulaire « Devenir partenaire »', collect($p->parcours)->last()['e']);

        // Un visiteur ordinaire n'est pas suivi.
        $this->flushSession();
        $this->get(route('relay.partner'))->assertOk()->assertDontSee(route('relais.prospection.action'), false);
    }

    public function test_page_admin(): void
    {
        $admin = User::create(['name' => 'Admin', 'email' => 'cabinet@taochyconsulting.fr', 'password' => bcrypt('secret1234'), 'territoire' => 'La Réunion']);
        RelaisProspect::create(['source_id' => 'osm:node/14', 'nom' => 'Laverie Bleue', 'ville' => 'Saint-Paul', 'territoire' => 'La Réunion', 'email' => 'bleue@commerce.re', 'type' => 'laundry']);

        $this->actingAs($admin)->get('/admin/relais-prospects')->assertOk()
            ->assertSee('Laverie Bleue')->assertSee('Laverie')->assertSee('Rechercher des commerces');
    }

    public function test_le_bouton_dit_pourquoi_aucun_mail_n_est_parti(): void
    {
        Mail::fake();
        config()->set('relais.prospection_par_jour', 1);

        // Personne à contacter : un commerce sans e-mail, un déjà contacté.
        RelaisProspect::create(['source_id' => 'osm:node/20', 'nom' => 'Sans Mail', 'ville' => 'Le Port', 'territoire' => 'La Réunion']);
        $deja = RelaisProspect::create(['source_id' => 'osm:node/21', 'nom' => 'Déjà Vu', 'ville' => 'Le Port', 'territoire' => 'La Réunion', 'email' => 'vu@commerce.re']);
        $deja->forceFill(['statut' => 'contacte', 'contacte_at' => now()->subDays(3)])->save();

        $this->artisan('relais:prospection-envoyer', ['--force' => true])->assertSuccessful();
        $bilan = Cache::get(EnvoyerProspectionRelais::BILAN);
        $this->assertSame('personne', $bilan['cause']);
        $raison = ProspectionRelais::raisonAucunEnvoi($bilan);
        $this->assertStringContainsString('Aucun commerce à contacter', $raison);
        $this->assertStringContainsString('1 ont déjà été contactés', $raison);
        $this->assertStringContainsString('1 n’ont pas d’e-mail', $raison);

        // Plafond du jour atteint (envois automatiques de la journée).
        RelaisProspect::create(['source_id' => 'osm:node/22', 'nom' => 'Nouveau', 'ville' => 'Le Port', 'territoire' => 'La Réunion', 'email' => 'nouveau@commerce.re'])
            ->forceFill(['statut' => 'contacte', 'contacte_at' => now()])->save();
        RelaisProspect::create(['source_id' => 'osm:node/23', 'nom' => 'Autre', 'ville' => 'Le Port', 'territoire' => 'La Réunion', 'email' => 'autre@commerce.re']);
        $this->artisan('relais:prospection-envoyer', ['--force' => true])->assertSuccessful();
        $bilan = Cache::get(EnvoyerProspectionRelais::BILAN);
        $this->assertSame('plafond', $bilan['cause']);
        $this->assertStringContainsString('Plafond du jour atteint : 1 mail(s)', ProspectionRelais::raisonAucunEnvoi($bilan));
    }

    public function test_erreur_du_serveur_mail_racontee_sans_adresse(): void
    {
        $e = new \RuntimeException('Expected response code 250 but got 550 for <bleue@commerce.re>: mailbox full');
        $lisible = ProspectionRelais::erreurLisible($e);
        $this->assertStringNotContainsString('bleue@commerce.re', $lisible);
        $this->assertStringContainsString('550', $lisible);
        $this->assertStringContainsString('refusé 2 envoi(s)', ProspectionRelais::raisonAucunEnvoi(['cause' => 'serveur', 'erreurs' => 2, 'erreur' => $lisible]));
    }

    public function test_email_masque_trouve_sur_les_mentions_legales(): void
    {
        Http::fake([
            'commerce-test.re/mentions-legales' => Http::response('<p>Écrire à : boutique [at] commerce-test [dot] re</p>'),
            '*' => Http::response('<p>Bienvenue</p>'),
        ]);

        $this->assertSame('boutique@commerce-test.re', ProspectionRelais::emailDuSite('commerce-test.re'));
    }

    public function test_nouveaux_types_de_commerces_demandes_a_la_carte(): void
    {
        $this->assertArrayHasKey('shoe_repair', ProspectionRelais::TYPES);
        $this->assertArrayHasKey('hairdresser', ProspectionRelais::TYPES);
        Http::fake(['*' => Http::response(['elements' => []])]);
        ProspectionRelais::importer('La Réunion');
        Http::assertSent(fn ($r) => str_contains((string) $r['data'], 'shoe_repair') && str_contains((string) $r['data'], 'hairdresser'));
    }

    public function test_serveur_de_carte_en_panne_on_passe_au_suivant(): void
    {
        Http::fake([
            'overpass-api.de/*' => Http::response('', 504),
            'overpass.private.coffee/*' => Http::response('<html>Error: runtime error</html>'),
            'maps.mail.ru/*' => Http::response(['elements' => [
                ['type' => 'node', 'id' => 50, 'lat' => -21.3, 'lon' => 55.4, 'tags' => ['shop' => 'tobacco', 'name' => 'Tabac Secours']],
            ]]),
        ]);

        $this->assertSame(['trouves' => 1, 'nouveaux' => 1], ProspectionRelais::importer('La Réunion'));
        Http::assertSent(fn ($r) => str_contains((string) $r['data'], '(-21.4,55.2,-20.85,55.85)'));
    }

    public function test_tous_les_serveurs_en_panne_message_clair(): void
    {
        Http::fake(['*' => Http::response('', 429)]);

        try {
            ProspectionRelais::importer('Martinique');
            $this->fail('Une erreur était attendue.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('overpass-api.de HTTP 429', $e->getMessage());
        }
    }
}
