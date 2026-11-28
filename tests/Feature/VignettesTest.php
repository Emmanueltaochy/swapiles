<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\ListingImage;
use App\Models\User;
use App\Support\Vignette;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Vignettes légères des photos : les listes n'affichent plus les photos en taille réelle. */
class VignettesTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_vignette_remplace_la_photo_dans_les_listes_une_fois_prete(): void
    {
        Storage::fake('public');
        $img = imagecreatetruecolor(1600, 1200);
        imagefill($img, 0, 0, imagecolorallocate($img, 20, 120, 110));
        ob_start();
        imagejpeg($img, null, 92);
        Storage::disk('public')->put('listings/1/photo.jpg', ob_get_clean());

        $vendeuse = User::create(['name' => 'Lea', 'email' => 'lea@ex.com', 'password' => bcrypt('secret1234'), 'territoire' => 'La Réunion']);
        $robe = Listing::create(['user_id' => $vendeuse->id, 'title' => 'Robe', 'description' => 'Description de test assez longue.', 'price' => 20,
            'status' => 'published', 'listing_type' => 'achat', 'territoire' => 'La Réunion']);
        $origine = 'https://swapiles.com/storage/listings/1/photo.jpg';
        ListingImage::create(['listing_id' => $robe->id, 'url' => $origine, 'order' => 0]);

        // Pas encore de vignette : la photo d'origine (jamais d'image cassée).
        $this->assertSame($origine, Vignette::url($origine));

        $this->artisan('vignettes:generer')->assertSuccessful();

        $vignette = 'vignettes/480/listings/1/photo.jpg.webp';
        Storage::disk('public')->assertExists($vignette);
        [$l, $h] = getimagesize(Storage::disk('public')->path($vignette));
        $this->assertSame([480, 360], [$l, $h]);
        $this->assertLessThan(Storage::disk('public')->size('listings/1/photo.jpg'), Storage::disk('public')->size($vignette));

        $this->get(route('profiles.show', $vendeuse))->assertOk()->assertSee('/storage/' . $vignette, false);

        // Adresses non concernées : inchangées.
        $this->assertSame('https://cdn.ailleurs.com/a.jpg', Vignette::url('https://cdn.ailleurs.com/a.jpg'));
        $this->assertNull(Vignette::url(null));
        $this->assertNull(Vignette::cheminSource('/storage/../../.env.jpg'));
    }
}
