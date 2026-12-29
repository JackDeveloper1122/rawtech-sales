<?php

return [

    // Claude API for reading chats and writing the playbook.
    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY'),
        'notes_model' => env('ANTHROPIC_NOTES_MODEL', 'claude-haiku-5-5'),
        'playbook_model' => env('ANTHROPIC_PLAYBOOK_MODEL', 'claude-sonnet-5-5'),
        'chat_model' => env('ANTHROPIC_CHAT_MODEL', 'claude-haiku-5-5'),        // everyday replies
        'smart_model' => env('ANTHROPIC_SMART_MODEL', 'claude-sonnet-5-5'),     // pricing, objections, closing
    ],

    // Free key for testing the live agent before launch. Free-tier data may be used by Google: test chats only.
    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
        'chat_model' => env('GEMINI_CHAT_MODEL', 'gemini-flash-lite-latest'),
        'smart_model' => env('GEMINI_SMART_MODEL', 'gemini-flash-lite-latest'),
    ],

    // Live sales agent. provider: auto (Claude if its key is set, else Gemini), anthropic, gemini, off.
    'ai' => [
        'provider' => env('AI_PROVIDER', 'auto'),
        'monthly_budget_usd' => (float) env('AI_MONTHLY_BUDGET', 45),
        // US dollars per million tokens: [input, cached input, output]
        'prices' => [
            'claude-haiku-5-5' => [0.10, 0.01, 0.50],
            'claude-sonnet-5-5' => [2.00, 0.10, 10.00],
            'gemini' => [0.75, 0.075, 3.75],
        ],
    ],


    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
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

    // Chat leads go to the CRM (digital-payutility.com). Empty turns it off.
    'crm' => [
        'url' => env('CRM_LEAD_URL', 'https://digital-payutility.com/api/chat-lead'),
    ],

];
