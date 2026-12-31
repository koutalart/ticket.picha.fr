<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'chatwoot' => [
        'base_url' => env('CHATWOOT_BASE_URL'),
        'account_id' => (int) env('CHATWOOT_ACCOUNT_ID', 1),
        'api_token' => env('CHATWOOT_API_TOKEN'),
        'sms_inbox_id' => (int) env('CHATWOOT_SMS_INBOX_ID', 0),
        'live_chat_inbox_id' => (int) env('CHATWOOT_LIVE_CHAT_INBOX_ID', 0),
        'webhook_token' => env('CHATWOOT_WEBHOOK_TOKEN'),
        'gateway_user_id' => (int) env('CHATWOOT_GATEWAY_USER_ID', 0),
        'timeout_seconds' => (int) env('CHATWOOT_TIMEOUT_SECONDS', 10),
    ],
    'feedback' => [
        'event_ids' => env('FEEDBACK_EVENT_IDS', ''),
    ],
    'httpsms' => [
        'base_url' => env('HTTPSMS_BASE_URL', 'https://api.httpsms.com/v1'),
        'timeout_seconds' => (int) env('HTTPSMS_TIMEOUT_SECONDS', 15),
        'reminder_batch_size' => (int) env('HTTPSMS_REMINDER_BATCH_SIZE', 200),
        'reminder_pause_ms' => (int) env('HTTPSMS_REMINDER_PAUSE_MS', 250),
        'shared_line_attribution_days' => (int) env('HTTPSMS_SHARED_LINE_ATTRIBUTION_DAYS', 30),
        'internal_phones' => env('HTTPSMS_INTERNAL_PHONES', ''),
        'internal_organizer_id' => env('HTTPSMS_INTERNAL_ORGANIZER_ID'),
        'detached_line_transition_days' => (int) env('HTTPSMS_DETACHED_LINE_TRANSITION_DAYS', 30),
    ],

    // Shared memory of Anicka (picha-vps /data/anicka/memoire, mounted read-only): clients/<client>/public.md.
    'anicka_memory' => [
        'path' => env('ANICKA_MEMORY_PATH', '/anicka-memoire'),
    ],

    // Central SMS queue (picha-sms-file): urgent SMS are handed over at once, campaigns are paced by the queue.
    'une_anicka' => [
        'enabled' => filter_var(env('UNE_ANICKA_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'url' => env('UNE_ANICKA_URL', env('SMS_FILE_URL', 'http://172.22.0.1:8097')),
        'key' => env('UNE_ANICKA_KEY', env('SMS_FILE_KEY', env('FILE_SMS_KEY'))),
        'timeout_seconds' => (int) env('UNE_ANICKA_TIMEOUT_SECONDS', 4),
    ],

    'moderation' => [
        'enabled' => filter_var(env('MODERATION_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'url' => env('MODERATION_URL', 'http://172.22.0.1:8098'),
        'key' => env('MODERATION_KEY'),
        'timeout_seconds' => (int) env('MODERATION_TIMEOUT_SECONDS', 20),
        'sms_enabled' => filter_var(env('MODERATION_SMS_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'sms_approval_ttl_minutes' => (int) env('MODERATION_SMS_APPROVAL_TTL_MINUTES', 1440),
        'sms_conversation_ttl_minutes' => (int) env('MODERATION_SMS_CONVERSATION_TTL_MINUTES', 15),
        'sms_refusal_ttl_minutes' => (int) env('MODERATION_SMS_REFUSAL_TTL_MINUTES', 10),
        'sms_unavailable_pause_seconds' => (int) env('MODERATION_SMS_UNAVAILABLE_PAUSE_SECONDS', 60),
    ],

    'sms_file' => [
        'enabled' => filter_var(env('SMS_FILE_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'url' => env('SMS_FILE_URL', 'http://172.22.0.1:8097'),
        'key' => env('SMS_FILE_KEY', env('FILE_SMS_KEY')),
        'connect_timeout_seconds' => (int) env('SMS_FILE_CONNECT_TIMEOUT_SECONDS', 2),
        'timeout_seconds' => (int) env('SMS_FILE_TIMEOUT_SECONDS', 10),
        'batch_timeout_seconds' => (int) env('SMS_FILE_BATCH_TIMEOUT_SECONDS', 30),
        'sync_limit' => (int) env('SMS_FILE_SYNC_LIMIT', 100),
        'sync_interval_minutes' => (int) env('SMS_FILE_SYNC_INTERVAL_MINUTES', 5),
        'alert_cooldown_minutes' => (int) env('SMS_FILE_ALERT_COOLDOWN_MINUTES', 60),
    ],

    'platform_supervisor' => [
        // Comma separated E.164 numbers of the platform supervisors. They belong to no organizer team.
        'phones' => env('PLATFORM_SUPERVISOR_PHONES', ''),
    ],

    'sms_watchdog' => [
        'alert_email' => env('SMS_WATCHDOG_ALERT_EMAIL'),
        'alert_phone' => env('SMS_WATCHDOG_ALERT_PHONE'),
        'reply_delay_minutes' => env('SMS_WATCHDOG_REPLY_DELAY_MINUTES', 10),
        'reply_delay_auto_send_minutes' => env('SMS_WATCHDOG_REPLY_DELAY_AUTO_SEND_MINUTES', 5),
        'draft_pending_minutes' => env('SMS_WATCHDOG_DRAFT_PENDING_MINUTES', 10),
        'pending_minutes' => env('SMS_WATCHDOG_PENDING_MINUTES', 15),
        'alert_cooldown_minutes' => env('SMS_WATCHDOG_ALERT_COOLDOWN_MINUTES', 5),
    ],

    'organizer_calendars' => [
        'media_keys' => array_values(array_filter(array_map('trim', explode(',', (string) env('ORGANIZER_CALENDAR_MEDIA_KEYS', 'vignette,media'))))),
    ],

    'meta' => [
        'graph_api_version' => env('META_GRAPH_API_VERSION', 'v24.0'),
        'timeout_seconds' => (int) env('META_CONVERSIONS_API_TIMEOUT', 10),
        'app_id' => env('META_APP_ID'),
        'app_secret' => env('META_APP_SECRET'),
        'login_config_id' => env('META_LOGIN_CONFIG_ID'),
        'webhook_verify_token' => env('META_WEBHOOK_VERIFY_TOKEN'),
        'publishing_timeout_seconds' => (int) env('META_PUBLISHING_TIMEOUT', 60),
        'oauth_scopes' => [
            'pages_show_list',
            'pages_read_engagement',
            'pages_manage_posts',
            'read_insights',
            'business_management',
            'instagram_basic',
            'instagram_content_publish',
            'instagram_manage_insights',
            'instagram_manage_comments',
            'pages_read_user_content',
            'pages_manage_engagement',
            'pages_manage_metadata',
        ],
    ],

    'stripe' => [
        'secret_key' => env('STRIPE_SECRET_KEY'),
        'public_key' => env('STRIPE_PUBLIC_KEY'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),

        // Canadian platform (Optional)
        'ca_secret_key' => env('STRIPE_CA_SECRET_KEY', env('STRIPE_SECRET_KEY')),
        'ca_public_key' => env('STRIPE_CA_PUBLIC_KEY', env('STRIPE_PUBLIC_KEY')),
        'ca_webhook_secret' => env('STRIPE_CA_WEBHOOK_SECRET', env('STRIPE_WEBHOOK_SECRET')),

        // Irish platform (Optional)
        'ie_secret_key' => env('STRIPE_IE_SECRET_KEY', env('STRIPE_SECRET_KEY')),
        'ie_public_key' => env('STRIPE_IE_PUBLIC_KEY', env('STRIPE_PUBLIC_KEY')),
        'ie_webhook_secret' => env('STRIPE_IE_WEBHOOK_SECRET', env('STRIPE_WEBHOOK_SECRET')),

        // Primary platform for new organizers
        'primary_platform' => env('STRIPE_PRIMARY_PLATFORM'),
    ],
    'open_exchange_rates' => [
        'app_id' => env('OPEN_EXCHANGE_RATES_APP_ID'),
    ],
    // Event creation assistant (poster reading, description rewriting). Disabled when the key is empty.
    'anthropic' => [
        'api_key' => env('ANTHROPIC_API_KEY'),
        'model' => env('ANTHROPIC_MODEL', 'claude-opus-5-5'),
        // SMS reply assistant: maximum Claude calls per organizer and per day (0 = no limit).
        'sms_assistant_daily_limit' => (int) env('SMS_ASSISTANT_DAILY_LIMIT', 150),
        'organizer_assistant_model' => env('ORGANIZER_ASSISTANT_MODEL', 'claude-haiku-5-5'),
    ],

    // Live chat on public pages ("Assistance en direct"), answered by the same assistant as the SMS.
    'live_chat' => [
        'model' => env('LIVE_CHAT_MODEL', 'claude-haiku-5-5'),
        // Claude calls per organizer and per day, after which the chat shows the contact form (0 = no limit).
        'daily_limit' => (int) env('LIVE_CHAT_DAILY_LIMIT', 300),
        'max_messages_per_session' => (int) env('LIVE_CHAT_MAX_MESSAGES_PER_SESSION', 20),
        'max_messages_per_ip_per_hour' => (int) env('LIVE_CHAT_MAX_MESSAGES_PER_IP_PER_HOUR', 60),
        'max_sessions_per_ip_per_hour' => (int) env('LIVE_CHAT_MAX_SESSIONS_PER_IP_PER_HOUR', 5),
        'retention_days' => (int) env('LIVE_CHAT_RETENTION_DAYS', 90),
        // Automatic refunds of orders with a cancellation protection product: above these caps the chat hands over to a person.
        'auto_refund_max_amount' => (float) env('LIVE_CHAT_AUTO_REFUND_MAX_AMOUNT', 300),
        'auto_refund_max_per_organizer_per_day' => (int) env('LIVE_CHAT_AUTO_REFUND_MAX_PER_DAY', 10),
        'refund_max_requests_per_ip_per_hour' => (int) env('LIVE_CHAT_REFUND_MAX_REQUESTS_PER_IP_PER_HOUR', 10),
        'refund_max_code_checks_per_ip_per_hour' => (int) env('LIVE_CHAT_REFUND_MAX_CODE_CHECKS_PER_IP_PER_HOUR', 20),
    ],
];
