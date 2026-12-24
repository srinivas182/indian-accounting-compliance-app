<?php

declare(strict_types=1);

namespace App\Support\India;

use Locale;

/** Country names for customers abroad. Names come from the server's own language data. */
final class Countries
{
    private const CODES = 'AE AF AL AM AR AT AU AZ BD BE BG BH BN BO BR BW BY CA CH CL CN CO CR CY CZ DE DK DO EC EE EG ES ET FI FR GB GE GH GR GT HK HR HU ID IE IL IN IS IT JM JO JP KE KH KR KW KZ LA LB LK LT LU LV MA MD MM MN MO MT MU MV MX MY MZ NA NG NL NO NP NZ OM PA PE PH PK PL PT PY QA RO RS RU RW SA SC SE SG SI SK SN TH TN TR TW TZ UA UG US UY UZ VN ZA ZM ZW';

    /** @return list<string> */
    public static function codes(): array
    {
        return explode(' ', self::CODES);
    }

    public static function name(string $code): string
    {
        return (string) Locale::getDisplayRegion('-'.$code, 'en');
    }

    /** @return list<array{value: string, label: string}> India first, then by name */
    public static function options(): array
    {
        $list = array_map(fn (string $code): array => ['value' => $code, 'label' => self::name($code)], self::codes());
        usort($list, fn (array $a, array $b): int => [$a['value'] !== 'IN', $a['label']] <=> [$b['value'] !== 'IN', $b['label']]);

        return $list;
    }
}
