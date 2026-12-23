<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Expenses\Models\Payee;
use Illuminate\Support\Str;

/**
 * Reads one line such as "5000 paid to Lakshmi Pantry by UPI". Fixed rules, no AI.
 * What is not clear stays empty, and the person is asked.
 */
final readonly class TypedExpense
{
    public function __construct(
        public ?int $amountPaise,
        public ?string $payee,
        public ?string $purpose,
        public ?string $paidHow,
        public ?string $categoryId,
    ) {}

    public static function read(string $line, CategoryGuesser $guesser): self
    {
        $line = trim((string) preg_replace('/\s+/', ' ', $line));
        $amount = null;
        $rest = $line;

        // 5000, 5,000, ₹5000, rs 5000, 5k, 1.5 lakh
        if (preg_match('/(?:₹|\brs\.?|\binr)?\s*(\d[\d,]*(?:\.\d{1,2})?)\s*(k|thousand|lakhs?|l)?\b(?:\/-)?/iu', $line, $m) === 1) {
            $times = match (strtolower($m[2] ?? '')) {
                'k', 'thousand' => 1_000,
                'l', 'lakh', 'lakhs' => 100_000,
                default => 1,
            };
            $amount = (int) round((float) str_replace(',', '', $m[1]) * $times * 100);
            $rest = trim(str_replace($m[0], ' ', $line));
        }

        $how = match (true) {
            preg_match('/\b(upi|gpay|google pay|phonepe|paytm)\b/i', $rest) === 1 => 'upi',
            preg_match('/\b(cash)\b/i', $rest) === 1 => 'cash',
            preg_match('/\b(card)\b/i', $rest) === 1 => 'card',
            preg_match('/\b(neft|imps|rtgs|bank transfer|netbanking)\b/i', $rest) === 1 => 'bank',
            default => null,
        };
        $rest = (string) preg_replace('/\b(?:by|via|through|using|in|on)?\s*\b(upi|gpay|google pay|phonepe|paytm|cash|card|neft|imps|rtgs|bank transfer|netbanking)\b/i', '', $rest);

        $payee = null;
        $purpose = null;

        if (preg_match('/\b(?:to|at)\s+(.+?)(?:\s+for\s+(.+))?$/i', $rest, $m) === 1) {
            [$payee, $purpose] = [$m[1], $m[2] ?? null];
        } elseif (preg_match('/\bfor\s+(.+)$/i', $rest, $m) === 1) {
            $purpose = $m[1];
        } else {
            $purpose = (string) preg_replace('/^(?:i\s+)?(?:paid|spent|gave|bought)\b\s*/i', '', trim($rest));
        }

        $clean = fn (?string $words): ?string => ($words = trim((string) $words, ' .,-')) === '' ? null : Str::limit($words, 160, '');
        $payee = $clean($payee);
        $known = $payee === null ? null : Payee::query()->where('match_name', Payee::matchName($payee))->first();

        return new self($amount, $known->name ?? $payee, $clean($purpose), $how, $guesser->guess($line, $known)?->id);
    }
}
