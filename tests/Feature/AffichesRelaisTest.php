<?php

namespace Tests\Feature;

use App\Models\RelayPoint;
use App\Models\User;
use App\Support\AffichesRelais;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AffichesRelaisTest extends TestCase
{
    use RefreshDatabase;

    private function relais(): array
    {
        $gerant = User::factory()->create();
        $point = RelayPoint::create([
            'name' => 'Tabac du Port',
            'manager_user_id' => $gerant->id,
            'territoire' => 'reunion',
            'address' => '12 rue du Port',
            'postal_code' => '97420',
            'city' => 'Le Port',
            'opening_hours' => 'Lun–Sam 8h–18h',
            'is_active' => true,
        ]);

        return [$gerant, $point];
    }

    public function test_le_gerant_voit_ses_affiches_depuis_son_espace(): void
    {
        [$gerant, $point] = $this->relais();

        $this->actingAs($gerant)->get(route('account.relay.dashboard'))
            ->assertOk()->assertSee(route('account.relay.affiches'), false);

        $page = $this->actingAs($gerant)->get(route('account.relay.affiches'))->assertOk();
        foreach (AffichesRelais::AFFICHES as $cle => $a) {
            $page->assertSee($a['titre'])->assertSee(route('account.relay.affiche', [$point, $cle]), false);
        }
    }

    public function test_chaque_affiche_se_telecharge_en_pdf_d_une_page_a_son_nom(): void
    {
        [$gerant, $point] = $this->relais();

        foreach (array_keys(AffichesRelais::AFFICHES) as $cle) {
            $r = $this->actingAs($gerant)->get(route('account.relay.affiche', [$point, $cle]));
            $r->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $pdf = $r->streamedContent();
            $this->assertStringStartsWith('%PDF', $pdf, $cle);
            $this->assertSame(1, preg_match_all('#/Type\s*/Page[^s]#', $pdf), "$cle doit tenir sur une page");
            $this->assertStringContainsString('tabac-du-port', (string) $r->headers->get('Content-Disposition'));

            $html = $this->actingAs($gerant)->get(route('account.relay.affiche', [$point, $cle, 'vue' => 'html']))
                ->assertOk()->assertSee('Tabac du Port');
            if ($cle !== 'autocollants') {
                $html->assertSee('data:image/png;base64', false); // QR code
            }
        }
    }

    public function test_apercu_dans_l_appli_avec_retour_aux_affiches(): void
    {
        [$gerant, $point] = $this->relais();

        $this->actingAs($gerant)->get(route('account.relay.affiche', [$point, 'comptoir', 'vue' => 'apercu']))
            ->assertOk()
            ->assertSee('Retour aux affiches')
            ->assertSee('data-largeur="559"', false)
            ->assertSee(route('account.relay.affiche', [$point, 'comptoir']), false);
    }

    public function test_un_autre_membre_n_a_pas_acces_aux_affiches(): void
    {
        [, $point] = $this->relais();
        $autre = User::factory()->create();

        $this->actingAs($autre)->get(route('account.relay.affiches'))->assertForbidden();
        $this->actingAs($autre)->get(route('account.relay.affiche', [$point, 'vitrine-a4']))->assertForbidden();
    }

    public function test_un_visiteur_doit_se_connecter(): void
    {
        [, $point] = $this->relais();

        $this->get(route('account.relay.affiche', [$point, 'vitrine-a4']))->assertRedirect();
        $this->get(route('account.relay.affiches'))->assertRedirect();
    }

    public function test_affiche_inconnue(): void
    {
        [$gerant, $point] = $this->relais();

        $this->actingAs($gerant)->get(route('account.relay.affiche', [$point, 'inconnue']))->assertNotFound();
    }

    public function test_le_qr_code_mene_a_l_appli_avec_la_source(): void
    {
        $this->assertSame(url('/app') . '?src=affiche-flyers', AffichesRelais::lien('flyers'));
        $this->assertStringStartsWith('data:image/png;base64,', AffichesRelais::qr('https://swapiles.com/app'));
    }
}
