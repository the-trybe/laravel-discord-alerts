<?php

namespace TheTrybe\DiscordAlerts\Tests\Unit;

use Exception;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Jobs\Job;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Mockery;
use TheTrybe\DiscordAlerts\JobFailedListener;
use TheTrybe\DiscordAlerts\Tests\TestCase;

class JobFailedListenerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Http::fake([
            'discord.com/*' => Http::response(['id' => '123'], 200)
        ]);
        Log::spy();
    }

    /** @test */
    public function it_handles_job_failed_event(): void
    {
        $listener = new JobFailedListener();

        $job = Mockery::mock(Job::class);
        $job->shouldReceive('resolveName')->andReturn('App\Jobs\TestJob');
        $job->shouldReceive('attempts')->andReturn(3);
        $job->shouldReceive('getQueue')->andReturn('default');
        $job->shouldReceive('getRawBody')->andReturn(json_encode([
            'displayName' => 'App\Jobs\TestJob',
            'job' => 'Illuminate\Queue\CallQueuedHandler@call',
        ]));

        $exception = new Exception('Job failed');

        $event = new JobFailed('redis', $job, $exception);

        $listener->handle($event);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'discord.com/api/webhooks/');
        });
    }

    /** @test */
    public function it_extracts_job_data_from_event(): void
    {
        $listener = new JobFailedListener();

        $job = Mockery::mock(Job::class);
        $job->shouldReceive('resolveName')->andReturn('App\Jobs\TestJob');
        $job->shouldReceive('attempts')->andReturn(2);
        $job->shouldReceive('getQueue')->andReturn('emails');
        $job->shouldReceive('getRawBody')->andReturn(json_encode([
            'displayName' => 'App\Jobs\TestJob',
            'job' => 'Illuminate\Queue\CallQueuedHandler@call',
        ]));

        $exception = new Exception('Test error');
        $event = new JobFailed('redis', $job, $exception);

        $listener->handle($event);

        Http::assertSent(function ($request) {
            $embed = $request['embeds'][0];

            $queueField = collect($embed['fields'])->firstWhere('name', '📮 Queue');
            $connectionField = collect($embed['fields'])->firstWhere('name', '🔌 Connection');

            return $queueField['value'] === 'emails' &&
                   $connectionField['value'] === 'redis';
        });
    }

    /** @test */
    public function it_handles_invalid_json_payload_gracefully(): void
    {
        $listener = new JobFailedListener();

        $job = Mockery::mock(Job::class);
        $job->shouldReceive('resolveName')->andReturn('App\Jobs\TestJob');
        $job->shouldReceive('attempts')->andReturn(1);
        $job->shouldReceive('getQueue')->andReturn('default');
        $job->shouldReceive('getRawBody')->andReturn('invalid json{');

        $exception = new Exception('Test');
        $event = new JobFailed('redis', $job, $exception);

        // Should not throw exception
        $listener->handle($event);

        // Verify a Discord webhook was still sent
        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'discord.com/api/webhooks/');
        });
    }

    /** @test */
    public function it_handles_listener_failures_without_breaking_queue(): void
    {
        $listener = new JobFailedListener();

        $job = Mockery::mock(Job::class);
        $job->shouldReceive('resolveName')->andReturn('App\Jobs\TestJob');
        $job->shouldReceive('attempts')->andThrow(new Exception('Unexpected error'));

        $exception = new Exception('Job failed');
        $event = new JobFailed('redis', $job, $exception);

        // Should not throw exception - this is the critical behavior
        try {
            $listener->handle($event);
            $threwException = false;
        } catch (\Throwable $e) {
            $threwException = true;
        }

        $this->assertFalse($threwException, 'Listener should not throw exceptions');
    }

    /** @test */
    public function it_uses_default_values_for_missing_data(): void
    {
        $listener = new JobFailedListener();

        $job = Mockery::mock(Job::class);
        $job->shouldReceive('resolveName')->andReturn('App\Jobs\TestJob');
        $job->shouldReceive('attempts')->andReturn(1);
        $job->shouldReceive('getQueue')->andReturn(null);  // No queue name
        $job->shouldReceive('getRawBody')->andReturn('{}');

        $exception = new Exception('Test');
        $event = new JobFailed(null, $job, $exception);  // No connection name

        $listener->handle($event);

        Http::assertSent(function ($request) {
            $embed = $request['embeds'][0];

            $queueField = collect($embed['fields'])->firstWhere('name', '📮 Queue');
            $connectionField = collect($embed['fields'])->firstWhere('name', '🔌 Connection');

            return $queueField['value'] === 'default' &&
                   ($connectionField['value'] === 'unknown' || $connectionField['value'] === 'default');
        });
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }
}
