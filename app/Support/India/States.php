<?php

declare(strict_types=1);

namespace App\Support\India;

/** GST state codes. The first two digits of every GST number. */
final class States
{
    public const NAMES = [
        '01' => 'Jammu and Kashmir', '02' => 'Himachal Pradesh', '03' => 'Punjab', '04' => 'Chandigarh', '05' => 'Uttarakhand',
        '06' => 'Haryana', '07' => 'Delhi', '08' => 'Rajasthan', '09' => 'Uttar Pradesh', '10' => 'Bihar', '11' => 'Sikkim',
        '12' => 'Arunachal Pradesh', '13' => 'Nagaland', '14' => 'Manipur', '15' => 'Mizoram', '16' => 'Tripura', '17' => 'Meghalaya',
        '18' => 'Assam', '19' => 'West Bengal', '20' => 'Jharkhand', '21' => 'Odisha', '22' => 'Chhattisgarh', '23' => 'Madhya Pradesh',
        '24' => 'Gujarat', '26' => 'Dadra and Nagar Haveli and Daman and Diu', '27' => 'Maharashtra', '29' => 'Karnataka', '30' => 'Goa',
        '31' => 'Lakshadweep', '32' => 'Kerala', '33' => 'Tamil Nadu', '34' => 'Puducherry', '35' => 'Andaman and Nicobar Islands',
        '36' => 'Telangana', '37' => 'Andhra Pradesh', '38' => 'Ladakh', '97' => 'Other territory',
    ];

    public static function name(?string $code): ?string
    {
        return $code === null ? null : (self::NAMES[$code] ?? null);
    }

    /** @return list<array{value: string, label: string}> in alphabetical order, for a list on screen */
    public static function options(): array
    {
        $names = self::NAMES;
        asort($names);

        return array_map(fn (string|int $code, string $name): array => ['value' => str_pad((string) $code, 2, '0', STR_PAD_LEFT), 'label' => $name], array_keys($names), $names);
    }
}
