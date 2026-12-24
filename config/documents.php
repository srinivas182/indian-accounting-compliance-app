<?php

declare(strict_types=1);

return [

    // "rules" reads bills on our own server. "ai" also asks the provider below when the rules miss something.
    'reader' => env('BILL_READER', 'rules'),

    'ai_provider' => env('AI_PROVIDER', 'anthropic'),

    'max_kilobytes' => 15 * 1024,

];
