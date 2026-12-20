<?php

namespace App;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Operations
{
    public static function paused(string $scope): bool
    {
        if (DB::transactionLevel() > 0) {
            DB::select('select pg_advisory_xact_lock_shared(7318,hashtext(?))', [$scope]);
        }

        return (bool) DB::table('operational_controls')->where('scope', $scope)->orderByDesc('id')->value('paused');
    }

    public static function log(string $action, string $table, int $id): void
    {
        DB::table('audit_logs')->insert(['actor_id' => Auth::id(), 'action' => $action, 'entity_type' => $table, 'entity_id' => $id, 'correlation' => (string) Str::uuid()]);
    }
}
