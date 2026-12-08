<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** www.swapiles.com renvoie vers swapiles.com (sessions et connexions Google / Facebook). */
class RedirectionWwwTest extends TestCase
{
    use RefreshDatabase;

    private ?string $avant = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->avant = $_SERVER['APP_CANONICAL_URL'] ?? null;
        $_SERVER['APP_CANONICAL_URL'] = $_ENV['APP_CANONICAL_URL'] = 'https://swapiles.com';
        putenv('APP_CANONICAL_URL=https://swapiles.com');
    }

    protected function tearDown(): void
    {
        if ($this->avant === null) {
            unset($_SERVER['APP_CANONICAL_URL'], $_ENV['APP_CANONICAL_URL']);
            putenv('APP_CANONICAL_URL');
        } else {
            $_SERVER['APP_CANONICAL_URL'] = $_ENV['APP_CANONICAL_URL'] = $this->avant;
            putenv('APP_CANONICAL_URL=' . $this->avant);
        }
        parent::tearDown();
    }

    public function test_www_redirige_vers_le_domaine_principal_en_gardant_le_chemin(): void
    {
        $this->get('https://www.swapiles.com/connexion?x=1')
            ->assertStatus(301)
            ->assertRedirect('https://swapiles.com/connexion?x=1');
    }

    public function test_domaine_principal_et_formulaires_non_touches(): void
    {
        $this->get('https://swapiles.com/connexion')->assertOk();
        $this->post('https://www.swapiles.com/connexion', [])->assertStatus(302)->assertSessionHasErrors();
    }
}
