<?php

declare(strict_types=1);

namespace App\Modules\EmailBills\Http;

use App\Modules\EmailBills\Jobs\StoreEmailedBills;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Brevo calls this for each email that arrives at the bill addresses. It answers fast and leaves the work to the queue. */
final class ReceiveEmail
{
    public function __invoke(Request $request, string $secret): JsonResponse
    {
        $ours = config('services.brevo.inbound_secret');
        abort_unless(is_string($ours) && $ours !== '' && hash_equals($ours, $secret), 404);

        foreach (array_slice((array) $request->input('items', []), 0, 50) as $item) {
            if (is_array($item)) {
                $this->take($item);
            }
        }

        return response()->json(['ok' => true]);
    }

    /** @param array<array-key, mixed> $item */
    private function take(array $item): void
    {
        $companyId = $this->company($item);
        $id = data_get($item, 'MessageId') ?? data_get($item, 'Uuid.0');

        // Brevo may send the same email again when an answer is slow.
        if ($companyId === null || ! is_string($id) || ! Cache::add('email:'.hash('sha256', $companyId.$id), true, now()->addDays(7))) {
            return;
        }

        $files = [];

        foreach (array_slice((array) data_get($item, 'Attachments', []), 0, 20) as $file) {
            $token = data_get($file, 'DownloadToken');

            if (is_string($token) && $token !== '') {
                $name = data_get($file, 'Name');
                $files[] = ['token' => $token, 'name' => is_string($name) ? $name : 'bill'];
            }
        }

        $from = data_get($item, 'From.Address');
        StoreEmailedBills::dispatch($companyId, is_string($from) ? mb_strtolower($from) : '', $files);
    }

    /** @param array<array-key, mixed> $item */
    private function company(array $item): ?string
    {
        $domain = preg_quote((string) config('services.brevo.bills_domain'), '/');

        foreach ([...(array) data_get($item, 'Recipients', []), ...(array) data_get($item, 'To', []), ...(array) data_get($item, 'Cc', [])] as $to) {
            $address = is_string($to) ? $to : data_get($to, 'Address');

            if (is_string($address) && preg_match('/^bills-([a-z0-9]{10})@'.$domain.'$/', mb_strtolower($address), $m) === 1) {
                $id = DB::selectOne('select company_for_mail_code(?) as id', [$m[1]])->id;

                if ($id !== null) {
                    return (string) $id;
                }
            }
        }

        return null;
    }
}
