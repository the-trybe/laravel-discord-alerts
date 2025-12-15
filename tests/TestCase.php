<?php

namespace TheTrybe\DiscordAlerts\Tests;

use Orchestra\Testbench\TestCase as Orchestra;
use TheTrybe\DiscordAlerts\DiscordAlertsServiceProvider;

abstract class TestCase extends Orchestra
{
    protected function setUp(): void
    {
        parent::setUp();
    }

    protected function getPackageProviders($app): array
    {
        return [
            DiscordAlertsServiceProvider::class,
        ];
    }

    protected function getEnvironmentSetUp($app): void
    {
        // Setup default configuration
        $app['config']->set('discord-alerts.enabled', true);
        $app['config']->set('discord-alerts.webhook_url', 'https://discord.com/api/webhooks/123456789/test-webhook-token');
        $app['config']->set('discord-alerts.include_stack_trace', false);
        $app['config']->set('discord-alerts.include_payload', true);
        $app['config']->set('discord-alerts.max_payload_length', 500);

        // Set app name for footer
        $app['config']->set('app.name', 'Test Application');
        $app['config']->set('app.url', 'https://test.example.com');
        $app['config']->set('app.env', 'testing');
    }
}
