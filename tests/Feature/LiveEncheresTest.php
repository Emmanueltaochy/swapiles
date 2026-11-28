<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\LiveEnchere;
use App\Models\LiveSession;
use App\Models\Notification;
use App\Models\User;
use App\Support\AchatCarteLive;
use App\Support\LiveEncheres;
use App\Support\LiveService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Enchères en live : règles d'argent (centimes), chrono, validation par le
 * vendeur, paiement du gagnant et 2e chance.
 */
class LiveEncheresTest extends TestCase
{
    use RefreshDatabase;

    private User $vendeuse;

    private Listing $baskets;

    private LiveSession $live;

    /** Banque simulée : débits demandés, et réponse à donner. */
    private object $banque;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        // Par défaut la banque demande une validation (3D Secure) : rien n'est
        // débité et le gagnant paie lui-même (parcours de secours).
        $this->banque = new class extends \App\Services\StripePaymentIntentService
        {
            public array $debits = [];

            public array $reponse = ['ok' => false, 'pi' => null, 'raison' => 'authentication_required'];

            public ?array $carte = null;

            public function debiterHorsSession(int $amountCents, string $customerId, string $paymentMethodId, array $metadata, ?string $email = null): array
            {
                $this->debits[] = compact('amountCents', 'customerId', 'paymentMethodId', 'metadata');

                return $this->reponse;
            }

            public function carteEnregistree(string $setupIntentId, string $customerId): ?array
            {
                return $this->carte;
            }
        };
        $this->app->instance(\App\Services\StripePaymentIntentService::class, $this->banque);
        config(['live.encheres_ouvert' => true, 'live.ouvert_a_tous' => true]);
        Carbon::setTestNow(Carbon::parse('2026-11-28 18:00:00'));
        $this->vendeuse = $this->membre('melissa@ex.com', 'Mélissa', false);
        $this->baskets = Listing::create([
            'user_id' => $this->vendeuse->id, 'title' => 'Baskets cuir', 'description' => 'Description de test assez longue.',
            'price' => 30, 'currency' => 'EUR', 'listing_type' => 'achat', 'status' => 'published', 'territoire' => 'La Réunion',
        ]);
        config(['features.defer_kyc' => true]);
        $this->baskets->forceFill(['requires_online_payment' => true])->save();
        $this->live = LiveSession::create(['user_id' => $this->vendeuse->id, 'titre' => 'Vide-dressing', 'statut' => 'en_direct', 'demarre_at' => now()]);
        $this->live->articles()->attach($this->baskets->id, ['ordre' => 0, 'visible' => true, 'mode' => 'enchere']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function membre(string $email, string $nom, bool $conditions = true): User
    {
        $u = User::create(['name' => $nom, 'email' => $email, 'password' => bcrypt('secret1234'), 'territoire' => 'La Réunion']);
        if ($conditions) {
            $u->forceFill([
                'encheres_conditions_at' => now(),
                'stripe_customer_id' => 'cus_' . $u->id,
                'encheres_carte_pm' => 'pm_' . $u->id,
                'encheres_carte_libelle' => 'Visa ••4242',
            ])->save();
        }

        return $u;
    }

    private function lancer(int $depart = 1000, int $pas = 200, int $duree = 30, bool $mortSubite = false): LiveEnchere
    {
        return LiveEncheres::lancer($this->live, $this->baskets, $depart, $pas, $duree, $mortSubite);
    }

    public function test_offres_minimales_et_meneur(): void
    {
        $kevin = $this->membre('kevin@ex.com', 'Kevin');
        $sarah = $this->membre('sarah@ex.com', 'Sarah');
        $e = $this->lancer(1000, 200);

        $this->assertSame(1000, $e->offreMinimale(), 'La 1re offre peut être le prix de départ.');
        $this->assertTrue(LiveEncheres::encherir($e, $kevin)['ok']);
        $e->refresh();
        $this->assertSame(1000, $e->prix_actuel);
        $this->assertSame(1200, $e->offreMinimale());

        $this->assertSame('deja_en_tete', LiveEncheres::encherir($e, $kevin)['erreur']);
        $this->assertSame('trop_bas', LiveEncheres::encherir($e, $sarah, 1100)['erreur']);
        $this->assertSame('trop_haut', LiveEncheres::encherir($e, $sarah, 1200000)['erreur']);
        $this->assertTrue(LiveEncheres::encherir($e, $sarah, 1550)['ok']);
        $e->refresh();
        $this->assertSame(1550, $e->prix_actuel);
        $this->assertSame($sarah->id, $e->meneur_id);
        $this->assertSame(2, $e->nb_offres);
        $this->assertSame('15,50 €', LiveEncheres::euros($e->prix_actuel));

        // Le vendeur et un membre sans carte enregistrée ne peuvent pas enchérir.
        $this->assertSame('vendeur', LiveEncheres::encherir($e, $this->vendeuse)['erreur']);
        $nouveau = $this->membre('nouveau@ex.com', 'Nouveau', false);
        $this->assertSame('carte', LiveEncheres::encherir($e, $nouveau)['erreur']);
    }

    public function test_conversion_euros_centimes(): void
    {
        $this->assertSame(1550, LiveEncheres::centimes('15,50'));
        $this->assertSame(1550, LiveEncheres::centimes(15.5));
        $this->assertSame(1999, LiveEncheres::centimes('19.99'));
        $this->assertSame(100, LiveEncheres::centimes(1));
    }

    public function test_derniere_chance_rallonge_le_chrono_sauf_mort_subite(): void
    {
        $kevin = $this->membre('kevin@ex.com', 'Kevin');
        $e = $this->lancer(1000, 200, 30);

        Carbon::setTestNow(now()->addSeconds(25)); // 5 s restantes
        LiveEncheres::encherir($e, $kevin);
        $this->assertTrue($e->fresh()->fin_at->equalTo(now()->addSeconds(LiveEncheres::PROLONGATION)), 'Offre dans les 10 dernières secondes : +10 s.');

        $this->live->forceFill(['article_epingle_id' => null])->save();
        LiveEnchere::query()->update(['statut' => 'sans_offre']);
        $e2 = LiveEncheres::lancer($this->live, $this->baskets, 1000, 200, 30, true);
        $finPrevue = $e2->fin_at->copy();
        Carbon::setTestNow(now()->addSeconds(25));
        LiveEncheres::encherir($e2, $kevin);
        $this->assertTrue($e2->fresh()->fin_at->equalTo($finPrevue), 'Mort subite : pas de prolongation.');
    }

    public function test_fin_puis_le_vendeur_accepte_et_le_gagnant_paie(): void
    {
        $kevin = $this->membre('kevin@ex.com', 'Kevin');
        $sarah = $this->membre('sarah@ex.com', 'Sarah');
        $e = $this->lancer(1000, 200, 30);
        LiveEncheres::encherir($e, $kevin);
        LiveEncheres::encherir($e, $sarah, 2400);

        // Avant la fin, l'offre reste ouverte ; après, la meilleure offre attend le vendeur.
        Carbon::setTestNow(now()->addSeconds(31));
        $this->assertSame('terminee', ($e = LiveEncheres::cloturerSiFini($e))->statut);
        $this->assertSame($sarah->id, $e->gagnant_id);
        $this->assertSame('terminee', LiveEncheres::encherir($e, $kevin, 3000)['erreur']);

        LiveEncheres::accepter($e);
        $this->assertSame('payee', $e->fresh()->statut, 'Dans le panier du live de la gagnante.');
        // Fin du live : la banque demande une validation, rien n'est débité.
        AchatCarteLive::payerFinDeLive($this->live);
        $e->refresh();
        $this->assertSame('acceptee', $e->statut);
        $this->assertEquals(24.00, (float) $this->baskets->fresh()->price, 'L’annonce passe au prix gagnant.');
        $this->assertFalse(LiveService::reservePourUnAutre($this->baskets, $sarah));
        $this->assertTrue(LiveService::reservePourUnAutre($this->baskets, $kevin), 'Réservé à la gagnante.');
        $this->assertSame(1, Notification::where('user_id', $sarah->id)->where('type', 'live_enchere_gagnee')->count());

        $etat = LiveEncheres::etat($this->live, $sarah);
        $this->assertTrue($etat['moi_gagnant']);
        $this->assertStringContainsString('/checkout', (string) $etat['payer_url']);

        // Payé : l'enchère est close.
        $this->baskets->forceFill(['status' => 'sold'])->save();
        LiveEncheres::suivrePaiements();
        $this->assertSame('payee', $e->fresh()->statut);
    }

    public function test_sans_offre_et_refus_du_vendeur(): void
    {
        $e = $this->lancer();
        Carbon::setTestNow(now()->addSeconds(31));
        $this->assertSame('sans_offre', LiveEncheres::cloturerSiFini($e)->statut);

        $kevin = $this->membre('kevin@ex.com', 'Kevin');
        $e2 = $this->lancer();
        LiveEncheres::encherir($e2, $kevin);
        Carbon::setTestNow(now()->addSeconds(31));
        LiveEncheres::refuser($e2);
        $this->assertSame('refusee', $e2->fresh()->statut);
        $this->assertEquals(30.00, (float) $this->baskets->fresh()->price, 'Refusée : le prix ne change pas.');
    }

    public function test_impaye_deuxieme_chance_puis_prix_retabli(): void
    {
        $kevin = $this->membre('kevin@ex.com', 'Kevin');
        $sarah = $this->membre('sarah@ex.com', 'Sarah');
        $e = $this->lancer(1000, 200);
        LiveEncheres::encherir($e, $kevin, 1800);
        LiveEncheres::encherir($e, $sarah, 2600);
        Carbon::setTestNow(now()->addSeconds(31));
        LiveEncheres::accepter($e);
        AchatCarteLive::payerFinDeLive($this->live);

        // Sarah ne paie pas : impayé compté, Kevin a sa 2e chance à SON offre.
        Carbon::setTestNow(now()->addMinutes(16));
        LiveEncheres::suivrePaiements();
        AchatCarteLive::payerFinDeLive($this->live);
        $e->refresh();
        $this->assertSame(1, $sarah->fresh()->encheres_impayees);
        $this->assertSame('acceptee', $e->statut);
        $this->assertSame($kevin->id, $e->gagnant_id);
        $this->assertSame(1800, $e->prix_gagnant);
        $this->assertEquals(18.00, (float) $this->baskets->fresh()->price);

        // Kevin non plus : fin, l'annonce reprend son prix d'origine.
        Carbon::setTestNow(now()->addMinutes(16));
        LiveEncheres::suivrePaiements();
        $this->assertSame('impayee', $e->fresh()->statut);
        $this->assertSame(1, $kevin->fresh()->encheres_impayees);
        $this->assertEquals(30.00, (float) $this->baskets->fresh()->price);

        // Deux impayés : plus d'enchères.
        $sarah->forceFill(['encheres_impayees' => 2])->save();
        $this->assertSame('impayes', LiveEncheres::refus($sarah->fresh(), $this->live));
    }

    public function test_pre_encheres_la_plus_haute_prend_la_tete(): void
    {
        $kevin = $this->membre('kevin@ex.com', 'Kevin');
        $sarah = $this->membre('sarah@ex.com', 'Sarah');
        $this->assertTrue(LiveEncheres::preEncherir($this->live, $this->baskets, $kevin, 1500)['ok']);
        $this->assertTrue(LiveEncheres::preEncherir($this->live, $this->baskets, $sarah, 2000)['ok']);
        $this->assertTrue(LiveEncheres::preEncherir($this->live, $this->baskets, $kevin, 1700)['ok'], 'La nouvelle pré-enchère remplace l’ancienne.');

        $pre = LiveEncheres::preEtat($this->live, $this->baskets->id, $kevin);
        $this->assertSame(2, $pre['nb']);
        $this->assertSame(2000, $pre['max']);
        $this->assertSame(1700, $pre['moi']);

        $e = $this->lancer(1000, 200);
        $this->assertSame(2000, $e->prix_actuel);
        $this->assertSame($sarah->id, $e->meneur_id);
        $this->assertSame(2200, $e->offreMinimale());
        $this->assertNull(LiveEncheres::preEtat($this->live, $this->baskets->id, $kevin));
    }

    public function test_parcours_http_vendeur_et_spectateur(): void
    {
        $kevin = $this->membre('kevin@ex.com', 'Kevin', false);

        $this->actingAs($this->vendeuse)->postJson(route('live.enchere.lancer', $this->live), [
            'listing_id' => $this->baskets->id, 'depart' => '10', 'pas' => 200, 'duree' => 60,
        ])->assertOk();
        $e = LiveEnchere::sole();
        $this->assertSame(60, $e->duree_secondes);
        $this->assertSame($this->baskets->id, $this->live->fresh()->article_epingle_id);

        // Pas encore de carte → refus clair ; carte refusée par Stripe → rien d'enregistré.
        $this->actingAs($kevin)->postJson(route('live.enchere.offre', [$this->live, $e]))->assertStatus(422)->assertJsonPath('erreur', 'carte');
        $kevin->forceFill(['stripe_customer_id' => 'cus_kevin'])->save();
        $this->actingAs($kevin)->postJson(route('live.enchere.carte.confirmer'), ['setup_intent' => 'seti_1'])->assertStatus(422);
        $this->assertNull($kevin->fresh()->encheres_carte_pm);

        // Carte validée chez Stripe : gardée (identifiant + libellé seulement), règle acceptée.
        $this->banque->carte = ['pm' => 'pm_kevin', 'libelle' => 'Visa ••4242'];
        $this->actingAs($kevin)->postJson(route('live.enchere.carte.confirmer'), ['setup_intent' => 'seti_1'])->assertOk()->assertJsonPath('carte', 'Visa ••4242');
        $this->assertSame('pm_kevin', $kevin->fresh()->encheres_carte_pm);
        $this->assertNotNull($kevin->fresh()->encheres_carte_at, 'Date notée pour le suivi dans l’admin.');
        $this->assertNotNull($kevin->fresh()->encheres_conditions_at);
        $this->assertArrayNotHasKey('encheres_carte_pm', $kevin->fresh()->toArray(), 'L’identifiant de carte ne sort jamais.');
        $this->actingAs($kevin)->postJson(route('live.enchere.offre', [$this->live, $e]))->assertOk()->assertJsonPath('etat.moi_en_tete', true);

        $etat = $this->actingAs($kevin)->getJson(route('live.etat', $this->live))->assertOk()->json();
        $this->assertSame('en_cours', $etat['enchere']['statut']);
        $this->assertSame('10,00 €', $etat['enchere']['prix_texte']);
        $this->assertSame(1000, $etat['intervalle']);
        $offre = collect($etat['messages'])->firstWhere('type', 'offre');
        $this->assertSame('Kevin', $offre['auteur'], 'Le chat montre le prénom de celui qui enchérit.');
        $this->assertGreaterThan(50000, $etat['enchere']['fin_dans_ms']);

        // Un spectateur ne peut pas valider ; la vendeuse oui, après la fin.
        Carbon::setTestNow(now()->addSeconds(61));
        $this->actingAs($kevin)->postJson(route('live.enchere.accepter', [$this->live, $e]))->assertForbidden();
        $this->actingAs($this->vendeuse)->postJson(route('live.enchere.accepter', [$this->live, $e]))->assertOk();
        $this->assertSame('payee', $e->fresh()->statut, 'Dans le panier du live de Kevin.');
        $this->assertTrue($this->actingAs($kevin)->getJson(route('live.etat', $this->live))->json('enchere.au_panier'));
        $this->assertSame([], $this->banque->debits, 'Rien n’est débité pendant le live.');

        // La vendeuse termine le live : le panier de Kevin est débité.
        $this->actingAs($this->vendeuse)->post(route('live.terminer', $this->live));
        $this->assertCount(1, $this->banque->debits);
        $this->assertSame('acceptee', $e->fresh()->statut, 'Validation bancaire demandée : Kevin paie lui-même.');
    }

    public function test_pas_d_enchere_sans_paiement_en_ligne(): void
    {
        $this->baskets->forceFill(['requires_online_payment' => false])->save();

        $this->actingAs($this->vendeuse)->postJson(route('live.enchere.lancer', $this->live), [
            'listing_id' => $this->baskets->id, 'depart' => '10', 'pas' => 200, 'duree' => 30,
        ])->assertStatus(409);
        $this->assertSame(0, LiveEnchere::count());
    }

    public function test_le_gagnant_est_debite_a_la_fin_du_live(): void
    {
        $this->banque->reponse = ['ok' => true, 'pi' => 'pi_auto', 'raison' => null];
        $kevin = $this->membre('kevin@ex.com', 'Kevin');
        $sarah = $this->membre('sarah@ex.com', 'Sarah');
        $e = $this->lancer(1000, 200, 30);
        LiveEncheres::encherir($e, $kevin);
        LiveEncheres::encherir($e, $sarah, 2400);
        Carbon::setTestNow(now()->addSeconds(31));
        LiveEncheres::accepter($e);

        // Pendant le live : dans le panier, rien de débité.
        $this->assertSame([], $this->banque->debits);
        $this->assertSame('pending', \App\Models\Transaction::sole()->status);
        $notif = Notification::where('user_id', $sarah->id)->where('type', 'live_enchere_gagnee')->sole();
        $this->assertStringContainsString('ajouté à ton panier du live', $notif->message);
        $etat = LiveEncheres::etat($this->live, $sarah);
        $this->assertTrue($etat['au_panier']);
        $this->assertSame('24,00 €', $etat['debite_texte']);
        $this->assertTrue(LiveService::reservePourUnAutre($this->baskets, $kevin), 'Réservé à Sarah jusqu’au paiement.');
        \Illuminate\Support\Facades\Artisan::call('swapiles:cleanup-pending');
        Carbon::setTestNow(now()->addMinutes(90));
        $this->assertSame('pending', \App\Models\Transaction::sole()->status, 'Le nettoyage ne touche pas au panier du live.');

        // Fin du live : la gagnante paie le prix annoncé, 24 €, sans frais ajoutés.
        AchatCarteLive::payerFinDeLive($this->live);
        $this->assertCount(1, $this->banque->debits);
        $debit = $this->banque->debits[0];
        $this->assertSame(2400, $debit['amountCents']);
        $this->assertSame('cus_' . $sarah->id, $debit['customerId']);
        $this->assertSame('pm_' . $sarah->id, $debit['paymentMethodId']);

        $e->refresh();
        $this->assertSame('payee', $e->statut);
        $t = \App\Models\Transaction::findOrFail($e->transaction_id);
        $this->assertSame('paid', $t->status);
        $this->assertSame($sarah->id, $t->buyer_id);
        $this->assertSame($this->vendeuse->id, $t->seller_id);
        $this->assertSame('hand_delivery', $t->delivery_method);
        $this->assertSame('pi_auto', $t->stripe_payment_intent_id);
        $this->assertEquals(24.00, (float) $t->amount);
        $this->assertEquals(0.0, (float) $t->buyer_protection_fee); $this->assertEquals(2.70, (float) $t->commission, 'Frais live : 10 % + 0,30 €, payés par la vendeuse.');
        $this->assertEquals(21.30, (float) $t->seller_amount, 'La vendeuse touche 24 € − 2,70 €.');
        $this->assertSame($debit['metadata']['transaction_id'], $t->id);
        $this->assertSame('sold', $this->baskets->fresh()->status);
        $this->assertFalse(LiveService::reservePourUnAutre($this->baskets, $kevin), 'Plus de réservation : c’est vendu.');

        $this->assertStringContainsString('Visa ••4242', Notification::where('user_id', $sarah->id)->where('type', 'live_panier_paye')->sole()->message);
        $etat = LiveEncheres::etat($this->live, $sarah);
        $this->assertTrue($etat['paye']);
        $this->assertFalse($etat['au_panier']);
        $this->assertSame('24,00 €', $etat['debite_texte'], 'Le gagnant voit le montant réellement débité.');
        $this->assertNull($etat['payer_url']);
        $this->assertStringContainsString('/' . $t->id, (string) $etat['commande_url']);
        $this->assertFalse(LiveEncheres::etat($this->live, $kevin)['paye']);
    }

    public function test_carte_refusee_le_gagnant_paie_lui_meme(): void
    {
        $this->banque->reponse = ['ok' => false, 'pi' => null, 'raison' => 'card_declined'];
        $kevin = $this->membre('kevin@ex.com', 'Kevin');
        $e = $this->lancer(1000, 200, 30);
        LiveEncheres::encherir($e, $kevin, 1500);
        Carbon::setTestNow(now()->addSeconds(31));
        LiveEncheres::accepter($e);
        AchatCarteLive::payerFinDeLive($this->live);

        $e->refresh();
        $this->assertSame('acceptee', $e->statut);
        $this->assertSame('card_declined', $e->debit_echec);
        $this->assertSame('cancelled', \App\Models\Transaction::sole()->status, 'Rien de débité : la commande tentée est annulée.');
        $this->assertSame('published', $this->baskets->fresh()->status);
        $this->assertTrue(LiveService::reservePourUnAutre($this->baskets, $this->membre('zoe@ex.com', 'Zoé')), 'L’article reste réservé au gagnant.');
        $this->assertStringContainsString('dans les 15 minutes', Notification::where('user_id', $kevin->id)->where('type', 'live_panier_echec')->sole()->message);
        $this->assertStringContainsString('/checkout', (string) LiveEncheres::etat($this->live, $kevin)['payer_url']);
    }

    public function test_sans_remise_en_main_propre_pas_de_debit_automatique(): void
    {
        $this->banque->reponse = ['ok' => true, 'pi' => 'pi_x', 'raison' => null];
        $this->baskets->forceFill(['allows_hand_delivery' => false])->save();
        $kevin = $this->membre('kevin@ex.com', 'Kevin');
        $e = $this->lancer(1000, 200, 30);
        LiveEncheres::encherir($e, $kevin);
        Carbon::setTestNow(now()->addSeconds(31));
        LiveEncheres::accepter($e);

        $this->assertSame([], $this->banque->debits, 'Il choisit sa livraison en payant lui-même.');
        $this->assertSame('pas_main_propre', $e->fresh()->debit_echec);
        $this->assertSame('acceptee', $e->fresh()->statut);
    }

    public function test_deuxieme_chance_debitee_automatiquement(): void
    {
        $kevin = $this->membre('kevin@ex.com', 'Kevin');
        $sarah = $this->membre('sarah@ex.com', 'Sarah');
        $e = $this->lancer(1000, 200);
        LiveEncheres::encherir($e, $kevin, 1800);
        LiveEncheres::encherir($e, $sarah, 2600);
        Carbon::setTestNow(now()->addSeconds(31));
        LiveEncheres::accepter($e);
        AchatCarteLive::payerFinDeLive($this->live); // carte de Sarah : validation demandée, elle ne paie pas.

        $this->banque->reponse = ['ok' => true, 'pi' => 'pi_k', 'raison' => null];
        Carbon::setTestNow(now()->addMinutes(16));
        LiveEncheres::suivrePaiements();
        $this->live->update(['statut' => 'termine']);
        $this->assertSame(1, AchatCarteLive::payerPaniersEnAttente(), 'Live terminé : le panier de Kevin est débité par la tâche de fond.');

        $e->refresh();
        $this->assertSame('payee', $e->statut);
        $this->assertSame($kevin->id, $e->gagnant_id);
        // Prix annoncé : 18 €, rien de plus.
        $this->assertSame(1800, end($this->banque->debits)['amountCents']);
        $this->assertSame('paid', \App\Models\Transaction::findOrFail($e->transaction_id)->status);
    }

    public function test_sans_carte_enregistree_on_ne_peut_pas_encherir(): void
    {
        $zoe = User::create(['name' => 'Zoé', 'email' => 'zoe2@ex.com', 'password' => bcrypt('secret1234'), 'territoire' => 'La Réunion']);
        $zoe->forceFill(['encheres_conditions_at' => now()])->save();
        $this->assertSame('carte', LiveEncheres::refus($zoe, $this->live));
        $this->assertSame('carte', LiveEncheres::preEncherir($this->live, $this->baskets, $zoe, 1500)['erreur']);

        config(['live.encheres_carte' => false]);
        $this->assertNull(LiveEncheres::refus($zoe, $this->live), 'Réglage coupé : la règle suffit.');
    }

    public function test_encheres_en_test_reservees_aux_comptes_autorises(): void
    {
        config(['live.encheres_ouvert' => false, 'live.testeurs' => ['testeur@ex.com']]);
        $kevin = $this->membre('kevin@ex.com', 'Kevin');
        $testeur = $this->membre('testeur@ex.com', 'Testeur');

        $this->assertSame('test', LiveEncheres::refus($kevin, $this->live), 'Un membre ordinaire ne peut pas encore enchérir.');
        $this->assertNull(LiveEncheres::refus($testeur, $this->live));

        // La vendeuse n'est pas autorisée : elle ne peut pas lancer d'enchère ; autorisée, oui.
        $this->actingAs($this->vendeuse)->postJson(route('live.enchere.lancer', $this->live), [
            'listing_id' => $this->baskets->id, 'depart' => '10', 'pas' => 200, 'duree' => 30,
        ])->assertForbidden();
        $this->vendeuse->forceFill(['live_autorise' => true])->save();
        $this->actingAs($this->vendeuse->fresh())->postJson(route('live.enchere.lancer', $this->live), [
            'listing_id' => $this->baskets->id, 'depart' => '10', 'pas' => 200, 'duree' => 30,
        ])->assertOk();
    }

    public function test_carte_indisponible_renvoie_un_code_clair(): void
    {
        $kevin = $this->membre('kevin2@ex.com', 'Kevin', false);
        // Sans clés Stripe (tests) : réponse 503 avec un code court, sans donnée personnelle.
        $this->actingAs($kevin)->postJson(route('live.enchere.carte.preparer'))
            ->assertStatus(503)->assertJsonPath('code', 'cles_absentes');
    }

    public function test_le_suivi_du_live_ne_bloque_pas_la_carte_ni_les_offres(): void
    {
        $kevin = $this->membre('kevin3@ex.com', 'Kevin');
        $e = $this->lancer();
        // Le live se met à jour chaque seconde : 70 mises à jour en une minute.
        for ($i = 0; $i < 70; $i++) {
            $this->actingAs($kevin)->getJson(route('live.etat', $this->live))->assertOk();
        }
        // Chaque action a son propre compteur : ni la carte ni l'offre ne sont refusées (429).
        $this->actingAs($kevin)->postJson(route('live.enchere.carte.preparer'))->assertStatus(503)->assertJsonPath('code', 'cles_absentes');
        $this->actingAs($kevin)->postJson(route('live.enchere.offre', [$this->live, $e]))->assertOk();
    }
}
