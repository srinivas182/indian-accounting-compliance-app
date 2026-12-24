<?php

declare(strict_types=1);

return [

    // Off during the MCS trial: nobody is ever stopped. Switch it on when plans are sold.
    'enforced' => env('PLANS_ENFORCED', false),

    'trial_days' => (int) env('PLAN_TRIAL_DAYS', 30),

    // After the last paid day everything still works for this long.
    'grace_days' => 14,

    // GST on our own price, in hundredths of a percent
    'gst' => 1800,

    // Where a company asks for a plan or for help
    'support_email' => env('SUPPORT_EMAIL'),

    'razorpay' => [
        'key' => env('RAZORPAY_KEY'),
        'secret' => env('RAZORPAY_SECRET'),
        'webhook_secret' => env('RAZORPAY_WEBHOOK_SECRET'),
    ],

    // Our own team, by mobile number or email, with commas between. Only the server can change this.
    'hq' => array_values(array_filter(array_map(trim(...), explode(',', (string) env('HQ_PEOPLE'))))),

];
