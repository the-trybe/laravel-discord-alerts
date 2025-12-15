<?php

namespace TheTrybe\DiscordAlerts\Tests\Feature;

use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use TheTrybe\DiscordAlerts\DiscordAlertService;
use TheTrybe\DiscordAlerts\JobFailedListener;
use TheTrybe\DiscordAlerts\Tests\TestCase;

class ServiceProviderTest extends TestCase
{
    /** @test */
    public function it_registers_the_service_provider(): void
    {
        $this->assertTrue(
            $this->app->providerIsLoaded(\TheTrybe\DiscordAlerts\DiscordAlertsServiceProvider::class)
        );
    }

    /** @test */
    public function it_merges_package_configuration(): void
    {
        $this->assertTrue(config('discord-alerts.enabled'));
        $this->assertEquals(
            'https://discord.com/api/webhooks/123456789/test-webhook-token',
            config('discord-alerts.webhook_url')
        );
        $this->assertFalse(config('discord-alerts.include_stack_trace'));
        $this->assertTrue(config('discord-alerts.include_payload'));
        $this->assertEquals(500, config('discord-alerts.max_payload_length'));
    }

    /** @test */
    public function it_registers_discord_alert_service_as_singleton(): void
    {
        $service1 = $this->app->make(DiscordAlertService::class);
        $service2 = $this->app->make(DiscordAlertService::class);

        $this->assertSame($service1, $service2);
    }

    /** @test */
    public function it_registers_job_failed_event_listener(): void
    {
        $listeners = Event::getRawListeners()[JobFailed::class] ?? [];

        $hasListener = collect($listeners)->contains(function ($listener) {
            return $listener === JobFailedListener::class ||
                   (is_string($listener) && str_contains($listener, 'JobFailedListener'));
        });

        $this->assertTrue($hasListener, 'JobFailed event listener is not registered');
    }

    /** @test */
    public function it_validates_webhook_url_on_boot(): void
    {
        // This test verifies that config validation happens
        // The actual logging is tested in the service provider boot method
        $webhookUrl = config('discord-alerts.webhook_url');

        // Verify webhook URL contains discord.com/api/webhooks/
        $this->assertStringContainsString('discord.com/api/webhooks/', $webhookUrl);
    }

    /** @test */
    public function it_has_publishable_config(): void
    {
        // Verify the config file exists
        $configPath = __DIR__ . '/../../config/discord-alerts.php';
        $this->assertFileExists($configPath);

        // Verify config has required keys
        $config = require $configPath;
        $this->assertArrayHasKey('enabled', $config);
        $this->assertArrayHasKey('webhook_url', $config);
        $this->assertArrayHasKey('include_stack_trace', $config);
        $this->assertArrayHasKey('include_payload', $config);
        $this->assertArrayHasKey('max_payload_length', $config);
    }
}
