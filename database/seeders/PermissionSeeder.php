<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        $review = ['review', 'investigate', 'suspend-listing'];
        $admin = [...$review, 'manage-sources', 'run-discovery', 'remove-listing', 'request-restoration',
            'manage-students', 'view-health', 'view-analytics', 'approve-trust-change'];
        $grants = [
            'student' => ['manage-own-profile', 'manage-own-applications', 'report-listing'],
            'reviewer' => $review,
            'administrator' => $admin,
            'super_administrator' => [...$admin, 'manage-staff', 'manage-permissions', 'manage-security',
                'control-publication', 'control-emergency', 'read-critical-audit'],
        ];

        DB::transaction(function () use ($grants) {
            // Re-seeding must never reinstate a revoked grant.
            foreach (array_unique(array_merge(...array_values($grants))) as $name) {
                $created = DB::table('permissions')->insertOrIgnore(['name' => $name]);
                if (! $created) {
                    continue;
                }
                $id = DB::table('permissions')->where('name', $name)->sole()->id;
                foreach ($grants as $target => $permissions) {
                    if (in_array($name, $permissions, true)) {
                        DB::table('role_permission')->insert([
                            'permission_id' => $id,
                            'role_id' => DB::table('roles')->where('name', $target)->sole()->id,
                        ]);
                    }
                }
            }
        });
    }
}
