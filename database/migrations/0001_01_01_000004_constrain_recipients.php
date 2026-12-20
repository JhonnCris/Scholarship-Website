<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('LOCK TABLE notifications IN ACCESS EXCLUSIVE MODE');
        if (DB::table('notifications')->where('notifiable_type', '<>', User::class)->exists()) {
            throw new RuntimeException('Unexpected recipient type. Review before migrating.');
        }
        DB::statement('ALTER TABLE notifications RENAME COLUMN notifiable_id TO user_id');
        DB::statement('ALTER TABLE notifications DROP COLUMN notifiable_type');
        DB::statement('ALTER TABLE notifications ADD CONSTRAINT recipient_event_unique UNIQUE (user_id, deduplication_key),
            ADD CONSTRAINT notifications_recipient FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE sessions ADD CONSTRAINT sessions_owner FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE sessions DROP CONSTRAINT sessions_owner');
        DB::statement('ALTER TABLE notifications DROP CONSTRAINT notifications_recipient, DROP CONSTRAINT recipient_event_unique');
        DB::statement('ALTER TABLE notifications RENAME COLUMN user_id TO notifiable_id');
        DB::statement('ALTER TABLE notifications ADD COLUMN notifiable_type varchar(255)');
        DB::table('notifications')->update(['notifiable_type' => User::class]);
        DB::statement('ALTER TABLE notifications ALTER COLUMN notifiable_type SET NOT NULL');
        DB::statement('CREATE INDEX notifications_notifiable_type_notifiable_id_index ON notifications(notifiable_type, notifiable_id)');
        DB::statement('CREATE UNIQUE INDEX recipient_event_unique ON notifications(notifiable_type, notifiable_id, deduplication_key)');
    }
};
