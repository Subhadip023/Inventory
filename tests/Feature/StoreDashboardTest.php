<?php

namespace Tests\Feature;

use App\Models\Shop;
use App\Models\ShopUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StoreDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_the_owner_is_offered_the_edit_page(): void
    {
        [$owner, $staff] = User::factory()->count(2)->create();
        $shop = Shop::factory()->create(['user_id' => $owner->id]);
        $shop->users()->attach($owner->id, ['role' => ShopUser::Shop_ROLES['owner']]);
        $shop->users()->attach($staff->id, ['role' => ShopUser::Shop_ROLES['staff']]);

        foreach ([[$owner, true, 200], [$staff, false, 403]] as [$user, $canEdit, $status]) {
            $this->actingAs($user)->withSession(['current_shop' => $shop->id])->get('/store/dashboard')
                ->assertInertia(fn (Assert $page) => $page->where('can_edit_shop', $canEdit));
            $this->get("/shops/{$shop->id}/edit")->assertStatus($status);
        }
    }
}
