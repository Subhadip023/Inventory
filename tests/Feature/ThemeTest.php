<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ThemeTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_saved_theme_is_used_on_every_page_after_signing_in_again(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/user/settings', ['theme' => 'dark'])->assertSessionHasNoErrors();
        $this->flushSession(); // as after signing out, or on another device

        foreach (['/profile', '/'] as $page) {
            $this->actingAs($user)->get($page)->assertOk()
                ->assertInertia(fn (Assert $p) => $p->where('theme_mode', 'dark'))
                ->assertSee('class="dark"', false);
        }
    }

    public function test_the_old_settings_page_leads_to_the_profile(): void
    {
        $this->actingAs(User::factory()->create())->get('/user/settings')->assertRedirect('/profile');
    }

    public function test_the_system_theme_is_decided_by_the_device(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/user/settings', ['theme' => 'system']);

        $this->get('/profile')->assertInertia(fn (Assert $p) => $p->where('theme_mode', 'system'))
            ->assertDontSee('class="dark"', false)->assertSee('prefers-color-scheme', false);
    }

    public function test_visitors_and_people_who_never_chose_get_the_light_theme(): void
    {
        $this->get('/login')->assertInertia(fn (Assert $p) => $p->where('theme_mode', 'light'))->assertDontSee('class="dark"', false);

        $other = User::factory()->create();
        $this->actingAs($other)->post('/user/settings', ['theme' => 'dark']);
        $this->actingAs(User::factory()->create())->get('/profile')->assertInertia(fn (Assert $p) => $p->where('theme_mode', 'light'));
    }
}
