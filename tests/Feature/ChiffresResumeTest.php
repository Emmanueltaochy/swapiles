<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChiffresResumeTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_resume_des_chiffres_tourne_sans_donnee_personnelle(): void
    {
        \App\Models\User::create(['name' => 'Léa Secrète', 'email' => 'lea.secrete@ex.com', 'password' => bcrypt('x'), 'territoire' => 'La Réunion']);

        $this->artisan('chiffres:resume')
            ->expectsOutputToContain('Inscrits : 1')
            ->doesntExpectOutputToContain('lea.secrete@ex.com')
            ->assertSuccessful();

        // Journal GitHub : aucun « 3 » en clair (il serait masqué).
        $this->artisan('chiffres:resume --journal')->doesntExpectOutputToContain('3')->assertSuccessful();
    }
}
