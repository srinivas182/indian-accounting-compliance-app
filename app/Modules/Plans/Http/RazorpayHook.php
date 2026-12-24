<?php

declare(strict_types=1);

namespace App\Modules\Plans\Http;

use App\Modules\Plans\Models\PlanPayment;
use App\Modules\Plans\PlanState;
use App\Modules\Plans\Razorpay;
use App\Support\Company\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/** Razorpay calls this when a link was paid. This is the only place where a payment by Razorpay counts. */
final readonly class RazorpayHook
{
    public function __invoke(Request $request, Razorpay $razorpay, CompanyContext $context, PlanState $state): JsonResponse
    {
        abort_unless($razorpay->isReady(), 404);
        abort_unless($razorpay->isFromThem($request->getContent(), (string) $request->header('X-Razorpay-Signature')), 403);
        $link = $request->input('payload.payment_link.entity');
        $company = data_get($link, 'notes.company');
        $id = data_get($link, 'reference_id');

        if ($request->input('event') === 'payment_link.paid' && is_string($company) && is_string($id) && Str::isUuid($company) && Str::isUuid($id)) {
            $context->run($company, function () use ($id, $link, $request, $state): void {
                $payment = PlanPayment::query()->find($id);
                $reference = $request->input('payload.payment.entity.id');

                // The link, the amount and the currency must be the ones we made.
                if ($payment === null || $payment->link_id !== data_get($link, 'id') || $payment->amount_paise !== (int) data_get($link, 'amount_paid') || data_get($link, 'currency') !== 'INR') {
                    Log::warning('A payment does not fit what we asked for.', ['link' => data_get($link, 'id')]);

                    return;
                }

                $state->paid($payment->id, is_string($reference) ? mb_substr($reference, 0, 80) : null);
            });
        }

        return response()->json(['ok' => true]);
    }
}
