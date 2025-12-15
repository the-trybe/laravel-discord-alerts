<?php

namespace TheTrybe\DiscordAlerts;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Service for sending Discord webhook notifications for failed Laravel jobs
 */
class DiscordAlertService
{
    public function __construct(
        protected ?string $webhookUrl = null,
        protected bool $enabled = true,
        protected bool $includeStackTrace = false,
        protected bool $includePayload = true,
        protected int $maxPayloadLength = 500
    ) {
        // Pull from config if not explicitly provided
        $this->webhookUrl = $webhookUrl ?? config('discord-alerts.webhook_url');
        $this->includeStackTrace = config('discord-alerts.include_stack_trace', $includeStackTrace);
        $this->includePayload = config('discord-alerts.include_payload', $includePayload);
        $this->maxPayloadLength = config('discord-alerts.max_payload_length', $maxPayloadLength);
    }

    /**
     * Send a Discord notification for a failed job
     */
    public function sendJobFailureAlert(
        string $jobClass,
        Throwable $exception,
        array $jobData = [],
        int $attempts = 1
    ): void {
        if (!$this->shouldSendAlert()) {
            return;
        }

        try {
            $embed = $this->buildFailureEmbed($jobClass, $exception, $jobData, $attempts);

            $response = Http::timeout(5)
                ->retry(2, 100) // Retry failed requests
                ->post($this->webhookUrl, [
                    'embeds' => [$embed]
                ]);

            if ($response->successful()) {
                Log::info("Discord alert sent for failed job: {$jobClass}");
            } else {
                Log::warning("Discord webhook returned non-200 status", [
                    'status' => $response->status(),
                    'job' => $jobClass
                ]);
            }
        } catch (Throwable $e) {
            Log::error("Failed to send Discord alert", [
                'error' => $e->getMessage(),
                'original_job' => $jobClass,
                'exception_class' => get_class($e)
            ]);
        }
    }

    /**
     * Check if alerts should be sent
     */
    protected function shouldSendAlert(): bool
    {
        if (!$this->enabled) {
            Log::debug('Discord alerts are disabled');
            return false;
        }

        if (empty($this->webhookUrl)) {
            Log::warning('Discord webhook URL is not configured');
            return false;
        }

        if (!$this->isValidWebhookUrl($this->webhookUrl)) {
            Log::error('Invalid Discord webhook URL format');
            return false;
        }

        return true;
    }

    /**
     * Validate webhook URL format
     */
    protected function isValidWebhookUrl(string $url): bool
    {
        return (bool) filter_var($url, FILTER_VALIDATE_URL) &&
                str_contains($url, 'discord.com/api/webhooks/');
    }

    /**
     * Build Discord embed for job failure
     */
    protected function buildFailureEmbed(
        string $jobClass,
        Throwable $exception,
        array $jobData,
        int $attempts
    ): array {
        $shortJobName = class_basename($jobClass);
        $errorMessage = $this->truncateText($exception->getMessage() ?: 'No error message', 300);
        $environment = app()->environment();

        // Color based on environment
        $color = match($environment) {
            'production' => 0xFF0000, // Red
            'staging' => 0xFFA500,    // Orange
            default => 0xFFFF00       // Yellow
        };

        $embed = [
            'title' => "Job Failed: {$shortJobName}",
            'description' => $this->getEnvironmentBadge($environment),
            'color' => $color,
            'timestamp' => now()->toISOString(),
            'fields' => [
                [
                    'name' => 'Job Class',
                    'value' => "`{$jobClass}`",
                    'inline' => false
                ],
                [
                    'name' => 'Error',
                    'value' => "```\n{$errorMessage}\n```",
                    'inline' => false
                ],
                [
                    'name' => 'Attempts',
                    'value' => (string) $attempts,
                    'inline' => true
                ],
                [
                    'name' => 'Environment',
                    'value' => strtoupper($environment),
                    'inline' => true
                ],
                [
                    'name' => 'Time',
                    'value' => now()->format('Y-m-d H:i:s T'),
                    'inline' => true
                ],
                [
                    'name' => 'Queue',
                    'value' => $jobData['queue'] ?? 'default',
                    'inline' => true
                ],
                [
                    'name' => 'Connection',
                    'value' => $jobData['connection'] ?? 'default',
                    'inline' => true
                ],
                [
                    'name' => 'Server',
                    'value' => $this->getServerIdentifier(),
                    'inline' => true
                ]
            ]
        ];

        // Add exception class
        $embed['fields'][] = [
            'name' => 'Exception Type',
            'value' => "`" . get_class($exception) . "`",
            'inline' => false
        ];

        // Add exception file and line
        $embed['fields'][] = [
            'name' => 'Location',
            'value' => "`{$exception->getFile()}:{$exception->getLine()}`",
            'inline' => false
        ];

        if ($this->includePayload && !empty($jobData['properties'])) {
            $payload = json_encode($jobData['properties'], JSON_PRETTY_PRINT);
            $truncatedPayload = $this->truncateText($payload, $this->maxPayloadLength);

            $embed['fields'][] = [
                'name' => 'Job Data',
                'value' => "```json\n{$truncatedPayload}\n```",
                'inline' => false
            ];
        }

        // Add stack trace if enabled
        if ($this->includeStackTrace) {
            $stackTrace = $this->truncateText($exception->getTraceAsString(), 1000);
            $embed['fields'][] = [
                'name' => 'Stack Trace',
                'value' => "```\n{$stackTrace}\n```",
                'inline' => false
            ];
        }

        // Add footer with app name
        $embed['footer'] = [
            'text' => config('app.name', 'Laravel Application')
        ];

        return $embed;
    }

    /**
     * Get environment badge for embed description
     */
    protected function getEnvironmentBadge(string $environment): string
    {
        $emoji = match($environment) {
            'production' => '🔴',
            'staging' => '🟠',
            'local' => '🟡',
            default => '⚪'
        };

        return "{$emoji} **" . strtoupper($environment) . " ENVIRONMENT**";
    }

    /**
     * Get server identifier (hostname or URL)
     */
    protected function getServerIdentifier(): string
    {
        $url = config('app.url');
        $hostname = gethostname();

        if ($url && $url !== 'http://localhost') {
            return parse_url($url, PHP_URL_HOST) ?? $hostname;
        }

        return $hostname;
    }

    /**
     * Truncate text to max length (multibyte-safe)
     */
    protected function truncateText(string $text, int $maxLength): string
    {
        if (mb_strlen($text) <= $maxLength) {
            return $text;
        }

        return mb_substr($text, 0, $maxLength - 3) . '...';
    }
}
