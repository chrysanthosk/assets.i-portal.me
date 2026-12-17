<?php

namespace Tests\Feature;

use App\Models\PortalSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BrandAssetsTest extends TestCase
{
    use RefreshDatabase;

    public function test_app_icons_have_the_right_sizes_and_opaque_corners(): void
    {
        foreach (['apple-touch-icon.png' => 180, 'icon-192.png' => 192, 'icon-512.png' => 512] as $file => $size) {
            $path = public_path($file);
            $this->assertFileExists($path);
            [$w, $h] = getimagesize($path);
            $this->assertSame([$size, $size], [$w, $h], $file);

            if (function_exists('imagecreatefrompng')) {
                // Full-bleed: the OS masks the corners itself, so they must not be transparent
                $img = imagecreatefrompng($path);
                foreach ([[0, 0], [$size - 1, 0], [0, $size - 1], [$size - 1, $size - 1]] as [$x, $y]) {
                    $alpha = (imagecolorat($img, $x, $y) >> 24) & 0x7F;
                    $this->assertSame(0, $alpha, "{$file} corner {$x},{$y}");
                }
            }
        }
        $this->assertFileExists(public_path('favicon.svg'));
        $this->assertGreaterThan(0, filesize(public_path('favicon.ico')));
    }

    public function test_manifest_uses_the_portal_name_and_existing_icons(): void
    {
        PortalSetting::set('portal_name', 'CK Assets');

        $json = $this->get('/manifest.webmanifest')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/manifest+json')
            ->json();

        $this->assertSame('CK Assets', $json['name']);
        foreach ($json['icons'] as $icon) {
            $this->assertFileExists(public_path(ltrim($icon['src'], '/')));
        }
    }

    public function test_pages_carry_the_logo_and_icons(): void
    {
        $this->get('/login')->assertOk()
            ->assertSee('class="brand-glyph"', false)
            ->assertSee('href="/favicon.svg"', false)
            ->assertSee('rel="manifest"', false);

        $this->actingAs(User::factory()->create())->get('/profile')->assertOk()
            ->assertSee('class="brand-glyph"', false)
            ->assertSee('rel="apple-touch-icon"', false);
    }
}
