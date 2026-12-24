<?php

declare(strict_types=1);

namespace App\Modules\Plans;

use App\Modules\Plans\Models\PlanPayment;
use Illuminate\Support\Facades\Http;

/** Makes payment links. Card and bank details are typed on Razorpay's page and never reach us. */
final class Razorpay
{
    public function isReady(): bool
    {
        return filled(config('plans.razorpay.key')) && filled(config('plans.razorpay.secret')) && filled(config('plans.razorpay.webhook_secret'));
    }

    public function link(PlanPayment $payment, string $what, string $backTo): string
    {
        $answer = Http::withBasicAuth((string) config('plans.razorpay.key'), (string) config('plans.razorpay.secret'))->timeout(20)
            ->post('https://api.razorpay.com/v1/payment_links', [
                'amount' => $payment->amount_paise, 'currency' => 'INR', 'accept_partial' => false, 'reference_id' => $payment->id, 'description' => $what,
                'notes' => ['company' => $payment->company_id], 'callback_url' => $backTo, 'callback_method' => 'get',
            ])->throw();
        $payment->update(['link_id' => $answer->json('id'), 'link_url' => $answer->json('short_url')]);

        return (string) $payment->link_url;
    }

    public function isFromThem(string $body, string $signature): bool
    {
        return $this->isReady() && hash_equals(hash_hmac('sha256', $body, (string) config('plans.razorpay.webhook_secret')), $signature);
    }
}
