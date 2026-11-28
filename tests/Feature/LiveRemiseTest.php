<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\LiveEnchere;
use App\Models\LiveSession;
use App\Models\RelayPoint;
use App\Models\Transaction;
use App\Models\User;
use App\Support\LiveEncheres;
use App\Support\LiveRemise;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Remise des articles gagnés en live : rendez-vous, point relais, livraison
 * par le vendeur (gratuite ou payante, une seule fois par live). Montants vérifiés.
 */
class LiveRemiseTest extends TestCase
{
    use RefreshDatabase;

    private User $vendeuse;

    private LiveSession $live;

    private object $banque;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['live.encheres_ouvert' => true, 'live.ouvert_a_tous' => true, 'features.defer_kyc' => true, 'features.relay_points' => true,
            'pricing.relay_fee' => 3.00, 'pricing.relay_merchant_fee' => 1.00]);
        Carbon::setTestNow(Carbon::parse('2026-11-28 18:00:00'));

        $this->banque = new class extends \App\Services\StripePaymentIntentService
        {
            public array $debits = [];

            public function debiterHorsSession(int $amountCents, string $customerId, string $paymentMethodId, array $metadata, ?string $email = null): array
            {
                $this->debits[] = $amountCents;

                return ['ok' => true, 'pi' => 'pi_' . count($this->debits), 'raison' => null];
            }
        };
        $this->app->instance(\App\Services\StripePaymentIntentService::class, $this->banque);

        $this->vendeuse = User::create(['name' => 'Mélissa', 'email' => 'm@ex.com', 'password' => bcrypt('secret1234'), 'territoire' => 'La Réunion']);
        $this->live = LiveSession::create(['user_id' => $this->vendeuse->id, 'titre' => 'Vide-dressing', 'statut' => 'en_direct', 'demarre_at' => now()]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function acheteur(string $nom = 'Kevin'): User
    {
        $u = User::create(['name' => $nom, 'email' => strtolower($nom) . '@ex.com', 'password' => bcrypt('secret1234'), 'territoire' => 'La Réunion']);
        $u->forceFill(['encheres_conditions_at' => now(), 'stripe_customer_id' => 'cus_' . $u->id,
            'encheres_carte_pm' => 'pm_' . $u->id, 'encheres_carte_libelle' => 'Visa ••4242'])->save();

        return $u;
    }

    private function article(string $titre): Listing
    {
        $a = Listing::create([
            'user_id' => $this->vendeuse->id, 'title' => $titre, 'description' => 'Description de test assez longue.',
            'price' => 30, 'currency' => 'EUR', 'listing_type' => 'achat', 'status' => 'published', 'territoire' => 'La Réunion',
        ]);
        $a->forceFill(['requires_online_payment' => true])->save();
        $this->live->articles()->attach($a->id, ['ordre' => 0, 'visible' => true, 'mode' => 'enchere']);

        return $a;
    }

    /** Lance, fait gagner $user à $centimes, le vendeur accepte → vente. */
    private function gagner(Listing $a, User $user, int $centimes): Transaction
    {
        $e = LiveEncheres::lancer($this->live, $a, 1000, 100, 30, false);
        $this->assertTrue(LiveEncheres::encherir($e, $user, $centimes)['ok']);
        Carbon::setTestNow(now()->addSeconds(31));
        LiveEncheres::accepter($e);
        $e->refresh();
        $this->assertSame('payee', $e->statut, 'Ajout au panier du live attendu (' . $e->debit_echec . ')');

        return Transaction::findOrFail($e->transaction_id);
    }

    /** Fin du live : chaque panier est débité en une fois. */
    private function finDuLive(): void
    {
        \App\Support\AchatCarteLive::payerFinDeLive($this->live);
    }

    private function relais(): RelayPoint
    {
        return RelayPoint::create(['name' => 'Épicerie Chez Paul', 'territoire' => 'La Réunion', 'address' => '1 rue du Port', 'postal_code' => '97410', 'city' => 'Saint-Pierre', 'is_active' => true]);
    }

    public function test_sans_choix_de_remise_on_ne_peut_pas_encherir(): void
    {
        $this->live->forceFill(['remise_rdv_lieu' => 'Parking du port', 'remise_rdv_quand' => 'Samedi 10h-12h'])->save();
        $kevin = $this->acheteur();
        $this->assertSame('remise', LiveEncheres::refus($kevin, $this->live));

        $this->assertNotNull(LiveRemise::choisir($this->live, $kevin, ['mode' => 'livraison']), 'Mode non proposé : refusé.');
        $this->assertNull(LiveRemise::choisir($this->live, $kevin, ['mode' => 'rdv']));
        $this->assertNull(LiveEncheres::refus($kevin, $this->live));
    }

    public function test_rendez_vous_prix_annonce_frais_au_vendeur(): void
    {
        $this->live->forceFill(['remise_rdv_lieu' => 'Parking du port', 'remise_rdv_quand' => 'Samedi 10h-12h'])->save();
        $kevin = $this->acheteur();
        LiveRemise::choisir($this->live, $kevin, ['mode' => 'rdv']);

        $t = $this->gagner($this->article('Sac'), $kevin, 2000);
        $this->finDuLive();
        $this->assertSame([2000], $this->banque->debits, 'L’acheteur paie 20 €, le prix annoncé.');
        $this->assertSame('hand_delivery', $t->delivery_method);
        $this->assertSame('Parking du port — Samedi 10h-12h', $t->hand_delivery_location);
        $this->assertEquals(17.70, (float) $t->seller_amount);
    }

    public function test_point_relais_avec_frais_et_liste_visible(): void
    {
        $point = $this->relais();
        RelayPoint::create(['name' => 'Autre île', 'territoire' => 'Martinique', 'city' => 'Fort-de-France', 'is_active' => true]);
        $this->live->forceFill(['remise_relais' => true])->save();

        $points = LiveRemise::pointsRelais($this->live);
        $this->assertSame(['Épicerie Chez Paul'], $points->pluck('name')->all(), 'Seulement les relais de l’île du vendeur.');

        $kevin = $this->acheteur();
        $this->assertNotNull(LiveRemise::choisir($this->live, $kevin, ['mode' => 'relais', 'relay_point_id' => 999]));
        $this->assertNull(LiveRemise::choisir($this->live, $kevin, ['mode' => 'relais', 'relay_point_id' => $point->id]));

        $t = $this->gagner($this->article('Sac'), $kevin, 2000);
        $t2 = $this->gagner($this->article('Robe'), $kevin, 1000);
        $this->finDuLive();
        // Un seul débit : 20 € + 3 € de point relais, puis 10 € (relais déjà payé).
        $this->assertSame([3300], $this->banque->debits);
        $this->assertEquals(0.00, (float) $t2->relay_fee, 'Point relais compté une fois par live.');
        $this->assertSame($t->relay_pickup_code, $t2->relay_pickup_code, 'Un seul code de retrait pour tout le colis.');
        $this->assertSame('relay', $t->delivery_method);
        $this->assertSame($point->id, $t->relay_point_id);
        $this->assertSame('awaiting_deposit', $t->relay_status);
        $this->assertSame(6, strlen((string) $t->relay_pickup_code));
        $this->assertEquals(3.00, (float) $t->relay_fee);
        $this->assertEquals(1.00, (float) $t->relay_merchant_fee);
        $this->assertEquals(17.70, (float) $t->seller_amount, 'La vendeuse touche 20 € − (2 € + 0,30 €).');
    }

    public function test_livraison_payante_une_seule_fois_par_live(): void
    {
        $this->live->forceFill(['remise_livraison' => true, 'remise_livraison_prix' => 5, 'remise_livraison_zone' => 'Sud'])->save();
        $kevin = $this->acheteur();
        $this->assertNotNull(LiveRemise::choisir($this->live, $kevin, ['mode' => 'livraison', 'nom' => 'Kevin']), 'Adresse obligatoire.');
        $this->assertNull(LiveRemise::choisir($this->live, $kevin, ['mode' => 'livraison', 'nom' => 'Kevin Payet',
            'telephone' => '0692000000', 'adresse' => '3 chemin des Letchis', 'code_postal' => '97410', 'ville' => 'Saint-Pierre']));

        $t1 = $this->gagner($this->article('Sac'), $kevin, 2000);
        $t2 = $this->gagner($this->article('Robe'), $kevin, 1000);

        $this->assertSame([], $this->banque->debits, 'Rien pendant le live.');
        $this->finDuLive();
        // UN débit : 1er article 20 + 5 € de livraison ; 2e : 10 €, livraison déjà comptée.
        $this->assertSame([3500], $this->banque->debits);
        [$t1, $t2] = [$t1->fresh(), $t2->fresh()];
        $this->assertSame('paid', $t2->status);
        $this->assertNotNull($t1->lot_id, 'Les deux articles forment une seule commande.');
        $this->assertSame($t1->lot_id, $t2->lot_id);
        $this->assertSame('pi_1', $t2->stripe_payment_intent_id);
        $this->assertSame('livraison_pro', $t1->delivery_method);
        $this->assertSame('3 chemin des Letchis', $t1->shipping_address_line1);
        $this->assertEquals(5.00, (float) $t1->shipping_fee);
        $this->assertEquals(22.70, (float) $t1->seller_amount, 'La livraison revient à la vendeuse qui livre.');
        $this->assertEquals(0.00, (float) $t2->shipping_fee);
        $this->assertEquals(8.70, (float) $t2->seller_amount);
    }

    public function test_livraison_offerte(): void
    {
        $this->live->forceFill(['remise_livraison' => true, 'remise_livraison_prix' => 0])->save();
        $kevin = $this->acheteur();
        LiveRemise::choisir($this->live, $kevin, ['mode' => 'livraison', 'nom' => 'Kevin', 'telephone' => '0692',
            'adresse' => '3 chemin des Letchis', 'code_postal' => '97410', 'ville' => 'Saint-Pierre']);

        $t = $this->gagner($this->article('Sac'), $kevin, 2000);
        $this->finDuLive();
        $this->assertSame([2000], $this->banque->debits);
        $this->assertEquals(0.00, (float) $t->shipping_fee);
        $this->assertStringContainsString('Livraison offerte', LiveRemise::resume($this->live));
    }

    public function test_parcours_http_reglages_vendeur_et_choix_acheteur(): void
    {
        $point = $this->relais();
        $this->actingAs($this->vendeuse)->post(route('live.remise.reglages', $this->live), [
            'remise_rdv' => '1', 'remise_rdv_lieu' => 'Parking du port', 'remise_rdv_quand' => 'Samedi 10h',
            'remise_relais' => '1', 'remise_livraison' => '1', 'remise_livraison_prix' => '4.5',
        ])->assertRedirect();
        $live = $this->live->fresh();
        $this->assertSame(['rdv', 'relais', 'livraison'], array_keys(LiveRemise::modes($live)));
        $this->assertEquals(4.5, (float) $live->remise_livraison_prix);

        $kevin = $this->acheteur();
        $this->actingAs($kevin)->post(route('live.remise.reglages', $this->live), ['remise_relais' => '1'])->assertForbidden();
        $this->actingAs($kevin)->postJson(route('live.remise', $this->live), ['mode' => 'relais'])->assertStatus(422);
        $this->actingAs($kevin)->postJson(route('live.remise', $this->live), ['mode' => 'relais', 'relay_point_id' => $point->id])
            ->assertOk()->assertJsonPath('choix', '📦 Point relais : Épicerie Chez Paul, Saint-Pierre');

        // Le live affiche les points relais avant d'enchérir.
        $this->actingAs($kevin)->get(route('live.show', $this->live))->assertOk()->assertSee('Épicerie Chez Paul')->assertSee('Parking du port');
    }

    public function test_creation_du_live_avec_mode_de_vente(): void
    {
        $this->vendeuse->forceFill(['live_autorise' => true])->save();
        $a = Listing::create(['user_id' => $this->vendeuse->id, 'title' => 'Sac', 'description' => 'Description de test assez longue.',
            'price' => 30, 'currency' => 'EUR', 'listing_type' => 'achat', 'status' => 'published', 'territoire' => 'La Réunion']);
        $b = Listing::create(['user_id' => $this->vendeuse->id, 'title' => 'Robe', 'description' => 'Description de test assez longue.',
            'price' => 20, 'currency' => 'EUR', 'listing_type' => 'achat', 'status' => 'published', 'territoire' => 'La Réunion']);

        $this->actingAs($this->vendeuse)->get(route('live.create'))->assertOk()
            ->assertSee('Comment vendez-vous pendant ce live ?')->assertSee('Lieu du rendez-vous')->assertSee('Jour et heure');

        $this->actingAs($this->vendeuse)->post(route('live.store'), [
            'titre' => 'Live du soir', 'articles' => [$a->id, $b->id],
            'mode_vente' => 'mixte', 'modes' => [$a->id => 'enchere', $b->id => 'fixe'],
            'remise_rdv' => '1', 'remise_rdv_lieu' => 'Parking du port', 'remise_rdv_quand' => 'Samedi 10h',
        ])->assertRedirect();
        $live = LiveSession::where('titre', 'Live du soir')->sole();
        $modes = $live->articles()->get()->pluck('pivot.mode', 'id');
        $this->assertSame('enchere', $modes[$a->id]);
        $this->assertSame('fixe', $modes[$b->id]);
        $this->assertSame('Parking du port', $live->remise_rdv_lieu);

        $this->actingAs($this->vendeuse)->post(route('live.store'), [
            'titre' => 'Tout aux enchères', 'articles' => [$a->id, $b->id], 'mode_vente' => 'enchere',
        ])->assertRedirect();
        $this->assertSame(['enchere'], LiveSession::where('titre', 'Tout aux enchères')->sole()->articles()->get()->pluck('pivot.mode')->unique()->values()->all());
    }

    public function test_origine_des_ventes_normale_live_enchere(): void
    {
        $this->live->forceFill(['remise_rdv_lieu' => 'Parking du port', 'remise_rdv_quand' => 'Samedi 10h'])->save();
        $kevin = $this->acheteur();
        LiveRemise::choisir($this->live, $kevin, ['mode' => 'rdv']);

        // Enchère payée automatiquement.
        $t = $this->gagner($this->article('Sac'), $kevin, 2000);
        $this->assertSame('enchere', $t->origine);
        $this->assertSame($this->live->id, $t->live_session_id);

        // Achat pendant le live : réservation du live → « live » ; sans réservation → « normale ».
        $robe = $this->article('Robe');
        $this->assertSame('normale', \App\Support\OrigineVente::pour($robe, $kevin)['origine']);
        \App\Support\LiveService::reserver($this->live, $robe, $kevin);
        $this->assertSame(['origine' => 'live', 'live_session_id' => $this->live->id], \App\Support\OrigineVente::pour($robe, $kevin));

        // L'admin voit l'origine et peut filtrer.
        $admin = User::create(['name' => 'Admin', 'email' => 'cabinet@taochyconsulting.fr', 'password' => bcrypt('x'), 'territoire' => 'La Réunion']);
        \Livewire\Livewire::actingAs($admin)
            ->test(\App\Filament\Resources\Transactions\Pages\ListTransactions::class)
            ->set('activeTab', 'reussies')
            ->assertSee('🔨 Enchère')
            ->filterTable('origine', 'normale')
            ->assertCanNotSeeTableRecords([$t]);
    }

    public function test_achat_en_un_geste_avec_la_carte(): void
    {
        $this->live->forceFill(['remise_rdv_lieu' => 'Parking du port', 'remise_rdv_quand' => 'Samedi 10h'])->save();
        $kevin = $this->acheteur();
        $robe = $this->article('Robe');
        $this->live->articles()->updateExistingPivot($robe->id, ['mode' => 'fixe']);

        // Remise pas encore choisie : on la demande d'abord.
        $this->actingAs($kevin)->postJson(route('live.achat.devis', [$this->live, $robe]))->assertOk()->assertJsonPath('raison', 'remise');
        LiveRemise::choisir($this->live, $kevin, ['mode' => 'rdv']);

        // Détail : prix annoncé 30 €, protection incluse, rien de plus.
        $this->actingAs($kevin)->postJson(route('live.achat.devis', [$this->live, $robe]))->assertOk()
            ->assertJsonPath('total_texte', '30,00 €')->assertJsonPath('carte', 'Visa ••4242');

        $this->actingAs($kevin)->postJson(route('live.achat.carte', [$this->live, $robe]))->assertOk()->assertJsonPath('ok', true)
            ->assertJsonPath('message', '✅ À toi ! Panier du live : 1 article · 30,00 €. Payé en une fois à la fin du live.');
        $this->actingAs($kevin)->postJson(route('live.achat.carte', [$this->live, $robe]))->assertStatus(409)
            ->assertJsonPath('message', 'Il est déjà dans ton panier du live 🧺');
        $this->assertSame(1, Transaction::where('listing_id', $robe->id)->count(), 'Jamais deux fois le même article.');
        $this->assertSame([], $this->banque->debits, 'Rien n’est débité pendant le live.');

        // 2e achat : le détail rappelle le panier, puis un seul débit à la fin.
        $jupe = $this->article('Jupe');
        $this->live->articles()->updateExistingPivot($jupe->id, ['mode' => 'fixe']);
        $this->actingAs($kevin)->postJson(route('live.achat.devis', [$this->live, $jupe]))->assertOk()
            ->assertJsonPath('panier_texte', 'Déjà dans ton panier du live : 1 article · 30,00 €');
        $this->actingAs($kevin)->postJson(route('live.achat.carte', [$this->live, $jupe]))->assertOk();
        $this->actingAs($this->acheteur('Lina'))->postJson(route('live.achat.carte', [$this->live, $robe]))->assertStatus(409);

        $this->actingAs($this->vendeuse)->post(route('live.terminer', $this->live));
        $this->assertSame([6000], $this->banque->debits, 'Deux articles à 30 € : un seul débit de 60 €.');
        $this->assertSame('paid', Transaction::where('listing_id', $jupe->id)->sole()->status);
        $t = Transaction::where('listing_id', $robe->id)->sole();
        $this->assertSame('paid', $t->status);
        $this->assertSame('live', $t->origine);
        $this->assertEquals(26.70, (float) $t->seller_amount);
        $this->assertSame('sold', $robe->fresh()->status);
        $this->actingAs($this->vendeuse)->get(route('account.transactions.show', $t))->assertOk()
            ->assertSee('Frais Swap’Îles (live)', false)->assertSee('26,70 €', false);
        $this->actingAs($kevin)->get(route('account.transactions.show', $t))->assertOk()
            ->assertSee('incluse 🛡️', false)->assertDontSee('Frais Swap’Îles', false);

        // Déjà vendu : refusé.
        $this->actingAs($this->acheteur('Sarah'))->postJson(route('live.achat.carte', [$this->live, $robe]))->assertStatus(409);
    }

    public function test_achat_en_un_geste_banque_refuse_et_articles_aux_encheres(): void
    {
        $kevin = $this->acheteur();
        $sac = $this->article('Sac'); // en mode enchère
        $this->actingAs($kevin)->postJson(route('live.achat.carte', [$this->live, $sac]))->assertStatus(409);

        $robe = $this->article('Robe');
        $this->live->articles()->updateExistingPivot($robe->id, ['mode' => 'fixe']);
        $this->banque = new class extends \App\Services\StripePaymentIntentService
        {
            public function debiterHorsSession(int $amountCents, string $customerId, string $paymentMethodId, array $metadata, ?string $email = null): array
            {
                return ['ok' => false, 'pi' => null, 'raison' => 'authentication_required'];
            }
        };
        $this->app->instance(\App\Services\StripePaymentIntentService::class, $this->banque);

        // Fin du live, la banque demande une validation : rien débité, article réservé 15 min, page de paiement.
        $this->actingAs($kevin)->postJson(route('live.achat.carte', [$this->live, $robe]))->assertOk();
        $this->finDuLive();
        $this->assertSame('cancelled', Transaction::where('listing_id', $robe->id)->sole()->status);
        $this->assertSame('published', $robe->fresh()->status);
        $this->assertTrue(\App\Support\LiveService::reservePourUnAutre($robe, $this->acheteur('Zoe')));
        $notif = \App\Models\Notification::where('user_id', $kevin->id)->where('type', 'live_panier_echec')->sole();
        $this->assertSame(route('checkout.show', $robe, absolute: false), $notif->url);
        // Il paie lui-même dans les 15 minutes : toujours le prix annoncé, frais live retenus sur la vendeuse.
        $page = new class extends \App\Services\StripePaymentIntentService
        {
            public int $montant = -1;

            public function create(int $amountCents, array $metadata, array $options = [], string $currency = 'eur'): object
            {
                $this->montant = $amountCents;

                return (object) ['id' => 'pi_page', 'client_secret' => 'cs_test'];
            }

            public function resolveCustomerId(User $buyer): ?string
            {
                return 'cus_' . $buyer->id;
            }
        };
        $this->app->instance(\App\Services\StripePaymentIntentService::class, $page);
        $this->actingAs($kevin)->post(route('checkout.start', $robe), ['delivery_method' => 'hand_delivery'])->assertOk();
        $this->assertSame(3000, $page->montant, 'Prix annoncé 30 €, sans protection ajoutée.');
        $secours = Transaction::where('listing_id', $robe->id)->where('status', 'pending')->sole();
        $this->assertSame('live', $secours->origine);
        $this->assertEquals(26.70, (float) $secours->seller_amount);
        $this->assertEquals(3.30, (float) $secours->commission);

        Carbon::setTestNow(now()->addMinutes(16));
        $this->assertFalse(\App\Support\LiveService::reservePourUnAutre($robe, \App\Models\User::where('email', 'zoe@ex.com')->first()), 'Après 15 minutes, l’article est de nouveau libre.');

        // Sans carte : on passe par la page de paiement habituelle.
        $sarah = User::create(['name' => 'Sarah', 'email' => 'sarah2@ex.com', 'password' => bcrypt('x'), 'territoire' => 'La Réunion']);
        $jupe = $this->article('Jupe');
        $this->live->articles()->updateExistingPivot($jupe->id, ['mode' => 'fixe']);
        $this->actingAs($sarah)->postJson(route('live.achat.devis', [$this->live, $jupe]))->assertJsonPath('raison', 'carte');
    }

    public function test_panier_du_live_filet_de_securite_et_jamais_deux_debits(): void
    {
        $this->live->forceFill(['remise_rdv_lieu' => 'Parking du port', 'remise_rdv_quand' => 'Samedi 10h'])->save();
        $kevin = $this->acheteur();
        LiveRemise::choisir($this->live, $kevin, ['mode' => 'rdv']);
        $robe = $this->article('Robe');
        $this->live->articles()->updateExistingPivot($robe->id, ['mode' => 'fixe']);

        // Prix montrés pendant le live : le prix annoncé, sans frais.
        $etat = \App\Support\LiveService::etat($this->live->fresh(), $kevin);
        $this->assertSame('30,00 €', collect($etat['articles'])->firstWhere('id', $robe->id)['prix_client']);
        $this->assertSame('30,00 €', collect($etat['articles'])->firstWhere('id', $robe->id)['prix']);

        $this->actingAs($kevin)->postJson(route('live.achat.carte', [$this->live, $robe]))->assertOk();

        // Le live continue : rien avant 2 heures.
        $this->assertSame(0, \App\Support\AchatCarteLive::payerPaniersEnAttente());
        $this->assertSame([], $this->banque->debits);

        // Live jamais clôturé : débité au plus tard 2 heures après le premier achat.
        Carbon::setTestNow(now()->addHours(2)->addMinute());
        $this->assertSame(1, \App\Support\AchatCarteLive::payerPaniersEnAttente());
        $this->assertSame([3000], $this->banque->debits);

        // Un second passage (ou la fin du live) ne débite jamais deux fois.
        \App\Support\AchatCarteLive::payerFinDeLive($this->live);
        \App\Support\AchatCarteLive::payerPaniersEnAttente();
        $this->assertSame([3000], $this->banque->debits);
        $this->assertSame('paye', Transaction::sole()->panier_live);

        // Article du panier payé entre-temps par la page de paiement : retiré du débit.
        $jupe = $this->article('Jupe');
        $this->live->articles()->updateExistingPivot($jupe->id, ['mode' => 'fixe']);
        $this->actingAs($kevin)->postJson(route('live.achat.carte', [$this->live, $jupe]))->assertOk();
        Transaction::create(['listing_id' => $jupe->id, 'seller_id' => $this->vendeuse->id, 'buyer_id' => $kevin->id,
            'amount' => 33, 'currency' => 'EUR', 'status' => 'paid', 'payment_method' => 'cb', 'shipping_status' => 'pending']);
        \App\Support\AchatCarteLive::payerFinDeLive($this->live);
        $this->assertSame([3000], $this->banque->debits, 'Pas de second débit pour un article déjà payé.');
        $this->assertSame(0, \App\Support\AchatCarteLive::panier($this->live, $kevin)->count());
    }

    public function test_enchere_on_encherit_sur_le_prix_paye(): void
    {
        $kevin = $this->acheteur();
        $this->live->forceFill(['remise_rdv_lieu' => 'Parking du port', 'remise_rdv_quand' => 'Samedi 10h'])->save();
        LiveRemise::choisir($this->live, $kevin, ['mode' => 'rdv']);
        LiveEncheres::lancer($this->live, $this->article('Sac'), 300, 100, 30, false);

        $etat = LiveEncheres::etat($this->live, $kevin);
        $this->assertSame('3,00 €', $etat['minimum_texte'], 'Le chiffre annoncé est celui que l’acheteur paiera.');
        $this->assertArrayNotHasKey('minimum_client_texte', $etat);
    }
}
