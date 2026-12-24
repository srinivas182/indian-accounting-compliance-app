<?php

declare(strict_types=1);

namespace App\Modules\Documents\Reading;

/** What was read from a bill. Anything not clear is null, and the person is asked. */
final readonly class BillFacts
{
    public function __construct(
        public ?string $seller = null,
        public ?string $sellerGstin = null,
        public ?string $buyerGstin = null,
        public ?string $number = null,
        public ?string $date = null,
        public ?int $totalPaise = null,
        public ?int $gstPaise = null,
        public ?string $currency = null,
        public ?string $dueOn = null,
        public ?string $payToHash = null,
        public ?string $payToLast4 = null,
    ) {}

    /** @param array<string, mixed> $facts */
    public static function fromArray(array $facts): self
    {
        $text = fn (string $key): ?string => is_string($facts[$key] ?? null) && $facts[$key] !== '' ? $facts[$key] : null;
        $int = fn (string $key): ?int => is_int($facts[$key] ?? null) ? $facts[$key] : null;

        return new self($text('seller'), $text('sellerGstin'), $text('buyerGstin'), $text('number'), $text('date'), $int('totalPaise'), $int('gstPaise'), $text('currency'), $text('dueOn'), $text('payToHash'), $text('payToLast4'));
    }

    /** @return array<string, string|int|null> */
    public function toArray(): array
    {
        return get_object_vars($this);
    }

    public function isForeign(): bool
    {
        return $this->currency !== null && $this->currency !== 'INR';
    }
}
