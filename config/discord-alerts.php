<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Discord Alerts Enabled
    |--------------------------------------------------------------------------
    |
    | Enable or disable Discord notifications for failed queue jobs.
    | Set to false to temporarily disable without removing configuration.
    |
    */
    'enabled' => env('DISCORD_ALERTS_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Discord Webhook URL
    |--------------------------------------------------------------------------
    |
    | Your Discord webhook URL. Create one in Discord:
    | Server Settings > Integrations > Webhooks > New Webhook
    |
    | Format: https://discord.com/api/webhooks/{webhook.id}/{webhook.token}
    |
    */
    'webhook_url' => env('DISCORD_WEBHOOK_URL'),

    /*
    |--------------------------------------------------------------------------
    | Include Stack Trace
    |--------------------------------------------------------------------------
    |
    | Include the full exception stack trace in Discord alerts.
    | Useful for debugging but may contain sensitive information.
    | Consider enabling only in non-production environments.
    |
    */
    'include_stack_trace' => env('DISCORD_INCLUDE_STACK_TRACE', false),

    /*
    |--------------------------------------------------------------------------
    | Include Job Payload
    |--------------------------------------------------------------------------
    |
    | Include job data/properties in Discord alerts.
    | Helps understand what data the job was processing when it failed.
    |
    */
    'include_payload' => env('DISCORD_INCLUDE_PAYLOAD', true),

    /*
    |--------------------------------------------------------------------------
    | Maximum Payload Length
    |--------------------------------------------------------------------------
    |
    | Maximum characters to include from job payload.
    | Prevents Discord message size limits from being exceeded.
    | Discord embeds have a 6000 character total limit.
    |
    */
    'max_payload_length' => env('DISCORD_MAX_PAYLOAD_LENGTH', 500),

    /*
    |--------------------------------------------------------------------------
    | Environment-Specific Webhook URLs (Optional)
    |--------------------------------------------------------------------------
    |
    | You can specify different webhook URLs for different environments.
    | This allows routing production alerts to a different channel than
    | staging or local alerts.
    |
    | Uncomment and configure as needed:
    |
    */
    // 'webhooks' => [
    //     'production' => env('DISCORD_WEBHOOK_PRODUCTION'),
    //     'staging' => env('DISCORD_WEBHOOK_STAGING'),
    //     'local' => env('DISCORD_WEBHOOK_LOCAL'),
    // ],
];
