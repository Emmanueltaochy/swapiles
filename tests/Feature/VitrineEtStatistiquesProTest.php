<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\User;
use App\Support\Horaires;
use App\Support\StatistiquesPro;
use App\Support\Telephone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class VitrineEtStatistiquesProTest extends TestCase
{
    use RefreshDatabase;

    private const SIRET = '73282932000074';

    private function membre(string $email, array $plus = []): User
    {
        $u = User::create(['name' => 'Friperie Kaz', 'email' => $email, 'password' => bcrypt('secret1234'), 'territoire' => 'La Réunion', 'email_verified_at' => now()]);
        $u->forceFill($plus)->save();

        return $u->fresh();
    }

    private function pro(string $email = 'pro@ex.com'): User
    {
        return $this->membre($email, ['pro_raison_sociale' => 'FRIPERIE KAZ SARL', 'pro_siret' => self::SIRET, 'pro_valide_at' => now(), 'pro_retrait_boutique' => true]);
    }

    private function annonce(User $vendeur, string $titre = 'Veste en jean'): Listing
    {
        return Listing::create(['user_id' => $vendeur->id, 'title' => $titre, 'description' => 'Description de test assez longue.', 'price' => 25,
            'currency' => 'EUR', 'listing_type' => 'achat', 'status' => 'published', 'territoire' => 'La Réunion']);
    }

    private function horaires(): array
    {
        $h = [];
        foreach (['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi'] as $j) {
            $h[$j] = ['m1' => '08:30', 'm2' => '12:00', 'a1' => '14:00', 'a2' => '18:30'];
        }
        $h['samedi'] = ['m1' => '09:00', 'm2' => '12:00', 'a1' => '', 'a2' => ''];

        return $h;
    }

    public function test_reserve_aux_pros(): void
    {
        $this->actingAs($this->membre('perso@ex.com'));
        $this->get(route('account.pro.vitrine'))->assertNotFound();
        $this->get(route('account.pro.stats'))->assertNotFound();
        $this->put(route('account.pro.vitrine.update'), [])->assertNotFound();
    }

    public function test_le_pro_regle_sa_vitrine_et_ses_clients_la_voient(): void
    {
        Storage::fake('public');
        Http::fake(['api-adresse.data.gouv.fr/*' => Http::response(['features' => [[
            'geometry' => ['coordinates' => [55.4500, -21.0100]],
            'properties' => ['score' => 0.92, 'postcode' => '97460'],
        ]]])]);
        $pro = $this->pro();

        $this->actingAs($pro)->get(route('account.pro.vitrine'))->assertOk()->assertSee('Ma vitrine')->assertSee('Horaires d’ouverture', false);

        $this->put(route('account.pro.vitrine.update'), [
            'logo' => UploadedFile::fake()->image('logo.png', 300, 300),
            'bio' => 'Friperie à Saint-Paul, arrivages chaque semaine.',
            'pro_adresse' => '12 rue du Port, 97460 Saint-Paul',
            'pro_telephone' => '0692 12 34 56',
            'pro_telephone_public' => '1',
            'pro_whatsapp' => '1',
            'horaires' => $this->horaires(),
        ])->assertRedirect(route('account.pro.vitrine'))->assertSessionHas('status');

        $pro->refresh();
        $this->assertSame(['08:30', '12:00'], $pro->pro_horaires['lundi'][0]);
        $this->assertSame([['09:00', '12:00']], $pro->pro_horaires['samedi']);
        $this->assertArrayNotHasKey('dimanche', $pro->pro_horaires);
        $this->assertEqualsWithDelta(-21.01, (float) $pro->pro_latitude, 0.0001);
        $this->assertStringStartsWith('/storage/avatars/', $pro->avatar);

        // Un mardi à 10 h à La Réunion : ouvert.
        Carbon::setTestNow(Carbon::parse('2026-12-15 10:00', 'Indian/Reunion'));
        auth()->logout();
        $this->get(route('profiles.show', $pro))->assertOk()
            ->assertSee('La boutique')
            ->assertSee('Ouvert · ferme à 12h')
            ->assertSee('tel:0692123456', false)
            ->assertSee('https://wa.me/262692123456', false)
            ->assertSee('google.com/maps/dir/?api=1&amp;destination=-21.01', false)
            ->assertSee('id="vitrine-carte"', false)
            ->assertSee('Retrait gratuit en boutique')
            ->assertSee('8h30 – 12h · 14h – 18h30');
        Carbon::setTestNow();
    }

    public function test_telephone_cache_si_le_pro_ne_veut_pas_l_afficher(): void
    {
        $pro = $this->pro();
        $pro->forceFill(['pro_telephone' => '0262 11 22 33', 'pro_telephone_public' => false, 'pro_whatsapp' => false, 'pro_adresse' => '1 rue A, 97400 Saint-Denis'])->save();

        $this->get(route('profiles.show', $pro))->assertOk()
            ->assertDontSee('tel:0262112233', false)
            ->assertDontSee('wa.me', false)
            ->assertDontSee('0262 11 22 33');
    }

    public function test_pas_de_vitrine_pour_un_particulier(): void
    {
        $perso = $this->membre('perso@ex.com', ['pro_horaires' => ['lundi' => [['08:00', '18:00']]], 'pro_telephone' => '0692000000', 'pro_telephone_public' => true]);

        $this->get(route('profiles.show', $perso))->assertOk()->assertDontSee('data-vitrine-pro', false)->assertDontSee('tel:0692000000', false);
    }

    public function test_ouvert_ou_ferme_a_l_heure_de_l_ile(): void
    {
        $semaine = Horaires::depuisSaisie($this->horaires());

        $this->assertSame('Fermé · ouvre à 14h', Horaires::etat($semaine, 'La Réunion', Carbon::parse('2026-12-15 12:30', 'Indian/Reunion'))['texte']);
        $this->assertSame('Fermé · ouvre lundi à 8h30', Horaires::etat($semaine, 'La Réunion', Carbon::parse('2026-12-19 13:00', 'Indian/Reunion'))['texte']);
        $this->assertSame('Fermé · ouvre demain à 8h30', Horaires::etat($semaine, 'La Réunion', Carbon::parse('2026-12-15 19:00', 'Indian/Reunion'))['texte']);
        // Même instant : 10 h en Martinique = 18 h à La Réunion.
        $instant = Carbon::parse('2026-12-15 10:00', 'America/Martinique');
        $this->assertTrue(Horaires::etat($semaine, 'Martinique', $instant)['ouvert']);
        $this->assertSame('Ouvert · ferme à 18h30', Horaires::etat($semaine, 'La Réunion', $instant)['texte']);
        $this->assertNull(Horaires::etat(null, 'La Réunion'));
    }

    public function test_numeros_whatsapp_des_iles(): void
    {
        $this->assertSame('262692123456', Telephone::international('0692 12 34 56'));
        $this->assertSame('262639123456', Telephone::international('06 39 12 34 56'));
        $this->assertSame('590690123456', Telephone::international('0690.12.34.56'));
        $this->assertSame('596696123456', Telephone::international('0696123456'));
        $this->assertSame('594694123456', Telephone::international('0694 12 34 56'));
        $this->assertSame('262692123456', Telephone::international('+262 692 12 34 56'));
        $this->assertNull(Telephone::international('12'));
    }

    public function test_statistiques_sur_7_et_30_jours(): void
    {
        $pro = $this->pro();
        $autre = $this->pro('autre@ex.com');
        $client = $this->membre('client@ex.com');
        $veste = $this->annonce($pro, 'Veste en jean');
        $robe = $this->annonce($pro, 'Robe longue');
        $ailleurs = $this->annonce($autre, 'Annonce d’un autre pro');

        DB::table('listing_vues_jours')->insert([
            ['listing_id' => $veste->id, 'jour' => now()->toDateString(), 'vues' => 12],
            ['listing_id' => $veste->id, 'jour' => now()->subDays(20)->toDateString(), 'vues' => 30],
            ['listing_id' => $robe->id, 'jour' => now()->subDay()->toDateString(), 'vues' => 4],
            ['listing_id' => $ailleurs->id, 'jour' => now()->toDateString(), 'vues' => 99],
        ]);
        DB::table('favorites')->insert([
            ['user_id' => $client->id, 'listing_id' => $veste->id, 'created_at' => now(), 'updated_at' => now()],
            ['user_id' => $pro->id, 'listing_id' => $robe->id, 'created_at' => now(), 'updated_at' => now()], // le sien : ne compte pas
        ]);
        DB::table('messages')->insert([
            ['listing_id' => $veste->id, 'sender_id' => $client->id, 'receiver_id' => $pro->id, 'body' => 'Dispo ?', 'created_at' => now(), 'updated_at' => now()],
            ['listing_id' => $veste->id, 'sender_id' => $client->id, 'receiver_id' => $pro->id, 'body' => 'Taille ?', 'created_at' => now(), 'updated_at' => now()],
            ['listing_id' => $veste->id, 'sender_id' => $pro->id, 'receiver_id' => $client->id, 'body' => 'Oui', 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('analytics_events')->insert([
            ['path' => '/profil/' . $pro->id, 'visitor_id' => 'v1', 'user_id' => null, 'created_at' => now(), 'method' => 'GET'],
            ['path' => '/profil/' . $pro->id, 'visitor_id' => 'v1', 'user_id' => null, 'created_at' => now(), 'method' => 'GET'],
            ['path' => '/profil/' . $pro->id, 'visitor_id' => 'v2', 'user_id' => $client->id, 'created_at' => now(), 'method' => 'GET'],
            ['path' => '/profil/' . $pro->id, 'visitor_id' => 'v3', 'user_id' => $pro->id, 'created_at' => now(), 'method' => 'GET'], // lui-même
        ]);

        $sept = StatistiquesPro::calculer($pro, 7);
        $this->assertSame(16, $sept['totaux']['vues']);
        $this->assertSame(1, $sept['totaux']['favoris']);
        $this->assertSame(1, $sept['totaux']['conversations']);
        $this->assertSame(2, $sept['totaux']['messages']);
        $this->assertSame(2, $sept['totaux']['visites']);
        $this->assertSame('Veste en jean', $sept['annonces']->first()->titre);
        $this->assertSame(46, StatistiquesPro::calculer($pro, 30)['totaux']['vues']);

        $this->actingAs($pro)->get(route('account.pro.stats'))->assertOk()
            ->assertSee('Mes statistiques')->assertSee('Veste en jean')->assertSee('Robe longue')
            ->assertDontSee('Annonce d’un autre pro', false);
        $this->get(route('account.pro.stats', ['jours' => 30]))->assertOk()->assertSee('46');
        $this->get(route('account.pro.ventes'))->assertOk()
            ->assertSee(route('account.pro.vitrine'), false)->assertSee(route('account.pro.stats'), false);
    }
}
