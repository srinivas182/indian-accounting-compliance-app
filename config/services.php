<?php

declare(strict_types=1);

return [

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

    // Without a token, WhatsApp messages are not sent. See README.
    'whatsapp' => [
        'token' => env('WHATSAPP_TOKEN'),
        'phone_id' => env('WHATSAPP_PHONE_ID'),
        // From the Meta app page: proves that a message really comes from Meta.
        'app_secret' => env('WHATSAPP_APP_SECRET'),
        // Any long random word. Typed once on the Meta page when the webhook is added.
        'verify_token' => env('WHATSAPP_VERIFY_TOKEN'),
        // Shown to people, such as +91 98765 43210
        'number' => env('WHATSAPP_NUMBER'),
        'version' => env('WHATSAPP_VERSION', 'v24.0'),
        'code_template' => env('WHATSAPP_CODE_TEMPLATE', 'sign_in_code'),
    ],

    // Lets an AI service find the subject of a question that our rules do not know. It gets only the question.
    'bot' => ['ai' => env('BOT_AI', false)],

    'brevo' => [
        'key' => env('BREVO_API_KEY'),
        // Bills by email: the address part after @, and a long random word in the webhook address.
        'bills_domain' => env('BILLS_DOMAIN'),
        'inbound_secret' => env('BREVO_INBOUND_SECRET'),
    ],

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

];
