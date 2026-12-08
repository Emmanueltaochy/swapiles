<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\User;
use App\Services\StripePaymentIntentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Fiche annonce et tunnel d'achat sur téléphone (lois de Fitts et de Hick) :
 * barre d'achat collante sous le pouce, une action principale, « Faire une
 * offre » dans une feuille, le reste derrière « Plus d'options », et une barre
 * « Payer » en bas des deux étapes du paiement.
 */
class FicheActionsMobileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    private function membre(string $nom, array $en_plus = []): User
    {
        return User::create($en_plus + [
            'name' => $nom,
            'email' => strtolower($nom) . uniqid() . '@ex.com',
            'password' => bcrypt('secret1234'),
            'territoire' => 'La Réunion',
        ]);
    }

    private function vendeurPayable(): User
    {
        return $this->membre('Vendeur', [
            'stripe_account_id' => 'acct_test',
            'stripe_charges_enabled' => true,
            'stripe_payouts_enabled' => true,
            'stripe_details_submitted' => true,
        ]);
    }

    private function annonce(User $vendeur, array $en_plus = []): Listing
    {
        return Listing::create($en_plus + [
            'user_id' => $vendeur->id,
            'title' => 'Robe fleurie',
            'description' => 'Description de test suffisamment longue.',
            'price' => 20,
            'currency' => 'EUR',
            'listing_type' => 'achat',
            'status' => 'published',
            'territoire' => 'La Réunion',
            'category_level1' => 'femme',
            'requires_online_payment' => true,
            'allows_hand_delivery' => true,
            'pickup_enabled' => true,
        ]);
    }

    public function test_la_barre_d_achat_est_affichee_pour_l_acheteur(): void
    {
        $annonce = $this->annonce($this->vendeurPayable());

        $html = $this->actingAs($this->membre('Acheteur'))->get(route('listings.show', $annonce))
            ->assertOk()
            ->assertSee('data-barre-achat', false)
            ->assertSee('data-zone-achat', false)
            ->getContent();

        // La barre pointe vers la même route d'achat que l'encadré.
        $barre = substr($html, strpos($html, '<div data-barre-achat'));
        $this->assertStringContainsString('href="' . route('checkout.show', $annonce) . '"', $barre);
        $this->assertStringContainsString('h-[52px]', $barre);
        // La barre remplace la barre de navigation du bas sur cette page.
        $this->assertStringContainsString('body:has([data-barre-achat]) [data-barre-bas]', $html);
    }

    public function test_pas_de_barre_pour_le_vendeur_ni_pour_un_article_vendu(): void
    {
        $vendeur = $this->vendeurPayable();
        $annonce = $this->annonce($vendeur);

        $this->actingAs($vendeur)->get(route('listings.show', $annonce))
            ->assertOk()->assertDontSee('data-barre-achat', false);

        $vendu = $this->annonce($vendeur, ['status' => 'sold', 'title' => 'Jupe vendue']);
        $this->actingAs($this->membre('Acheteur'))->get(route('listings.show', $vendu))
            ->assertOk()->assertDontSee('data-barre-achat', false);
    }

    public function test_visiteur_la_barre_mene_a_la_connexion(): void
    {
        $annonce = $this->annonce($this->vendeurPayable());

        $html = $this->get(route('listings.show', $annonce))->assertOk()->getContent();
        $barre = substr($html, strpos($html, '<div data-barre-achat'));
        $this->assertStringContainsString('href="' . route('login') . '"', $barre);
    }

    public function test_la_feuille_d_offre_contient_le_formulaire(): void
    {
        $annonce = $this->annonce($this->vendeurPayable(), ['allows_offers' => true]);

        $html = $this->actingAs($this->membre('Acheteur'))->get(route('listings.show', $annonce))
            ->assertOk()
            ->assertSee('data-ouvrir-offre', false)
            ->getContent();

        $debut = strpos($html, '<dialog id="feuille-offre"');
        $this->assertNotFalse($debut, 'La feuille « Faire une offre » doit être rendue.');
        $feuille = substr($html, $debut, strpos($html, '</dialog>', $debut) - $debut);
        $this->assertStringContainsString('action="' . route('offers.store', $annonce) . '"', $feuille);
        $this->assertStringContainsString('data-envoi-unique="Envoi de ton offre…"', $feuille);
        $this->assertStringContainsString('name="amount"', $feuille);
        $this->assertStringNotContainsString('data-ouvrir-auto', $feuille);
    }

    public function test_une_offre_invalide_rouvre_la_feuille_avec_l_erreur(): void
    {
        $annonce = $this->annonce($this->vendeurPayable(), ['allows_offers' => true]);

        // Montant invalide : offers.store renvoie vers la fiche avec l'erreur.
        $html = $this->actingAs($this->membre('Acheteur'))
            ->from(route('listings.show', $annonce))
            ->followingRedirects()
            ->post(route('offers.store', $annonce), ['amount' => 'abc'])
            ->assertOk()->getContent();

        $debut = strpos($html, '<dialog id="feuille-offre"');
        $this->assertNotFalse($debut);
        $feuille = substr($html, $debut, strpos($html, '</dialog>', $debut) - $debut);
        $this->assertStringContainsString('data-ouvrir-auto', $feuille);
        $this->assertStringContainsString('id="offer_amount_erreur"', $feuille);
    }

    public function test_plus_d_options_contient_les_actions_secondaires(): void
    {
        // Payable en ligne : « Acheter » est principal ; espèces et échange passent dans « Plus d'options ».
        $annonce = $this->annonce($this->vendeurPayable(), ['allows_exchange' => true]);

        $html = $this->actingAs($this->membre('Acheteur'))->get(route('listings.show', $annonce))
            ->assertOk()->getContent();

        $debut = strpos($html, '<details data-plus-options');
        $this->assertNotFalse($debut, 'Le bloc « Plus d’options » doit être rendu.');
        $options = substr($html, $debut, strpos($html, '</details>', $debut) - $debut);
        $this->assertStringContainsString('Payer en espèces', $options);
        $this->assertStringContainsString('Proposer un échange', $options);
        $this->assertStringNotContainsString('Acheter par CB', $options);
    }

    public function test_un_don_fait_de_demander_ce_don_l_action_principale(): void
    {
        $annonce = $this->annonce($this->membre('Donneur'), [
            'listing_type' => 'don', 'price' => 0, 'requires_online_payment' => false,
        ]);

        $html = $this->actingAs($this->membre('Acheteur'))->get(route('listings.show', $annonce))
            ->assertOk()->getContent();

        $this->assertStringContainsString('id="form-demande-don"', $html);
        $this->assertStringNotContainsString('<details data-plus-options', $html);
        // La barre soumet ce même formulaire.
        $barre = substr($html, strpos($html, '<div data-barre-achat'));
        $this->assertStringContainsString('form="form-demande-don"', $barre);
    }

    public function test_un_echange_pur_fait_de_l_echange_l_action_principale(): void
    {
        $annonce = $this->annonce($this->membre('Troqueur'), [
            'listing_type' => 'echange-produits', 'price' => 0, 'requires_online_payment' => false,
            'allows_exchange' => true, 'allows_hand_delivery' => false,
        ]);

        $html = $this->actingAs($this->membre('Acheteur'))->get(route('listings.show', $annonce))
            ->assertOk()->getContent();

        $barre = substr($html, strpos($html, '<div data-barre-achat'));
        $this->assertStringContainsString('href="' . route('exchange.create', $annonce) . '"', $barre);
    }

    public function test_partage_compact_un_seul_bouton_partager(): void
    {
        $annonce = $this->annonce($this->vendeurPayable());

        $this->actingAs($this->membre('Acheteur'))->get(route('listings.show', $annonce))
            ->assertOk()
            ->assertSee('data-share-compact', false)
            ->assertSee('<details data-share-plus', false)
            ->assertSee('data-share-copy', false)
            ->assertSee('wa.me', false);

        $this->assertStringContainsString("natif.tagName === 'SUMMARY'", file_get_contents(public_path('js/share.js')));
    }

    public function test_barre_de_paiement_sur_l_etape_commande(): void
    {
        $annonce = $this->annonce($this->vendeurPayable());

        $this->actingAs($this->membre('Acheteur'))->get(route('checkout.show', $annonce))
            ->assertOk()
            ->assertSee('data-barre-paiement', false)
            ->assertSee('id="form-commande"', false)
            ->assertSee('form="form-commande"', false)
            ->assertSee('data-total-commande', false)
            // 20 € + 2 € de protection acheteur.
            ->assertSee('22,00', false);
    }

    public function test_barre_de_paiement_sur_l_etape_paiement(): void
    {
        $this->app->instance(StripePaymentIntentService::class, new class extends StripePaymentIntentService
        {
            public function create(int $amountCents, array $metadata, array $options = [], string $currency = 'eur'): object
            {
                return (object) ['id' => 'pi_test_' . uniqid(), 'client_secret' => 'cs_test_secret'];
            }

            public function resolveCustomerId(User $buyer): ?string
            {
                return 'cus_test_' . $buyer->id;
            }
        });

        $annonce = $this->annonce($this->vendeurPayable());

        $html = $this->actingAs($this->membre('Acheteur'))
            ->post(route('checkout.start', $annonce), ['delivery_method' => 'hand_delivery'])
            ->assertOk()
            ->assertSee('data-barre-paiement', false)
            ->assertSee('form="payment-form"', false)
            ->assertSee('<details data-recap', false)
            ->getContent();

        // Les deux boutons « Payer » partagent le même gestionnaire et sont désactivés ensemble.
        $this->assertSame(2, preg_match_all('/<button[^>]*data-payer/s', $html));
        $this->assertStringContainsString("querySelectorAll('[data-payer]')", $html);
        $this->assertStringContainsString('stripe.confirmPayment', $html);
    }

    public function test_la_photo_principale_n_attend_pas_l_originale(): void
    {
        $annonce = $this->annonce($this->vendeurPayable());
        $annonce->images()->create(['url' => 'https://example.com/1.jpg', 'order' => 0]);

        $this->get(route('listings.show', $annonce))
            ->assertOk()
            // Le fondu global des photos ne masque pas le carrousel pendant le chargement.
            ->assertSee('<div data-carrousel data-sans-revele', false)
            // L'originale est demandée en priorité dans l'en-tête.
            ->assertSee('<link rel="preload" as="image" href="https://example.com/1.jpg" fetchpriority="high">', false)
            ->assertSee('id="main-listing-image"', false);
    }

    public function test_bouton_retour_flottant_sur_la_fiche(): void
    {
        $annonce = $this->annonce($this->vendeurPayable());

        $html = $this->get(route('listings.show', $annonce))->assertOk()->getContent();
        $this->assertStringContainsString('data-retour-flottant', $html);
        $this->assertStringContainsString('data-barre-retour', $html);
        $this->assertStringContainsString('aria-label="Retour"', $html);
    }
}
