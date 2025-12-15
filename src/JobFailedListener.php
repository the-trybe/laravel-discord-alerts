<?php

namespace TheTrybe\DiscordAlerts;

use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Log;
use ReflectionClass;
use ReflectionProperty;
use Throwable;

/**
 * Listener for JobFailed events to send Discord alerts
 */
class JobFailedListener
{
    /**
     * Handle the JobFailed event
     */
    public function handle(JobFailed $event): void
    {
        try {
            $service = new DiscordAlertService();
            $jobData = $this->extractJobData($event);

            $service->sendJobFailureAlert(
                jobClass: $event->job->resolveName(),
                exception: $event->exception,
                jobData: $jobData,
                attempts: $event->job->attempts()
            );
        } catch (Throwable $e) {
            // Don't let listener failures break the queue
            Log::error('Failed to handle JobFailed event for Discord alerts', [
                'error' => $e->getMessage(),
                'exception' => get_class($e),
                'job' => $event->job->resolveName() ?? 'unknown'
            ]);
        }
    }

    /**
     * Extract job data from the event
     */
    protected function extractJobData(JobFailed $event): array
    {
        $data = [
            'job_name' => $event->job->resolveName(),
            'queue' => $event->job->getQueue() ?? 'default',
            'connection' => $event->connectionName ?? 'unknown',
        ];

        try {
            $payload = json_decode($event->job->getRawBody(), true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                Log::debug('Failed to decode job payload', [
                    'error' => json_last_error_msg()
                ]);
                return $data;
            }

            $data['command'] = $payload['displayName'] ?? $payload['job'] ?? 'Unknown';

            // Extract job properties if available
            if (isset($payload['data']['command'])) {
                $command = $this->unserializeCommand($payload['data']['command']);

                if ($command) {
                    $data['properties'] = $this->extractProperties($command);
                }
            }
        } catch (Throwable $e) {
            Log::debug('Failed to extract job data', [
                'error' => $e->getMessage(),
                'job' => $data['job_name'] ?? 'unknown'
            ]);
        }

        return $data;
    }

    /**
     * Safely unserialize the job command
     */
    protected function unserializeCommand(string $serialized): ?object
    {
        try {
            $command = unserialize($serialized);

            return is_object($command) ? $command : null;
        } catch (Throwable $e) {
            Log::debug('Failed to unserialize command', [
                'error' => $e->getMessage()
            ]);

            return null;
        }
    }

    /**
     * Extract public properties from the job command
     */
    protected function extractProperties(object $command): array
    {
        try {
            $reflection = new ReflectionClass($command);
            $properties = [];

            foreach ($reflection->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
                $name = $property->getName();

                // Skip if property is not initialized
                if (!$property->isInitialized($command)) {
                    continue;
                }

                $value = $property->getValue($command);

                // Include scalar values, arrays, and model IDs
                if ($this->isIncludableValue($value)) {
                    $properties[$name] = $this->normalizeValue($value);
                }
            }

            return $properties;
        } catch (Throwable $e) {
            Log::debug('Failed to extract properties', [
                'error' => $e->getMessage(),
                'command' => get_class($command)
            ]);

            return [];
        }
    }

    /**
     * Check if value should be included in properties
     */
    protected function isIncludableValue(mixed $value): bool
    {
        // Include scalar values
        if (is_scalar($value) || is_null($value)) {
            return true;
        }

        // Include objects with getKey method (Eloquent models)
        if (is_object($value) && method_exists($value, 'getKey')) {
            return true;
        }

        // Include simple arrays
        if (is_array($value) && count($value) <= 10) {
            return true;
        }

        return false;
    }

    /**
     * Normalize value for JSON encoding
     */
    protected function normalizeValue(mixed $value): mixed
    {
        // Convert Eloquent models to ID
        if (is_object($value) && method_exists($value, 'getKey')) {
            return [
                'id' => $value->getKey(),
                'class' => get_class($value)
            ];
        }

        // Ensure arrays are JSON-safe
        if (is_array($value)) {
            return array_map(fn($item) => $this->normalizeValue($item), $value);
        }

        return $value;
    }
}
