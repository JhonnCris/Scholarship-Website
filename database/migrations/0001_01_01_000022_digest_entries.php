<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE TABLE digest_entries(notification_id uuid REFERENCES notifications, event_id bigint REFERENCES scholarship_events, PRIMARY KEY(notification_id,event_id))');
        DB::statement('CREATE INDEX digest_event ON digest_entries(event_id)');
    }

    public function down(): void
    {
        DB::statement('DROP TABLE digest_entries');
    }
};
