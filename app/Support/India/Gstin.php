<?php

declare(strict_types=1);

namespace App\Support\India;

use InvalidArgumentException;

/** A GST number whose shape, state and check character are right. It does not prove the number is active. */
final readonly class Gstin
{
    private const LETTERS = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';

    private function __construct(public string $value) {}

    /** @throws InvalidArgumentException with words that can be shown to the person */
    public static function from(string $typed): self
    {
        $value = strtoupper((string) preg_replace('/[\s-]/', '', $typed));

        if (strlen($value) !== 15) {
            throw new InvalidArgumentException('A GST number has 15 letters and digits. This one has '.strlen($value).'.');
        }

        if (preg_match('/^\d{2}[A-Z]{5}\d{4}[A-Z][1-9A-Z][A-Z][0-9A-Z]$/', $value) !== 1) {
            throw new InvalidArgumentException('Check the letters and digits. It should look like 29ABCDE1234F1Z5.');
        }

        if (States::name(substr($value, 0, 2)) === null) {
            throw new InvalidArgumentException('Check the first two digits. They should be a state code.');
        }

        if (self::checkCharacter(substr($value, 0, 14)) !== $value[14]) {
            throw new InvalidArgumentException('Check the last character. It does not fit the rest.');
        }

        return new self($value);
    }

    public static function isValid(string $typed): bool
    {
        try {
            self::from($typed);

            return true;
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    /** The 15th character, worked out from the first 14 (the official base-36 method). */
    public static function checkCharacter(string $first14): string
    {
        $sum = 0;

        foreach (str_split($first14) as $place => $letter) {
            $product = (int) strpos(self::LETTERS, $letter) * ($place % 2 === 0 ? 1 : 2);
            $sum += intdiv($product, 36) + $product % 36;
        }

        return self::LETTERS[(36 - $sum % 36) % 36];
    }

    public function stateCode(): string
    {
        return substr($this->value, 0, 2);
    }

    public function pan(): string
    {
        return substr($this->value, 2, 10);
    }
}
