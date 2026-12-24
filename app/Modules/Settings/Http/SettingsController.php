<?php

declare(strict_types=1);

namespace App\Modules\Settings\Http;

use App\Modules\History\Models\HistoryEntry;
use App\Modules\Settings\Actions\ChangeSettings;
use App\Modules\Settings\SettingsPages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final readonly class SettingsController
{
    public function __construct(private ChangeSettings $settings) {}

    public function index(): Response
    {
        return Inertia::render('settings/index', [
            'pages' => array_map(
                fn (string $key, array $page): array => ['key' => $key, 'title' => $page['title'], 'note' => $page['note']],
                array_keys(SettingsPages::all()), SettingsPages::all(),
            ),
        ]);
    }

    public function edit(string $company, string $page): Response
    {
        $settings = SettingsPages::all()[$page] ?? abort(404);

        return Inertia::render('settings/edit', [
            'page' => $page,
            'title' => $settings['title'],
            'note' => $settings['note'],
            'fields' => array_map(fn (array $field): array => array_diff_key($field, ['rules' => 1]), $settings['fields']),
            'values' => $this->settings->current($page),
        ]);
    }

    public function save(Request $request, string $company, string $page): RedirectResponse
    {
        $settings = SettingsPages::all()[$page] ?? abort(404);
        $values = $request->validate(
            array_column($settings['fields'], 'rules', 'key'),
            [...array_combine(array_map(fn (array $f) => $f['key'].'.required', $settings['fields']), array_map(fn (array $f) => $f['label'].' is needed.', $settings['fields'])), 'invoice_prefix.*' => 'Use 1 to 5 capital letters or digits. CN and DN are kept for notes.', 'bank_account.regex' => 'An account number has only digits.', 'bank_ifsc.regex' => 'Check the IFSC. It should look like HDFC0001234.', 'upi_id.regex' => 'Check the UPI ID. It should look like name@bank.', 'usd_swift.regex' => 'A SWIFT code has 8 or 11 letters.', 'lut_number.required_with' => 'Enter the LUT number too.', 'lut_from.required_with' => 'Enter the first day.', 'lut_until.required_with' => 'Enter the last day.', 'lut_until.after' => 'It must be after the first day.', 'pan.regex' => 'Check the PAN. It should look like ABCDE1234F.'],
        );
        $entry = $this->settings->handle($page, $values);

        return $entry === null
            ? back()->with('done', 'Nothing changed.')
            : back()->with('done', 'Saved.')->with('undo', route('settings.undo', [$company, $entry->id]));
    }

    public function undo(string $company, string $id): RedirectResponse
    {
        $this->settings->undo(HistoryEntry::query()->where('action', 'settings.changed')->findOrFail($id));

        return back()->with('done', 'Changed back.');
    }
}
