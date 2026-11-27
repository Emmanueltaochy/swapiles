<?php

namespace Tests\Feature;

use App\Filament\Pages\PushBroadcast;
use App\Jobs\RelancePortefeuille;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

/** Relance (lancée à la main) des portefeuilles commencés sans être finis. */
class RelancePortefeuilleTest extends TestCase
{
    use RefreshDatabase;

    private function membre(string $email, array $stripe = []): User
    {
        $u = User::create(['name' => ucfirst(strtok($email, '@')), 'email' => $email, 'password' => bcrypt('secret1234'), 'territoire' => 'La Réunion']);
        $u->forceFill($stripe)->save();

        return $u;
    }

    public function test_relance_seulement_les_portefeuilles_pas_finis_et_une_seule_fois(): void
    {
        Cache::flush();
        Mail::fake();
        $admin = $this->membre('cabinet@taochyconsulting.fr');
        $bloquee = $this->membre('lea@ex.com', ['stripe_account_id' => 'acct_1', 'stripe_details_submitted' => false]);
        $this->membre('paul@ex.com', ['stripe_account_id' => 'acct_2', 'stripe_details_submitted' => true]);
        $this->membre('ines@ex.com'); // jamais commencé
        $this->membre('bob@ex.com', ['stripe_account_id' => 'acct_3', 'is_banned' => true]);

        $this->assertSame([$bloquee->id], RelancePortefeuille::cibles()->all());

        $this->actingAs($admin);
        $page = Livewire::test(PushBroadcast::class)->assertSee('Portefeuilles commencés mais pas finis (1)');

        // Aperçu : rien chez les membres.
        $page->call('apercuRelancePortefeuille');
        $this->assertSame(0, Notification::where('type', RelancePortefeuille::TYPE)->count());

        $page->call('lancerRelancePortefeuille');
        $page->call('lancerRelancePortefeuille'); // double appui : rien de plus

        $notif = Notification::where('type', RelancePortefeuille::TYPE)->sole();
        $this->assertSame($bloquee->id, $notif->user_id);
        $this->assertSame([], RelancePortefeuille::cibles()->all(), 'Personne n’est relancé deux fois en 30 jours.');

        // Relancer le même paquet ne renvoie rien.
        (new RelancePortefeuille([$bloquee->id]))->handle();
        $this->assertSame(1, Notification::where('type', RelancePortefeuille::TYPE)->count());
    }

    public function test_l_email_contient_le_lien_d_activation(): void
    {
        $html = RelancePortefeuille::email('Léa', 'https://swapiles.com/portefeuille/activer');
        $this->assertStringContainsString('https://swapiles.com/portefeuille/activer', $html);
        $this->assertStringContainsString('Bonjour Léa', $html);
    }
}
