<?php

declare(strict_types=1);

namespace App\Modules\Documents\Reading;

use Carbon\CarbonImmutable;
use Laravel\Ai\Files\Document;
use Laravel\Ai\Files\Image;
use Throwable;

/**
 * Fixed rules first. Only when they miss the amount, date or seller is an outside AI
 * service asked, and only if the company that runs this app has switched it on.
 */
final readonly class HelpedBillReader implements BillReader
{
    public function __construct(private RuleBillReader $rules) {}

    public function read(string $file, string $mime, ?string $ourGstin): BillFacts
    {
        $facts = $this->rules->read($file, $mime, $ourGstin);

        if ($facts->totalPaise !== null && $facts->date !== null && $facts->seller !== null) {
            return $facts;
        }

        try {
            $answer = (new BillAgent)->prompt(
                'Copy the values from this bill.',
                attachments: [$mime === 'application/pdf' ? Document::fromPath($file) : Image::fromPath($file)],
                provider: (string) config('documents.ai_provider'),
                timeout: 40,
            );
        } catch (Throwable $e) {
            report($e);

            return $facts;
        }

        $text = function (string $key) use ($answer): ?string {
            $value = $answer[$key] ?? null;

            return is_string($value) && trim($value) !== '' ? mb_substr(trim($value), 0, 160) : null;
        };

        return new BillFacts(
            seller: $text('seller') ?? $facts->seller,
            sellerGstin: $facts->sellerGstin,
            buyerGstin: $facts->buyerGstin,
            number: $facts->number ?? $text('number'),
            date: $facts->date ?? $this->date($text('date')),
            totalPaise: $facts->totalPaise ?? $this->paise($text('total')),
            gstPaise: $facts->gstPaise ?? $this->paise($text('gst')),
            currency: $facts->currency ?? $text('currency'),
            dueOn: $facts->dueOn,
            payToHash: $facts->payToHash,
            payToLast4: $facts->payToLast4,
        );
    }

    private function paise(?string $typed): ?int
    {
        $clean = str_replace([',', '₹', ' '], '', (string) $typed);

        return preg_match('/^\d{1,9}(\.\d{1,2})?$/', $clean) === 1 ? (int) round((float) $clean * 100) : null;
    }

    private function date(?string $typed): ?string
    {
        if ($typed === null || preg_match('/^\d{4}-\d{2}-\d{2}$/', $typed) !== 1) {
            return null;
        }

        $date = CarbonImmutable::parse($typed);

        return $date->betweenIncluded(now()->subYears(3), now()->addDay()) ? $typed : null;
    }
}
