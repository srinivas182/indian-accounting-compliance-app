<?php

declare(strict_types=1);

namespace App\Modules\History\Http;

use App\Modules\History\HistoryWords;
use App\Modules\History\Models\HistoryEntry;
use App\Support\Company\CompanyContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final readonly class HistoryController
{
    private const KINDS = ['people' => ['person.%', 'preview.%'], 'settings' => ['settings.%', 'company.%'], 'sign-ins' => ['signed.%']];

    public function __construct(private HistoryWords $words, private CompanyContext $context) {}

    public function index(Request $request): Response
    {
        $kind = $request->string('show')->toString();
        $entries = $this->query($kind)->simplePaginate(50)->withQueryString();

        return Inertia::render('settings/history', [
            'show' => array_key_exists($kind, self::KINDS) ? $kind : 'everything',
            'entries' => collect($entries->items())->map(fn (HistoryEntry $entry): array => [
                'id' => $entry->id,
                'who' => $entry->user->name ?? 'The app',
                ...$this->words->for($entry),
                'day' => $entry->created_at->timezone('Asia/Kolkata')->format('l, j F Y'),
                'time' => $entry->created_at->timezone('Asia/Kolkata')->format('g:i a'),
                'canUndo' => $entry->action === 'settings.changed',
            ])->all(),
            'older' => $entries->nextPageUrl(),
            'newer' => $entries->previousPageUrl(),
        ]);
    }

    public function download(): StreamedResponse
    {
        $companyId = $this->context->requireCompanyId();

        // The file is written after the request has closed the company, so it opens it again.
        return response()->streamDownload(fn () => $this->context->run($companyId, function (): void {
            $file = fopen('php://output', 'w');

            if ($file === false) {
                return;
            }

            fputcsv($file, ['When', 'Who', 'What', 'Before'], escape: '');
            $this->query('')->lazy(500)->each(function (HistoryEntry $entry) use ($file): void {
                $words = $this->words->for($entry);
                $row = [$entry->created_at->timezone('Asia/Kolkata')->format('Y-m-d H:i:s'), $entry->user->name ?? 'The app', $words['text'], $words['before'] ?? ''];
                // A leading = + - @ would run as a formula in Excel.
                fputcsv($file, array_map(fn (string $cell): string => preg_match('/^[=+\-@\t\r]/', $cell) === 1 ? "'".$cell : $cell, $row), escape: '');
            });
            fclose($file);
        }), 'history.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return Builder<HistoryEntry> */
    private function query(string $kind): Builder
    {
        return HistoryEntry::query()->with('user')->orderByDesc('created_at')->orderByDesc('id')
            ->when(self::KINDS[$kind] ?? null, fn (Builder $query, array $patterns) => $query->where(function (Builder $query) use ($patterns): void {
                foreach ($patterns as $pattern) {
                    $query->orWhere('action', 'like', $pattern);
                }
            }));
    }
}
