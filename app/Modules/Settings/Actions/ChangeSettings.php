<?php

declare(strict_types=1);

namespace App\Modules\Settings\Actions;

use App\Modules\Companies\Models\Company;
use App\Modules\History\History;
use App\Modules\History\Models\HistoryEntry;
use App\Modules\Settings\Settings;
use App\Modules\Settings\SettingsPages;
use App\Support\Company\CompanyContext;
use Illuminate\Support\Facades\DB;

final readonly class ChangeSettings
{
    public function __construct(private Settings $settings, private CompanyContext $context, private History $history) {}

    /** @return array<string, mixed> */
    public function current(string $page): array
    {
        $keys = array_column(SettingsPages::all()[$page]['fields'], 'key');

        return SettingsPages::all()[$page]['table'] === 'company' ? $this->company()->only($keys) : $this->settings->many($keys);
    }

    /**
     * Saves only what changed.
     *
     * @param  array<string, mixed>  $values
     * @return HistoryEntry|null null when nothing changed
     */
    public function handle(string $page, array $values): ?HistoryEntry
    {
        return DB::transaction(function () use ($page, $values): ?HistoryEntry {
            $before = $this->current($page);
            $changed = array_filter($values, fn (mixed $value, string $key): bool => array_key_exists($key, $before) && $before[$key] !== $value, ARRAY_FILTER_USE_BOTH);

            if ($changed === []) {
                return null;
            }

            if (SettingsPages::all()[$page]['table'] === 'company') {
                $this->company()->update($changed);
            } else {
                foreach ($changed as $key => $value) {
                    $this->settings->put($key, $value);
                }
            }

            return $this->history->record('settings.changed', $this->company(), ['page' => $page, 'values' => array_intersect_key($before, $changed)], ['page' => $page, 'values' => $changed]);
        });
    }

    /** Puts the old values back. This is written in history as a new change. */
    public function undo(HistoryEntry $entry): void
    {
        /** @var array{page: string, values: array<string, mixed>} $before */
        $before = $entry->before;
        $this->handle($before['page'], $before['values']);
    }

    private function company(): Company
    {
        return Company::query()->findOrFail($this->context->requireCompanyId());
    }
}
