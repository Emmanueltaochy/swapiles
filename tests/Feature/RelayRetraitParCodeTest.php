<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\RelayPoint;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Espace relais : remise express par le seul code de retrait (le colis est
 * retrouvé parmi ceux du commerçant, puis la remise habituelle s'applique).
 */
class RelayRetraitParCodeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('features.relay_points', true);
    }

    private function user(string $email): User
    {
        return User::create([
            'name' => 'U '.$email, 'email' => $email,
            'password' => bcrypt('secret1234'), 'territoire' => 'La Réunion',
        ]);
    }

    private function relay(User $manager): RelayPoint
    {
        $point = RelayPoint::create([
            'name' => 'Boutique '.$manager->id, 'territoire' => 'La Réunion', 'city' => 'Saint-Denis',
            'is_active' => true, 'manager_user_id' => $manager->id,
        ]);
        $point->forceFill(['charte_version' => config('relais.charte_version'), 'charte_acceptee_at' => now()])->save();

        return $point;
    }

    private function tx(RelayPoint $relay, string $relayStatus, string $code): Transaction
    {
        $seller = $this->user('s'.uniqid().'@ex.com');
        $buyer = $this->user('b'.uniqid().'@ex.com');
        $listing = Listing::create([
            'user_id' => $seller->id, 'title' => 'Article', 'price' => 20,
            'status' => 'sold', 'listing_type' => 'achat', 'territoire' => 'La Réunion',
        ]);

        return Transaction::create([
            'listing_id' => $listing->id, 'seller_id' => $seller->id, 'buyer_id' => $buyer->id,
            'amount' => 25, 'seller_amount' => 20, 'commission' => 0, 'buyer_protection_fee' => 2,
            'shipping_fee' => 0, 'currency' => 'EUR', 'payment_method' => 'cb',
            'delivery_method' => 'relay', 'relay_point_id' => $relay->id, 'relay_fee' => 3,
            'relay_merchant_fee' => 1, 'relay_status' => $relayStatus, 'relay_pickup_code' => $code,
            'status' => 'paid', 'shipping_status' => 'shipped',
        ]);
    }

    public function test_le_bon_code_retrouve_le_colis_et_le_remet(): void
    {
        $manager = $this->user('m@ex.com');
        $relay = $this->relay($manager);
        $autre = $this->tx($relay, 'deposited', 'AAA111');
        $tx = $this->tx($relay, 'deposited', 'XYZ789');

        // Saisi en minuscules avec des espaces : normalisé comme la remise habituelle.
        $this->actingAs($manager)->from(route('account.relay.dashboard'))
            ->post(route('account.relay.pickup.code'), ['code_retrait' => ' xyz 789 '])
            ->assertRedirect(route('account.relay.dashboard'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status');

        $tx->refresh();
        $this->assertSame('collected', $tx->relay_status);
        $this->assertSame('completed', $tx->status);
        $this->assertNotNull($tx->relay_collected_at);
        // Seul le colis correspondant au code est remis.
        $this->assertSame('deposited', $autre->fresh()->relay_status);
    }

    public function test_un_colis_au_delai_depasse_peut_encore_etre_remis_par_code(): void
    {
        $manager = $this->user('m2@ex.com');
        $tx = $this->tx($this->relay($manager), 'expired', 'EXP222');

        $this->actingAs($manager)->post(route('account.relay.pickup.code'), ['code_retrait' => 'EXP222'])
            ->assertSessionHasNoErrors();

        $this->assertSame('collected', $tx->fresh()->relay_status);
    }

    public function test_un_mauvais_code_affiche_une_erreur_claire(): void
    {
        $manager = $this->user('m3@ex.com');
        $tx = $this->tx($this->relay($manager), 'deposited', 'GOOD11');

        $this->actingAs($manager)->from(route('account.relay.dashboard'))
            ->post(route('account.relay.pickup.code'), ['code_retrait' => 'WRONG9'])
            ->assertRedirect(route('account.relay.dashboard'))
            ->assertSessionHasErrors('code_retrait');

        $this->assertStringContainsString('Aucun colis à remettre', session('errors')->first('code_retrait'));
        $this->assertSame('deposited', $tx->fresh()->relay_status);
    }

    public function test_le_code_d_un_colis_d_un_autre_relais_est_refuse(): void
    {
        $manager = $this->user('m4@ex.com');
        $this->relay($manager);
        $autreGerant = $this->user('m5@ex.com');
        $txAutre = $this->tx($this->relay($autreGerant), 'deposited', 'OTHER1');

        $this->actingAs($manager)->post(route('account.relay.pickup.code'), ['code_retrait' => 'OTHER1'])
            ->assertSessionHasErrors('code_retrait');

        $this->assertSame('deposited', $txAutre->fresh()->relay_status);
    }

    public function test_un_colis_deja_remis_ou_pas_encore_depose_n_est_pas_trouve(): void
    {
        $manager = $this->user('m6@ex.com');
        $relay = $this->relay($manager);
        $this->tx($relay, 'awaiting_deposit', 'WAIT11');

        $this->actingAs($manager)->post(route('account.relay.pickup.code'), ['code_retrait' => 'WAIT11'])
            ->assertSessionHasErrors('code_retrait');
    }

    public function test_reserve_aux_gerants_de_point_relais(): void
    {
        $this->actingAs($this->user('x@ex.com'))
            ->post(route('account.relay.pickup.code'), ['code_retrait' => 'ABC234'])
            ->assertForbidden();
    }

    public function test_le_champ_de_code_est_affiche_quand_un_colis_attend(): void
    {
        $manager = $this->user('m7@ex.com');
        $this->tx($this->relay($manager), 'deposited', 'SHOW11');

        $this->actingAs($manager)->get(route('account.relay.dashboard'))
            ->assertOk()
            ->assertSee('data-retrait-express', false)
            ->assertSee(route('account.relay.pickup.code'), false);
    }
}
