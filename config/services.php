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

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | External Media Proxy (Cloudflare Worker)
    |--------------------------------------------------------------------------
    |
    | When configured, bandwidth-heavy media (HLS playlists/segments, MP4 range
    | streams, subtitles, and fallback manga images) are signed with MEDIA_PROXY_SECRET
    | and routed directly through the Cloudflare Worker instead of Vercel's
    | Serverless Functions (avoiding the 10 GB/mo Fast Origin Transfer cap).
    |
    */
    'media_proxy' => [
        'url' => rtrim((string) env('MEDIA_PROXY_URL', ''), '/'),
        'secret' => (string) env('MEDIA_PROXY_SECRET', ''),
    ],

    'discord' => [
        'comments_webhook' => trim((string) env('DISCORD_COMMENTS_WEBHOOK_URL', '')),
    ],

];
