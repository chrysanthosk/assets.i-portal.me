<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ThemeDesignTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_shows_the_design_picker_with_classic_selected_by_default(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/profile')
            ->assertOk()
            ->assertSee('data-design-picker', false)
            ->assertSee('Liquid Glass')
            ->assertSee('value="classic" checked', false);
    }

    public function test_a_user_can_choose_liquid_glass(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/profile/design', ['design' => 'glass'])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertSame('glass', $user->refresh()->design);
    }

    public function test_the_live_picker_gets_json(): void
    {
        $user = User::factory()->create(['design' => 'glass']);

        $this->actingAs($user)
            ->postJson('/profile/design', ['design' => 'classic'])
            ->assertOk()
            ->assertJson(['design' => 'classic']);

        $this->assertSame('classic', $user->refresh()->design);
    }

    public function test_unknown_designs_are_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson('/profile/design', ['design' => 'neon'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('design');

        $this->assertNull($user->refresh()->design);
    }

    public function test_guests_cannot_save_a_design(): void
    {
        $this->post('/profile/design', ['design' => 'glass'])->assertRedirect('/login');
    }

    public function test_the_saved_design_is_injected_into_the_pre_paint_script(): void
    {
        $user = User::factory()->create(['design' => 'glass']);

        $this->actingAs($user)->get('/profile')
            ->assertOk()
            ->assertSee('server = "glass"', false);
    }

    public function test_without_a_saved_design_the_device_preference_is_used(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/profile')
            ->assertOk()
            ->assertSee('server = null', false);
    }

    public function test_guest_pages_follow_the_device_preference(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('server = null', false)
            ->assertSee("localStorage.getItem('design')", false);
    }
}
