<?php

namespace Tests\Feature;

use App\Filament\Resources\CandidaturesRelais\Pages\ListCandidaturesRelais;
use App\Mail\RelaisMail;
use App\Models\CandidatureRelais;
use App\Models\RelayPoint;
use App\Models\User;
use App\Support\ValidationRelais;
use App\Support\VerificationRelais;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\FormulaireRelais;
use Tests\TestCase;

/**
 * Campagne « Devenir point relais » automatisée à 90 % :
 * candidature complète → vérifications automatiques → Emmanuel valide en un
 * clic → le commerçant reçoit son accès → il accepte la charte → son point
 * relais apparaît tout seul sur la carte.
 */
class PointRelaisAutomatiqueTest extends TestCase
{
    use RefreshDatabase, FormulaireRelais;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Mail::fake();
    }

    private function admin(): User
    {
        return User::create(['name' => 'Emmanuel', 'email' => 'cabinet@taochyconsulting.fr', 'password' => bcrypt('secret1234'), 'territoire' => 'La Réunion', 'email_verified_at' => now()]);
    }

    private function candidater(array $autres = []): CandidatureRelais
    {
        $this->post(route('relay.partner.contact'), $this->formulaireRelais($autres))->assertSessionHasNoErrors();

        return CandidatureRelais::latest('id')->firstOrFail();
    }

    public function test_la_page_parle_au_commercant_sans_la_carte_de_la_reunion(): void
    {
        $this->get(route('relay.partner'))
            ->assertOk()
            ->assertSee('Des clients en plus qui poussent votre porte.')
            ->assertSee('data-simulateur', false)
            ->assertSee('name="siret"', false)
            ->assertSee('name="photo_devanture"', false)
            ->assertSee('horaires[samedi][m1]', false)
            ->assertDontSee('relay-users-map.png', false);
    }

    public function test_la_candidature_est_enregistree_verifiee_et_le_commercant_recoit_un_accuse(): void
    {
        $this->annuairesPublics();

        $c = $this->candidater();

        $this->assertSame('a_valider', $c->statut);
        $this->assertSame('73282932000074', $c->siret);
        Storage::disk('public')->assertExists($c->photo_devanture);
        Storage::disk('public')->assertExists($c->photo_stockage);
        $this->assertSame([['08:30', '12:00'], ['14:00', '18:00']], $c->horaires_semaine['samedi']);
        $this->assertArrayNotHasKey('dimanche', $c->horaires_semaine);
        $this->assertNotNull($c->charte_lue_at);

        // Vérifications automatiques faites : tout est conforme.
        $this->assertSame('conforme', $c->verdict, VerificationRelais::resume($c));
        $this->assertSame('TABAC DU PORT', $c->raison_sociale);
        $this->assertEqualsWithDelta(-21.01, $c->latitude, 0.001);

        Mail::assertSent(RelaisMail::class, fn ($m) => $m->vue === 'candidature-recue' && $m->hasTo('jean@tabacduport.re'));
    }

    public function test_horaires_insuffisants_ou_entreprise_fermee_sont_signales(): void
    {
        $this->annuairesPublics('F');

        $c = $this->candidater([
            'horaires' => ['samedi' => ['m1' => '', 'm2' => '', 'a1' => '', 'a2' => ''], 'vendredi' => ['m1' => '', 'm2' => '', 'a1' => '', 'a2' => '']],
        ]);

        $this->assertSame('non_conforme', $c->verdict);
        $this->assertFalse($c->verifications['siret']['ok']);
        $this->assertStringContainsString('FERMÉ', $c->verifications['siret']['detail']);
        $this->assertFalse($c->verifications['horaires']['ok']);
        $this->assertStringContainsString('fermé le samedi', $c->verifications['horaires']['detail']);
    }

    public function test_annuaire_injoignable_donne_a_regarder_sans_bloquer(): void
    {
        Http::fake(['*' => Http::response('', 503)]);

        $c = $this->candidater();

        $this->assertSame('a_regarder', $c->verdict);
        $this->assertNull($c->verifications['siret']['ok']);
        $this->assertNull($c->verifications['adresse']['ok']);
    }

    public function test_un_siret_invalide_est_refuse_par_le_formulaire_ou_les_verifications(): void
    {
        $this->assertTrue(VerificationRelais::siretValide('73282932000074'));
        $this->assertFalse(VerificationRelais::siretValide('73282932000075'));
        $this->assertFalse(VerificationRelais::siretValide('123'));

        $this->post(route('relay.partner.contact'), $this->formulaireRelais(['siret' => '12']))->assertSessionHasErrors('siret');
        $this->post(route('relay.partner.contact'), $this->formulaireRelais(['code_postal' => '75001']))->assertSessionHasErrors('code_postal');
    }

    public function test_valider_cree_le_compte_le_point_relais_cache_et_envoie_l_acces(): void
    {
        $this->annuairesPublics();
        $c = $this->candidater();

        $point = ValidationRelais::valider($c);
        $c->refresh();

        $this->assertFalse($point->is_active, 'Caché tant que la charte n’est pas acceptée.');
        $this->assertSame('Tabac du Port', $point->name);
        $this->assertSame('73282932000074', $point->siret);
        $this->assertSame('validee', $c->statut);
        $this->assertTrue($c->compte_cree);
        $gerant = User::where('email', 'jean@tabacduport.re')->firstOrFail();
        $this->assertSame($gerant->id, $point->manager_user_id);

        $lien = null;
        Mail::assertSent(RelaisMail::class, function ($m) use (&$lien) {
            $lien = $m->donnees['lien'] ?? null;

            return $m->vue === 'bienvenue' && $m->hasTo('jean@tabacduport.re');
        });

        // Le lien de l'e-mail connecte le commerçant et ouvre son espace relais.
        $this->get($lien)->assertRedirect(route('account.relay.dashboard'));
        $this->assertAuthenticatedAs($gerant);
        $this->assertNotNull($gerant->fresh()->email_verified_at);
        $this->get(route('account.relay.dashboard'))->assertOk()->assertSee('Bienvenue')->assertSee('Accepte la charte');

        // Il accepte la charte : le point relais apparaît sur la carte, sans Emmanuel.
        $this->post(route('account.relay.charte'), ['accepte' => '1'])->assertRedirect();
        $this->assertTrue($point->fresh()->is_active);
        $this->assertSame('point_relais_cree', $c->fresh()->statut);
    }

    public function test_un_lien_d_acces_falsifie_ou_d_un_admin_ne_connecte_personne(): void
    {
        $this->annuairesPublics();
        $c = $this->candidater();
        ValidationRelais::valider($c);

        $this->get(route('relay.acces', ['candidature' => $c->id]))->assertForbidden(); // pas signé
        $this->assertGuest();

        // Candidature avec l'e-mail d'un administrateur : jamais de connexion automatique.
        $admin = $this->admin();
        $c->relayPoint->forceFill(['manager_user_id' => $admin->id])->save();
        $this->get(ValidationRelais::lienAcces($c))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_refuser_et_demander_une_precision_previennent_le_commercant(): void
    {
        $this->annuairesPublics();
        $c = $this->candidater();

        ValidationRelais::preciser($c, 'La photo du coin stockage est floue.');
        $this->assertSame('infos_attendues', $c->fresh()->statut);
        Mail::assertSent(RelaisMail::class, fn ($m) => $m->vue === 'precision' && $m->donnees['message'] === 'La photo du coin stockage est floue.');

        ValidationRelais::refuser($c, 'Fermé le samedi.');
        $this->assertSame('refusee', $c->fresh()->statut);
        $this->assertSame('Fermé le samedi.', $c->fresh()->motif_refus);
        Mail::assertSent(RelaisMail::class, fn ($m) => $m->vue === 'refus');
        $this->assertSame(0, RelayPoint::count());
    }

    public function test_rappel_automatique_si_la_charte_n_est_pas_acceptee(): void
    {
        $this->annuairesPublics();
        $c = $this->candidater();
        ValidationRelais::valider($c);

        $this->artisan('relais:relancer-chartes')->assertSuccessful();
        Mail::assertNotSent(RelaisMail::class, fn ($m) => $m->vue === 'relance-charte'); // trop tôt

        $c->forceFill(['decision_at' => now()->subDays(4)])->save();
        $this->artisan('relais:relancer-chartes')->assertSuccessful();
        $this->artisan('relais:relancer-chartes')->assertSuccessful(); // une seule fois
        Mail::assertSent(RelaisMail::class, fn ($m) => $m->vue === 'relance-charte');
        $this->assertSame(1, Mail::sent(RelaisMail::class, fn ($m) => $m->vue === 'relance-charte')->count());
    }

    public function test_l_admin_voit_le_dossier_et_valide_en_un_clic(): void
    {
        $this->annuairesPublics();
        $c = $this->candidater();
        $this->actingAs($this->admin());

        $this->get('/admin/candidatures-relais')->assertOk()->assertSee('Tabac du Port')->assertSee('Tout est conforme');

        // Le dossier : verdict, détail des vérifications, photos, horaires.
        $dossier = view('filament.candidatures-relais.dossier', ['c' => $c->fresh()])->render();
        $this->assertStringContainsString('Vérifications automatiques', $dossier);
        $this->assertStringContainsString('SIRET et entreprise active', $dossier);
        $this->assertStringContainsString('08:30 – 12:00', $dossier);
        $this->assertStringContainsString(Storage::disk('public')->url($c->photo_devanture), $dossier);
        Livewire::test(ListCandidaturesRelais::class)->assertTableActionVisible('dossier', $c)->assertTableActionVisible('valider', $c)->assertTableActionHidden('creerRelais', $c);

        Livewire::test(ListCandidaturesRelais::class)
            ->callTableAction('valider', $c)
            ->assertHasNoTableActionErrors();

        $this->assertSame('validee', $c->fresh()->statut);
        $this->assertSame(1, RelayPoint::count());
    }
}
