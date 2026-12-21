<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class LocalMailQueueTest extends TestCase
{
    use DatabaseTransactions;

    public function test_local_queue_release_retry_and_verification_template(): void
    {
        self::assertSame('iskolink_test', DB::selectOne('select current_database() as db')->db);
        self::assertSame('array', config('mail.default'));
        $user = User::factory()->unverified()->create(['email' => 'worker@example.test']);
        $queue = 'isolated-'.bin2hex(random_bytes(8));
        Queue::connection('database')->push(new LocalVerificationJob($user->id), '', $queue);
        $transport = Mail::mailer('array')->getSymfonyTransport();
        foreach ([1, 2] as $attempt) {
            Artisan::call('queue:work', ['connection' => 'database', '--once' => true, '--queue' => $queue, '--tries' => 2, '--sleep' => 0]);
            self::assertSame(2 - $attempt, DB::table('jobs')->where('queue', $queue)->count());
            self::assertCount($attempt - 1, $transport->messages());
        }
        $message = $transport->messages()->first()->getOriginalMessage();
        self::assertSame('worker@example.test', $message->getTo()[0]->getAddress());
        self::assertStringContainsString('/email/verify/', $message->getHtmlBody());
        self::assertStringContainsString('signature=', $message->getHtmlBody());
    }
}

final class LocalVerificationJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $userId) {}

    public function handle(): void
    {
        if (! app()->environment('testing') || config('mail.default') !== 'array') {
            throw new \LogicException('Local mail only');
        }
        if ($this->attempts() === 1) {
            $this->release(0);

            return;
        }
        User::findOrFail($this->userId)->sendEmailVerificationNotification();
    }
}
