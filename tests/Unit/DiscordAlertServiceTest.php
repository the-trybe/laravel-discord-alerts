<?php

namespace TheTrybe\DiscordAlerts\Tests\Unit;

use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use TheTrybe\DiscordAlerts\DiscordAlertService;
use TheTrybe\DiscordAlerts\Tests\TestCase;

class DiscordAlertServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Log::spy();
    }

    /** @test */
    public function it_sends_discord_alert_on_job_failure(): void
    {
        Http::fake([
            'discord.com/*' => Http::response(['id' => '123'], 200)
        ]);

        $service = new DiscordAlertService();
        $exception = new Exception('Test exception message');

        $service->sendJobFailureAlert(
            jobClass: 'App\Jobs\TestJob',
            exception: $exception,
            jobData: [
                'queue' => 'default',
                'connection' => 'redis'
            ],
            attempts: 3
        );

        Http::assertSent(function ($request) {
            return $request->url() === 'https://discord.com/api/webhooks/123456789/test-webhook-token' &&
                   isset($request['embeds']) &&
                   $request['embeds'][0]['title'] === '🚨 Job Failed: TestJob';
        });

        Log::shouldHaveReceived('info')
            ->with('Discord alert sent for failed job: App\Jobs\TestJob')
            ->once();
    }

    /** @test */
    public function it_does_not_send_alert_when_disabled(): void
    {
        config(['discord-alerts.enabled' => false]);

        Http::fake();

        $service = new DiscordAlertService(enabled: false);
        $exception = new Exception('Test exception');

        $service->sendJobFailureAlert(
            jobClass: 'App\Jobs\TestJob',
            exception: $exception
        );

        Http::assertNothingSent();

        Log::shouldHaveReceived('debug')
            ->with('Discord alerts are disabled')
            ->once();
    }

    /** @test */
    public function it_does_not_send_alert_when_webhook_url_is_empty(): void
    {
        Http::fake();

        $service = new DiscordAlertService(webhookUrl: '');
        $exception = new Exception('Test exception');

        $service->sendJobFailureAlert(
            jobClass: 'App\Jobs\TestJob',
            exception: $exception
        );

        Http::assertNothingSent();

        Log::shouldHaveReceived('warning')
            ->with('Discord webhook URL is not configured')
            ->once();
    }

    /** @test */
    public function it_validates_webhook_url_format(): void
    {
        Http::fake();

        $service = new DiscordAlertService(webhookUrl: 'https://invalid-url.com/webhook');
        $exception = new Exception('Test exception');

        $service->sendJobFailureAlert(
            jobClass: 'App\Jobs\TestJob',
            exception: $exception
        );

        Http::assertNothingSent();

        Log::shouldHaveReceived('error')
            ->with('Invalid Discord webhook URL format')
            ->once();
    }

    /** @test */
    public function it_includes_environment_based_colors(): void
    {
        // Test default/testing environment (yellow)
        Http::fake([
            'discord.com/*' => Http::response(['id' => '123'], 200)
        ]);

        $service = new DiscordAlertService();
        $exception = new Exception('Test');

        $service->sendJobFailureAlert('App\Jobs\TestJob', $exception);

        Http::assertSent(function ($request) {
            return $request['embeds'][0]['color'] === 0xFFFF00; // Yellow for testing env
        });
    }

    /** @test */
    public function it_includes_exception_details_in_embed(): void
    {
        Http::fake([
            'discord.com/*' => Http::response(['id' => '123'], 200)
        ]);

        $service = new DiscordAlertService();
        $exception = new Exception('Custom error message');

        $service->sendJobFailureAlert(
            jobClass: 'App\Jobs\CustomJob',
            exception: $exception,
            attempts: 5
        );

        Http::assertSent(function ($request) use ($exception) {
            $embed = $request['embeds'][0];

            // Check title
            if ($embed['title'] !== 'Job Failed: CustomJob') {
                return false;
            }

            // Check for exception type field
            $hasExceptionType = collect($embed['fields'])->contains(function ($field) {
                return $field['name'] === 'Exception Type' &&
                       str_contains($field['value'], 'Exception');
            });

            // Check for location field
            $hasLocation = collect($embed['fields'])->contains(function ($field) {
                return $field['name'] === 'Location' &&
                       str_contains($field['value'], '.php');
            });

            // Check for error message
            $hasErrorMessage = collect($embed['fields'])->contains(function ($field) {
                return $field['name'] === 'Error' &&
                       str_contains($field['value'], 'Custom error message');
            });

            // Check for attempts
            $hasAttempts = collect($embed['fields'])->contains(function ($field) {
                return $field['name'] === 'Attempts' &&
                       $field['value'] === '5';
            });

            return $hasExceptionType && $hasLocation && $hasErrorMessage && $hasAttempts;
        });
    }

    /** @test */
    public function it_includes_job_payload_when_enabled(): void
    {
        Http::fake([
            'discord.com/*' => Http::response(['id' => '123'], 200)
        ]);

        $service = new DiscordAlertService(includePayload: true);
        $exception = new Exception('Test');
        $jobData = [
            'properties' => [
                'user_id' => 123,
                'email' => 'test@example.com'
            ]
        ];

        $service->sendJobFailureAlert(
            jobClass: 'App\Jobs\TestJob',
            exception: $exception,
            jobData: $jobData
        );

        Http::assertSent(function ($request) {
            $embed = $request['embeds'][0];

            return collect($embed['fields'])->contains(function ($field) {
                return $field['name'] === '📊 Job Data' &&
                       str_contains($field['value'], 'user_id') &&
                       str_contains($field['value'], '123');
            });
        });
    }

    /** @test */
    public function it_includes_stack_trace_when_enabled(): void
    {
        config(['discord-alerts.include_stack_trace' => true]);

        Http::fake([
            'discord.com/*' => Http::response(['id' => '123'], 200)
        ]);

        $service = new DiscordAlertService();
        $exception = new Exception('Test');

        $service->sendJobFailureAlert(
            jobClass: 'App\Jobs\TestJob',
            exception: $exception
        );

        Http::assertSent(function ($request) {
            $embed = $request['embeds'][0];

            return collect($embed['fields'])->contains(function ($field) {
                return $field['name'] === '🔍 Stack Trace';
            });
        });
    }

    /** @test */
    public function it_retries_failed_webhook_requests(): void
    {
        Http::fake([
            'discord.com/*' => Http::sequence()
                ->push('', 500)  // First attempt fails
                ->push(['id' => '123'], 200)  // Retry succeeds
        ]);

        $service = new DiscordAlertService();
        $exception = new Exception('Test');

        $service->sendJobFailureAlert(
            jobClass: 'App\Jobs\TestJob',
            exception: $exception
        );

        // Should have made 2 requests (1 initial + 1 retry)
        Http::assertSentCount(2);
    }

    /** @test */
    public function it_handles_webhook_errors_gracefully(): void
    {
        Http::fake([
            'discord.com/*' => Http::response('', 500)
        ]);

        $service = new DiscordAlertService();
        $exception = new Exception('Test');

        // Should not throw exception
        $service->sendJobFailureAlert(
            jobClass: 'App\Jobs\TestJob',
            exception: $exception
        );

        // Should log warning about non-200 status
        $this->assertTrue(true); // Test passes if no exception is thrown
    }

    /** @test */
    public function it_truncates_long_text_safely(): void
    {
        Http::fake([
            'discord.com/*' => Http::response(['id' => '123'], 200)
        ]);

        $service = new DiscordAlertService();
        $longMessage = str_repeat('A', 500);
        $exception = new Exception($longMessage);

        $service->sendJobFailureAlert(
            jobClass: 'App\Jobs\TestJob',
            exception: $exception
        );

        Http::assertSent(function ($request) {
            $embed = $request['embeds'][0];
            $errorField = collect($embed['fields'])->firstWhere('name', '❌ Error');

            // Message should be truncated to 300 chars + '...'
            return strlen($errorField['value']) < 350;
        });
    }

    /** @test */
    public function it_includes_application_footer(): void
    {
        Http::fake([
            'discord.com/*' => Http::response(['id' => '123'], 200)
        ]);

        $service = new DiscordAlertService();
        $exception = new Exception('Test');

        $service->sendJobFailureAlert(
            jobClass: 'App\Jobs\TestJob',
            exception: $exception
        );

        Http::assertSent(function ($request) {
            return $request['embeds'][0]['footer']['text'] === 'Test Application';
        });
    }
}
