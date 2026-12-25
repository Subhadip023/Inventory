<?php

namespace Tests\Feature;

use App\Models\Shop;
use App\Models\ShopUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** The dashboards warn when backup.sh stops working. */
class BackupStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_owner_is_warned_and_a_worker_is_not(): void
    {
        Storage::fake('local');
        $this->travelTo('2026-12-26 06:00:00');
        $owner = User::factory()->create();
        $worker = User::factory()->create();
        $shop = Shop::factory()->create(['user_id' => $owner->id]);
        $shop->users()->attach([$owner->id => ['role' => ShopUser::Shop_ROLES['owner']], $worker->id => ['role' => ShopUser::Shop_ROLES['staff']]]);
        $open = fn (User $user) => $this->actingAs($user)->withSession(['current_shop' => $shop->id])->get('/store/dashboard')->assertOk();
        $sees = fn (?string $state) => $open($owner)->assertInertia(fn (Assert $p) => $p->where('backup.state', $state));
        $write = fn (string $result, string $good, string $reason = '') => Storage::disk('local')->put('backup-status.json',
            json_encode(['result' => $result, 'tried_at' => '2026-12-25T18:10:00Z', 'last_success' => $good, 'reason' => $reason]));

        $sees('never');
        $write('ok', '2026-12-25T18:10:00Z');
        $sees('ok');
        $write('ok', '2026-12-24T17:59:00Z'); // 36 hours and a minute ago
        $sees('late');
        $write('failed', '2026-12-24T18:10:00Z', 'Google Drive did not take the file.');
        $open($owner)->assertInertia(fn (Assert $p) => $p->where('backup', ['state' => 'failed', 'last_success' => '24 Dec 2026, 11:40 PM', 'reason' => 'Google Drive did not take the file.']));
        $write('failed', '');
        $sees('failed');
        Storage::disk('local')->put('backup-status.json', 'not json');
        $sees('never');

        $open($worker)->assertInertia(fn (Assert $p) => $p->where('backup', null));
        $admin = User::factory()->create()->forceFill(['is_super_admin' => true]);
        $admin->save();
        $this->actingAs($admin)->get('/superadmin/dashboard')->assertInertia(fn (Assert $p) => $p->where('backup.state', 'never'));
    }
}
