<?php

declare(strict_types=1);

namespace App\Modules\Identity\Support;

use App\Modules\Identity\Enums\Channel;
use InvalidArgumentException;

/** A mobile number or an email address, always written the same way. */
final readonly class Contact
{
    private function __construct(public string $value, public bool $isEmail) {}

    /** @throws InvalidArgumentException with words that can be shown to the person */
    public static function from(string $typed): self
    {
        return str_contains($typed, '@') ? self::email($typed) : self::mobile($typed);
    }

    public static function email(string $typed): self
    {
        $email = mb_strtolower(trim($typed));

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Check the email address. It should look like name@company.com.');
        }

        return new self($email, true);
    }

    /** Indian numbers need no country code. Other countries start with a plus sign. */
    public static function mobile(string $typed): self
    {
        $clean = (string) preg_replace('/[\s().-]/', '', trim($typed));

        if (preg_match('/^(?:\+?91|0)?([6-9]\d{9})$/', $clean, $match) === 1) {
            return new self('+91'.$match[1], false);
        }

        if (! str_starts_with($clean, '+91') && preg_match('/^\+[1-9]\d{7,14}$/', $clean) === 1) {
            return new self($clean, false);
        }

        throw new InvalidArgumentException('Check the mobile number. It should have 10 digits.');
    }

    public function channel(): Channel
    {
        return $this->isEmail ? Channel::Email : Channel::WhatsApp;
    }

    public function column(): string
    {
        return $this->isEmail ? 'email' : 'mobile';
    }

    /** Easy to read: +91 98765 43210. */
    public static function pretty(?string $value): string
    {
        return (string) preg_replace('/^\+91(\d{5})(\d{5})$/', '+91 $1 $2', (string) $value);
    }

    /** Enough to recognise it, not enough to copy it. */
    public function hidden(): string
    {
        if ($this->isEmail) {
            [$name, $domain] = explode('@', $this->value, 2);

            return mb_substr($name, 0, 1).'•••@'.$domain;
        }

        return mb_substr($this->value, 0, 3).' •••••'.mb_substr($this->value, -3);
    }
}
