<?php

declare(strict_types=1);

namespace App\Modules\Bank\Matching;

use Illuminate\Support\Str;

/** Reads the bank's words, such as "UPI-RAJU AUTO-rajuauto@okaxis-HDFC0000001-634512345678-AUTO". */
final class BankWords
{
    /** Not a name, whatever the bank. */
    private const NOISE = '/^(upi|neft|imps|rtgs|ach|nach|ecs|pos|atm|atw|nwd|eaw|dr|cr|d|c|p2m|p2a|p2p|bil|mmt|inb|ib|mob|mb|netbank|mum|payment|paymen|payme|pay|paid|transfer|trf|tfr|to|by|from|for|via|ref|no|of|and|the|bill|inft|inf|onl|online|cms|chq|cheque|clg|clearing|int|txn|trans|transaction|debit|credit|card|purchase|ecom|vps|iconn|in|na|nil|null|self|remarks|sent|using|collect|autopay|mandate|fund|funds|bank|ltd|limited|pvt|private|hdfc|icici|sbi|sbin|utib|axis|kotak|kkbk|yesb|yes|idfc|idfb|indusind|indb|pnb|punb|canara|cnrb|bob|barb|union|ubin|iob|ioba|federal|fdrl|rbl|ratn|state|paytm|phonepe|gpay|googlepay|google|ybl|okaxis|okhdfcbank|oksbi|okicici|apl|ibl|axl)$/i';

    /** The name of the other side, in small letters. Null when the bank gives none. */
    public static function party(string $words): ?string
    {
        $parts = preg_split('/[\/\-|:*,;]+/', $words) ?: [];
        $upiName = null;

        foreach ($parts as $part) {
            $part = trim($part);

            // rajuauto@okaxis
            if (preg_match('/([a-z][a-z.]{3,})[\d.]*@/i', $part, $m) === 1) {
                $upiName ??= str_replace('.', ' ', $m[1]);

                continue;
            }

            $letters = array_filter(preg_split('/\s+/', $part) ?: [], fn (string $w): bool => $w !== '' && preg_match('/\d/', $w) !== 1 && preg_match(self::NOISE, trim($w, '.')) !== 1);
            $name = self::plain(implode(' ', $letters));

            if (strlen(str_replace(' ', '', $name)) >= 3) {
                return mb_substr($name, 0, 120);
            }
        }

        return $upiName === null ? null : self::plain($upiName);
    }

    public static function plain(string $words): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($words))));
    }

    /**
     * Is this name in the bank's words? Banks cut long names, so the start is enough.
     * One common word, such as "services", is not.
     */
    public static function hasName(string $words, ?string $name): bool
    {
        $name = self::plain((string) preg_replace('/\b(private|pvt|limited|ltd|llp|inc|m\/s)\b\.?/i', '', (string) $name));
        $text = self::plain($words);

        if (strlen($name) < 3) {
            return false;
        }

        if (str_contains(" {$text} ", " {$name} ") || (strlen($name) >= 5 && str_contains(str_replace(' ', '', $text), str_replace(' ', '', $name)))) {
            return true;
        }

        $party = self::party($words);

        if ($party !== null && strlen($party) >= 5 && (str_starts_with($name, $party) || str_starts_with($party, $name))) {
            return true;
        }

        $common = ['services', 'service', 'solutions', 'india', 'technologies', 'enterprises', 'store', 'stores', 'and', 'the', 'company'];
        $own = array_values(array_filter(explode(' ', $name), fn (string $w): bool => strlen($w) >= 4 && ! in_array($w, $common, true)));

        // Two own words of the name, or its only own word when that is long.
        $hits = count(array_filter($own, fn (string $w): bool => str_contains(" {$text} ", " {$w} ")));

        return $hits >= 2 || ($hits === 1 && count($own) === 1 && strlen($own[0]) >= 6);
    }

    public static function hasReference(string $words, ?string $reference, ?string $bankReference = null): bool
    {
        $wanted = preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $reference));

        return is_string($wanted) && strlen($wanted) >= 6 && preg_match('/\d{4}/', $wanted) === 1
            && str_contains((string) preg_replace('/[^A-Z0-9]/', '', strtoupper($words.' '.$bankReference)), $wanted);
    }
}
