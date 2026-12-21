<?php

namespace Tests\Feature;

use App\Models\User;
use App\Trust\IndependentApproval;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PermissionTest extends TestCase
{
    use DatabaseTransactions;

    public function test_single_administrator_version_and_revocation(): void
    {
        self::assertSame('iskolink_test', DB::selectOne('select current_database() as db')->db);
        $a = User::factory()->create();
        $b = User::factory()->create();
        $approval = new IndependentApproval;
        $role = DB::table('roles')->where('name', 'administrator')->value('id');
        self::assertFalse($a->hasPermission('approve-trust-change'));
        foreach ([$a, $b] as $user) {
            DB::table('role_user')->insert(['role_id' => $role, 'user_id' => $user->id]);
        }
        self::assertTrue($approval->eligible($a, $a, 'v1', 'v1'));
        self::assertFalse($approval->eligible($a, $b, 'v1', 'v2'));
        self::assertTrue($approval->eligible($a, $b, 'v1', 'v1'));
        self::assertFalse($b->hasPermission('manage-staff'));
        DB::table('users')->where('id', $b->id)->update(['account_status' => 'suspended']);
        self::assertFalse($approval->eligible($a, $b, 'v1', 'v1'));
        DB::table('role_permission')->where('role_id', $role)->delete();
        $this->seed();
        self::assertFalse($a->hasPermission('approve-trust-change'));
    }
}
