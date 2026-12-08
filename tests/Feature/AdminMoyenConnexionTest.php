<?php

namespace Tests\Feature;

use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use App\Models\UserSession;
use App\Support\ConnexionSociale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Livewire\Livewire;
use Mockery;
use Tests\TestCase;

/** Admin : par quel moyen chaque membre s'est inscrit et s'est connecté. */
class AdminMoyenConnexionTest extends TestCase
{
    use RefreshDatabase;

    public function test_inscription_et_connexions_notees_avec_leur_moyen(): void
    {
        config()->set('services.google.client_id', 'x');
        config()->set('services.google.client_secret', 'y');

        // Inscription classique.
        $this->post(route('register.store'), ['name' => 'Paul', 'email' => 'paul@ex.com', 'password' => 'secret1234', 'password_confirmation' => 'secret1234', 'territoire' => 'Mayotte']);
        $paul = User::where('email', 'paul@ex.com')->firstOrFail();
        $this->assertSame('email', $paul->inscrit_via);
        $this->assertSame('email', UserSession::where('user_id', $paul->id)->where('event_type', 'registration')->value('methode'));

        // Inscription Google.
        $this->post('/deconnexion');
        $this->withSession([ConnexionSociale::SESSION => ['fournisseur' => 'google', 'id' => 'g-9', 'email' => 'lea@gmail.com', 'name' => 'Léa']])
            ->post(route('register.store'), ['name' => 'Léa', 'territoire' => 'Guyane']);
        $lea = User::where('email', 'lea@gmail.com')->firstOrFail();
        $this->assertSame('google', $lea->inscrit_via);
        $this->assertSame('google', UserSession::where('user_id', $lea->id)->value('methode'));

        // Paul se connecte ensuite avec Google : connexion notée « google », inscription inchangée.
        $this->post('/deconnexion');
        $g = (new GoogleUser)->setRaw(['email_verified' => true])->map(['id' => 'g-10', 'email' => 'paul@ex.com', 'name' => 'Paul']);
        $driver = Mockery::mock(\Laravel\Socialite\Two\GoogleProvider::class);
        $driver->shouldReceive('user')->andReturn($g);
        Socialite::shouldReceive('driver')->with('google')->andReturn($driver);
        $this->get(route('auth.google.retour'));
        $this->assertSame('google', UserSession::where('user_id', $paul->id)->where('event_type', 'login')->value('methode'));
        $this->assertSame('email', $paul->fresh()->inscrit_via);

        // Liste des membres : filtres « Inscrit via » et « Compte relié ».
        $admin = User::create(['name' => 'Admin', 'email' => 'cabinet@taochyconsulting.fr', 'password' => bcrypt('secret1234'), 'territoire' => 'La Réunion']);
        $this->actingAs($admin);
        Livewire::test(ListUsers::class)
            ->filterTable('inscrit_via', 'google')
            ->assertCanSeeTableRecords([$lea])->assertCanNotSeeTableRecords([$paul]);
        Livewire::test(ListUsers::class)
            ->filterTable('compte_relie', 'google')
            ->assertCanSeeTableRecords([$lea, $paul])->assertCanNotSeeTableRecords([$admin]);
    }
}
