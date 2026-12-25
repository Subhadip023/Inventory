<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PrivacyTest extends TestCase
{
    use RefreshDatabase;

    public function test_anyone_can_read_the_privacy_policy(): void
    {
        $this->get('/privacy')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Privacy'));
        $this->actingAs(User::factory()->create())->get('/privacy')->assertOk();
    }
}
