<?php

namespace Tests\Feature;

use App\Discovery\Decision;
use App\Discovery\PublicationPolicy;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FoundationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame('iskolink_test', DB::selectOne('select current_database() as db')->db);
    }

    public function test_local_component_board(): void
    {
        $this->get('/preview/components')->assertOk()->assertSee('Component states')->assertSee('Verified source');
    }

    public function test_seeding_is_repeatable(): void
    {
        $this->seed();
        $this->seed();
        self::assertSame(4, DB::table('roles')->count());
        self::assertSame(18, DB::table('regions')->count());
    }

    public static function violations(): array
    {
        return [
            ['23505', "insert into role_user(user_id,role_id) select id,1 from users where email='fixture@example.test'"],
            ['23503', 'insert into role_user(user_id,role_id) values(-1,1)'],
            ['23502', 'insert into roles(name) values(null)'],
            ['23514', "update users set account_status='invalid' where email='fixture@example.test'"],
            ['23505', "insert into users(name,email,password) values('Name',' FIXTURE@example.test ','invalid')"],
        ];
    }

    #[DataProvider('violations')]
    public function test_database_rejects_invalid_writes(string $code, string $sql): void
    {
        $user = User::factory()->create(['email' => 'fixture@example.test']);
        DB::table('role_user')->insert(['user_id' => $user->id, 'role_id' => 1]);
        try {
            DB::statement($sql);
            self::fail('Invalid write succeeded');
        } catch (QueryException $e) {
            self::assertSame($code, (string) $e->getCode());
        }
    }

    public function test_notification_ownership_and_deletion(): void
    {
        $user = User::factory()->create();
        $user->notifications()->create(['id' => fake()->uuid(), 'type' => 'fixture', 'data' => ['body' => 'test']]);
        self::assertSame('test', $user->notifications()->firstOrFail()->data['body']);
        $this->expectException(QueryException::class);
        $user->delete();
    }

    public function test_observe_mode_kill_switch_and_source_permission(): void
    {
        $policy = new PublicationPolicy;
        config(['discovery.mode' => 'observe', 'discovery.automatic_publication' => true]);
        self::assertFalse($policy->allowsAutomation(Decision::Automatic, true));
        config(['discovery.mode' => 'controlled']);
        self::assertFalse($policy->allowsAutomation(Decision::Automatic, true));
        self::assertFalse($policy->allowsAutomation(Decision::Automatic, false));
        self::assertFalse($policy->allowsAutomation(Decision::Blocked, true));
        config(['discovery.automatic_publication' => false]);
        self::assertFalse($policy->allowsAutomation(Decision::Automatic, true));
    }
}
