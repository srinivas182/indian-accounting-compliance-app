<?php

declare(strict_types=1);

namespace App\Modules\Documents\Reading;

use App\Support\India\Gstin;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Reads a bill with fixed rules: no outside service, no cost, and the same answer every time.
 * It would rather leave a value empty than guess it.
 */
final readonly class RuleBillReader implements BillReader
{
    /** The strongest words first. */
    private const TOTALS = [
        '/\b(grand\s*total|total\s*payable|net\s*payable|amount\s*payable|total\s*amount\s*(?:payable|due)|invoice\s*total|bill\s*total|total\s*due|balance\s*due|amount\s*due)\b/i',
        '/\b(net\s*amount|total\s*amount|amount\s*paid|total\s*\(?(?:inr|rs\.?|₹)\)?|total\s*incl)/i',
        '/^\W*total\b/i',
    ];

    private const NOT_TOTALS = '/\b(sub\s*-?\s*total|total\s*(tax|gst|qty|quantity|items|discount|savings|taxable)|taxable)\b/i';

    private const MONEY = '/(?<![\d.\/-])(?:₹|rs\.?|inr|\$|usd)?\s*(\d{1,3}(?:,\d{2,3})+(?:\.\d{1,2})?|\d+\.\d{2}|\d{1,8})(?![\d\/%-])/i';

    public function __construct(private FileText $text) {}

    public function read(string $file, string $mime, ?string $ourGstin): BillFacts
    {
        return $this->parse($this->text->from($file, $mime), $ourGstin);
    }

    public function parse(string $text, ?string $ourGstin = null): BillFacts
    {
        $lines = array_values(array_filter(array_map(fn (string $line): string => trim((string) preg_replace('/[ \t]{2,}/', '  ', $line)), explode("\n", str_replace("\r", '', $text))), fn (string $l): bool => $l !== ''));
        $gstins = $this->gstins($text);
        $sellers = array_values(array_diff($gstins, array_filter([$ourGstin])));

        [$payTo, $last4] = $this->payTo($text);

        return new BillFacts(
            seller: $this->seller($lines),
            sellerGstin: $sellers[0] ?? null,
            buyerGstin: $ourGstin !== null && in_array($ourGstin, $gstins, true) ? $ourGstin : ($sellers[1] ?? null),
            number: $this->number($lines),
            date: $this->date($lines),
            totalPaise: $this->total($lines),
            gstPaise: $this->gst($lines),
            currency: $this->currency($text),
            dueOn: $this->due($lines),
            payToHash: $payTo,
            payToLast4: $last4,
        );
    }

    /** @return list<string> every GST number whose check character is right */
    private function gstins(string $text): array
    {
        preg_match_all('/\b\d{2}[A-Z]{5}\d{4}[A-Z][1-9A-Z][A-Z][0-9A-Z]\b/', strtoupper($text), $found);

        return array_values(array_unique(array_filter($found[0], Gstin::isValid(...))));
    }

    /** @param list<string> $lines */
    private function total(array $lines): ?int
    {
        foreach (self::TOTALS as $words) {
            $found = [];

            foreach ($lines as $place => $line) {
                if (preg_match($words, $line, $m, PREG_OFFSET_CAPTURE) !== 1 || preg_match(self::NOT_TOTALS, $line) === 1) {
                    continue;
                }

                $amounts = $this->amounts(substr($line, $m[0][1]));

                // Some bills print the amount on the next line.
                if ($amounts === [] && isset($lines[$place + 1]) && preg_match('/^[^a-z]*$/i', (string) preg_replace('/\b(rs|inr|usd)\b/i', '', $lines[$place + 1])) === 1) {
                    $amounts = $this->amounts($lines[$place + 1]);
                }

                if ($amounts !== []) {
                    $found[] = end($amounts);
                }
            }

            if ($found !== []) {
                return max($found);
            }
        }

        return null;
    }

    /** @param list<string> $lines */
    private function gst(array $lines): ?int
    {
        $parts = ['cgst' => null, 'sgst' => null, 'igst' => null];

        foreach ($lines as $line) {
            foreach (array_keys($parts) as $kind) {
                // One tax on the line. A table heading names all of them and has no single amount.
                if (preg_match('/\b'.($kind === 'sgst' ? '(?:sgst|utgst)' : $kind).'\b/i', $line) !== 1 || preg_match_all('/\b(?:cgst|sgst|utgst|igst)\b/i', $line) > 1) {
                    continue;
                }

                $amounts = $this->amounts((string) preg_replace('/\d+(?:\.\d+)?\s*%/', ' ', $line));

                if ($amounts !== []) {
                    $parts[$kind] = max($parts[$kind] ?? 0, end($amounts));
                }
            }
        }

        $sum = array_sum(array_filter($parts, is_int(...)));

        return $sum > 0 ? $sum : null;
    }

    /** @return list<int> amounts in paise, in the order they stand */
    private function amounts(string $words): array
    {
        preg_match_all(self::MONEY, $words, $found);

        return array_values(array_filter(array_map(fn (string $n): int => (int) round((float) str_replace(',', '', $n) * 100), $found[1])));
    }

    /** @param list<string> $lines */
    private function number(array $lines): ?string
    {
        foreach ($lines as $line) {
            if (preg_match('/\b(?:invoice|bill|receipt|order|inv|voucher)\s*(?:no|number|num|id|#)\b\.?\s*[:#.\-]*\s*([A-Z0-9][A-Z0-9\/\-_]{0,29})/i', $line, $m) === 1 && preg_match('/\d/', $m[1]) === 1) {
                return $m[1];
            }

            if (preg_match('/\b(?:invoice|bill|receipt)\s*#\s*([A-Z0-9][A-Z0-9\/\-_]{0,29})/i', $line, $m) === 1) {
                return $m[1];
            }
        }

        return null;
    }

    /** @param list<string> $lines */
    private function date(array $lines): ?string
    {
        $with = array_filter($lines, fn (string $l): bool => preg_match('/\bdate|dated\b/i', $l) === 1 && preg_match('/\b(due|expiry|valid)\b/i', $l) !== 1);

        foreach ([...$with, ...$lines] as $line) {
            foreach ($this->dates($line) as $date) {
                if ($date->betweenIncluded(now()->subYears(3), now()->addDay())) {
                    return $date->toDateString();
                }
            }
        }

        return null;
    }

    /** @param list<string> $lines */
    private function due(array $lines): ?string
    {
        foreach ($lines as $line) {
            if (preg_match('/\b(due\s*(?:date|on|by)|pay\s*by|payment\s*due|payable\s*by)\b(.*)$/i', $line, $m) === 1) {
                foreach ($this->dates($m[2]) as $date) {
                    if ($date->betweenIncluded(now()->subYear(), now()->addYear())) {
                        return $date->toDateString();
                    }
                }
            }
        }

        return null;
    }

    /**
     * The bank account on the bill. Kept as a hash, so the number itself is not stored a second time.
     *
     * @return array{0: string|null, 1: string|null}
     */
    private function payTo(string $text): array
    {
        if (preg_match('/\b(?:a\/?c|account)\s*(?:no|number|num|#)?\s*\.?\s*[:\-]?\s*(\d[\d ]{7,20}\d)/i', $text, $m) !== 1) {
            return [null, null];
        }

        $number = str_replace(' ', '', $m[1]);

        return [hash_hmac('sha256', $number, (string) config('app.key')), substr($number, -4)];
    }

    /** @return list<CarbonImmutable> Indian order: day, month, year */
    private function dates(string $line): array
    {
        $dates = [];
        $try = function (string $words, string $format) use (&$dates): void {
            try {
                $date = CarbonImmutable::createFromFormat($format, $words);

                // "31 February" would silently become March.
                if ($date !== null && $date->format(ltrim($format, '!')) === $words) {
                    $dates[] = $date;
                }
            } catch (Throwable) {
                // Not a date after all.
            }
        };

        preg_match_all('/\b(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{4}|\d{2})\b/', $line, $m, PREG_SET_ORDER);
        foreach ($m as $d) {
            $try(sprintf('%02d-%02d-%s', $d[1], $d[2], strlen($d[3]) === 2 ? '20'.$d[3] : $d[3]), '!d-m-Y');
        }

        preg_match_all('/\b(20\d{2})-(\d{2})-(\d{2})\b/', $line, $m, PREG_SET_ORDER);
        foreach ($m as $d) {
            $try($d[0], '!Y-m-d');
        }

        preg_match_all('/\b(\d{1,2})(?:st|nd|rd|th)?[\s\-]*(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*[\s,\-]*(20\d{2}|\d{2})\b/i', $line, $m, PREG_SET_ORDER);
        foreach ($m as $d) {
            $try(sprintf('%02d-%s-%s', $d[1], ucfirst(strtolower($d[2])), strlen($d[3]) === 2 ? '20'.$d[3] : $d[3]), '!d-M-Y');
        }

        preg_match_all('/\b(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*\.?\s+(\d{1,2})(?:st|nd|rd|th)?,?\s+(20\d{2})\b/i', $line, $m, PREG_SET_ORDER);
        foreach ($m as $d) {
            $try(sprintf('%02d-%s-%s', $d[2], ucfirst(strtolower($d[1])), $d[3]), '!d-M-Y');
        }

        return $dates;
    }

    /**
     * The first line that looks like a name.
     *
     * @param  list<string>  $lines
     */
    private function seller(array $lines): ?string
    {
        foreach ($lines as $line) {
            if (preg_match('/^(?:sold\s*by|seller|from|billed\s*by)\s*[:\-]\s*(.{3,})$/i', $line, $m) === 1) {
                return mb_substr(trim(explode('  ', $m[1])[0]), 0, 160);
            }
        }

        foreach (array_slice($lines, 0, 8) as $line) {
            $line = trim(explode('  ', $line)[0], " \t*-=_|:.");

            if (mb_strlen($line) >= 3 && preg_match('/[a-z]{3}/i', $line) === 1
                && preg_match('/\b(tax\s*invoice|invoice|bill\s*of|cash\s*memo|receipt|original|duplicate|gstin|date|phone|mob|tel|email|www|page|bill\s*to|ship\s*to|estimate)\b/i', $line) !== 1
                && preg_match('/\d{5,}/', $line) !== 1) {
                return mb_substr($line, 0, 160);
            }
        }

        return null;
    }

    private function currency(string $text): ?string
    {
        if (preg_match('/₹|\brs\.?\s*\d|\binr\b|\brupees?\b|\b[cs]gst\b|\bigst\b/i', $text) === 1) {
            return 'INR';
        }

        return match (true) {
            preg_match('/\$\s*\d|\busd\b/i', $text) === 1 => 'USD',
            preg_match('/€|\beur\b/i', $text) === 1 => 'EUR',
            preg_match('/£|\bgbp\b/i', $text) === 1 => 'GBP',
            default => null,
        };
    }
}
