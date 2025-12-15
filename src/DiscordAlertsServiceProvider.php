<?php

namespace TheTrybe\DiscordAlerts;

use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;

/**
 * Service Provider for Discord Alerts Package
 */
class DiscordAlertsServiceProvider extends ServiceProvider
{
    /**
     * Register package services
     */
    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__.'/../config/discord-alerts.php',
            'discord-alerts'
        );

        $this->app->singleton(DiscordAlertService::class, function ($app) {
            return new DiscordAlertService();
        });
    }

    /**
     * Bootstrap package services
     */
    public function boot(): void
    {
        $this->registerEventListeners();
        $this->registerPublishing();
        $this->validateConfiguration();
    }

    /**
     * Register event listeners for queue failures
     */
    protected function registerEventListeners(): void
    {
        if (!config('discord-alerts.enabled', true)) {
            return;
        }

        Event::listen(JobFailed::class, JobFailedListener::class);

        if (config('app.debug')) {
            Log::debug('Discord Alerts: JobFailed listener registered');
        }
    }

    /**
     * Register publishable resources
     */
    protected function registerPublishing(): void
    {
        if (!$this->app->runningInConsole()) {
            return;
        }

        // php artisan vendor:publish --tag=discord-alerts-config
        $this->publishes([
            __DIR__.'/../config/discord-alerts.php' => config_path('discord-alerts.php'),
        ], 'discord-alerts-config');

    }

    /**
     * Validate configuration and warn if misconfigured
     */
    protected function validateConfiguration(): void
    {
        if (!config('discord-alerts.enabled', true)) {
            return;
        }

        $webhookUrl = config('discord-alerts.webhook_url');

        if (empty($webhookUrl)) {
            Log::warning(
                'Discord Alerts is enabled but DISCORD_WEBHOOK_URL is not set. ' .
                'Please set it in your .env file to receive notifications.'
            );
        } elseif (!str_contains($webhookUrl, 'discord.com/api/webhooks/')) {
            Log::warning(
                'Discord webhook URL appears to be invalid. ' .
                'It should be in the format: https://discord.com/api/webhooks/...'
            );
        }
    }
}
