<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Dans l'appli : pas de pied de page du site, mais une rubrique « Aide et
 * infos » dans le menu avec les pages juridiques (exigées par Apple et Google).
 */
class AppliPiedDePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_dans_l_appli_la_page_est_marquee_et_le_menu_contient_les_pages_juridiques(): void
    {
        $page = $this->withHeader('User-Agent', 'Mozilla/5.0 (iPhone) SwapilesApp SwapilesApp/1.1')
            ->get(route('faq'));

        $page->assertOk()
            ->assertSee('data-appli="1"', false)
            ->assertSee('data-seulement-appli', false)
            ->assertSee('Aide et infos')
            ->assertSee(route('legal.cgu'), false)
            ->assertSee(route('legal.privacy'), false)
            ->assertSee(route('legal.mentions'), false);
    }

    public function test_sur_le_site_le_pied_de_page_reste_et_la_page_n_est_pas_marquee(): void
    {
        $page = $this->withHeader('User-Agent', 'Mozilla/5.0 (iPhone) Safari/604.1')
            ->get(route('faq'));

        $page->assertOk()
            ->assertSee('data-pied-site', false)
            ->assertDontSee('<html lang="fr" data-appli="1">', false)
            ->assertSee('Mentions légales');
    }
}
