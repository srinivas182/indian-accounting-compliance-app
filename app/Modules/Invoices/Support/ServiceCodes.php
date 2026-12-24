<?php

declare(strict_types=1);

namespace App\Modules\Invoices\Support;

use Illuminate\Support\Str;

/**
 * Common service codes (SAC), checked against the CGST rate notification 11/2017 annexure,
 * with words that suggest them. The person can type any other code.
 */
final class ServiceCodes
{
    public const ALL = [
        '998311' => ['Management consulting', 'management strategy'],
        '998312' => ['Business consulting and public relations', 'business-consulting public-relations pr'],
        '998313' => ['IT consulting and support', 'it-consulting support maintenance amc helpdesk consulting retainer'],
        '998314' => ['IT design and development', 'development software website web app mobile coding programming api integration testing qa web-design app-design'],
        '998315' => ['Hosting and IT infrastructure', 'hosting server cloud backup'],
        '998316' => ['Network and IT infrastructure management', 'network infrastructure devops monitoring administration'],
        '998319' => ['Other IT services', 'data-migration'],
        '998361' => ['Advertising services', 'advertising ads campaign'],
        '998365' => ['Internet advertising space', 'banner-space ad-space'],
        '998371' => ['Market research', 'market-research survey'],
        '998391' => ['Design services', 'logo graphic branding interior design ui ux'],
        '998393' => ['Scientific and technical consulting', 'technical-consulting'],
        '998399' => ['Other professional services', 'professional'],
        '998212' => ['Legal advice', 'legal contract-drafting'],
        '998221' => ['Financial auditing', 'audit'],
        '998222' => ['Accounting and bookkeeping', 'accounting bookkeeping'],
        '998231' => ['Tax consulting', 'tax gst-filing'],
        '998511' => ['Executive search', 'executive-search'],
        '998512' => ['Recruitment', 'recruitment hiring placement'],
        '998513' => ['Contract staffing', 'staffing manpower contract-staff'],
        '998596' => ['Events and exhibitions', 'event exhibition conference'],
        '998599' => ['Other support services', 'back-office data-entry'],
        '998713' => ['Computer repair', 'computer-repair laptop-repair'],
        '997212' => ['Rent of office or shop', 'rent lease'],
        '999293' => ['Training and coaching', 'training workshop course coaching'],
    ];

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (string|int $code, array $c): array => ['value' => (string) $code, 'label' => $c[0]], array_keys(self::ALL), array_values(self::ALL));
    }

    /** The longest word that fits wins. Null when nothing fits. */
    public static function suggest(string $description): ?string
    {
        $text = ' '.preg_replace('/[^a-z0-9]+/', ' ', Str::lower($description)).' ';
        $best = null;
        $length = 0;

        foreach (self::ALL as $code => [, $words]) {
            foreach (explode(' ', $words) as $word) {
                $word = str_replace('-', ' ', $word);

                if (strlen($word) > $length && str_contains($text, " {$word} ")) {
                    [$best, $length] = [(string) $code, strlen($word)];
                }
            }
        }

        return $best;
    }
}
