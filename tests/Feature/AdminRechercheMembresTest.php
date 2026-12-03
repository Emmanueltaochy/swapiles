<?php

namespace Tests\Feature;

use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Admin > Membres : la recherche trouve aussi l'e-mail et la raison sociale. */
class AdminRechercheMembresTest extends TestCase
{
    use RefreshDatabase;

    private function membre(string $nom, string $email, array $plus = []): User
    {
        $u = User::create([
            'name' => $nom, 'email' => $email, 'password' => bcrypt('secret1234'),
            'territoire' => 'La Réunion', 'email_verified_at' => now(),
        ]);
        if ($plus) {
            $u->forceFill($plus)->save();
        }

        return $u;
    }

    public function test_la_recherche_trouve_un_membre_par_son_email(): void
    {
        $admin = $this->membre('Admin', 'cabinet@taochyconsulting.fr');
        $marie = $this->membre('Marie Dupont', 'zorglub974@gmail.com');
        $paul = $this->membre('Paul Martin', 'paul.martin@ex.com');
        $this->actingAs($admin);

        Livewire::test(ListUsers::class)
            ->searchTable('zorglub')
            ->assertCanSeeTableRecords([$marie])
            ->assertCanNotSeeTableRecords([$paul]);

        Livewire::test(ListUsers::class)
            ->searchTable('Paul')
            ->assertCanSeeTableRecords([$paul])
            ->assertCanNotSeeTableRecords([$marie]);
    }

    public function test_la_recherche_trouve_un_pro_par_sa_raison_sociale(): void
    {
        $admin = $this->membre('Admin', 'cabinet@taochyconsulting.fr');
        $pro = $this->membre('Kevin', 'kevin@ex.com', ['pro_raison_sociale' => 'MY FOOT RUN SAS']);
        $autre = $this->membre('Lucie', 'lucie@ex.com');
        $this->actingAs($admin);

        Livewire::test(ListUsers::class)
            ->searchTable('foot run')
            ->assertCanSeeTableRecords([$pro])
            ->assertCanNotSeeTableRecords([$autre]);
    }
}
