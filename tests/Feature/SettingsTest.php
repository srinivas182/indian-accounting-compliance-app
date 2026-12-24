<?php

declare(strict_types=1);

use App\Modules\Companies\Actions\CreateCompany;
use App\Modules\Companies\Enums\Role;
use App\Modules\Companies\Models\Company;
use App\Modules\Companies\Models\Membership;
use App\Modules\History\Models\HistoryEntry;
use App\Modules\Identity\Models\Device;
use App\Modules\Identity\Models\User;
use App\Modules\Settings\Settings;
use App\Support\Company\CompanyContext;
use App\Support\Money\Rupees;

beforeEach(function (): void {
    config(['auth.test_code' => '482916']);
    $this->sunil = User::factory()->create(['name' => 'Sunil', 'email' => 'sunil@example.com']);
    $this->company = app(CreateCompany::class)->handle($this->sunil, 'First Company', ['state_code' => '29']);
    $this->base = "/c/{$this->company->id}";
    $this->in = fn (callable $work) => app(CompanyContext::class)->run($this->company->id, $work(...));
    $this->actingAs($this->sunil);
});

it('saves a setting, writes it in history, and can undo it', function (): void {
    $this->put("{$this->base}/settings/approvals", ['approval_limit_paise' => 250000, 'backup_approver' => true, 'voucher_always' => false])->assertSessionHasNoErrors();
    expect(($this->in)(fn () => app(Settings::class)->int('approval_limit_paise')))->toBe(250000);

    $undo = session('undo');
    $this->get("{$this->base}/settings/history?show=settings")->assertInertia(fn ($page) => $page
        ->where('entries.0.text', 'changed Ask me above: ₹2,500')->where('entries.0.before', 'Ask me above: ₹1,000')->where('entries.0.canUndo', true));

    $this->post($undo)->assertSessionHas('done', 'Changed back.');
    expect(($this->in)(fn () => app(Settings::class)->int('approval_limit_paise')))->toBe(100000);
});

it('remembers what the setting was on an earlier day', function (): void {
    $before = now();
    $this->travel(1)->days();
    $this->put("{$this->base}/settings/approvals", ['approval_limit_paise' => 250000, 'backup_approver' => true, 'voucher_always' => false]);

    expect(($this->in)(fn () => app(Settings::class)->int('approval_limit_paise', $before)))->toBe(100000);
});

it('changes company details, and undoes them', function (): void {
    $this->put("{$this->base}/settings/company", ['name' => 'New Name', 'address' => 'Road 1', 'pan' => null, 'state_code' => '29']);
    expect(($this->in)(fn () => Company::query()->findOrFail($this->company->id)->name))->toBe('New Name');
    $this->post(session('undo'));
    expect(($this->in)(fn () => Company::query()->findOrFail($this->company->id)->only('name', 'address')))->toBe(['name' => 'First Company', 'address' => null]);
});

it('says when nothing changed, and refuses wrong values', function (): void {
    $this->put("{$this->base}/settings/approvals", ['approval_limit_paise' => 100000, 'backup_approver' => true, 'voucher_always' => false])->assertSessionHas('done', 'Nothing changed.');
    $this->put("{$this->base}/settings/approvals", ['approval_limit_paise' => -1, 'backup_approver' => true, 'voucher_always' => false])->assertSessionHasErrors('approval_limit_paise');
    $this->get("{$this->base}/settings/unknown")->assertNotFound();
});

it('keeps settings and history for the owner', function (Role $role): void {
    $user = User::factory()->create();
    ($this->in)(fn () => Membership::create(['company_id' => $this->company->id, 'user_id' => $user->id, 'role' => $role]));
    $this->actingAs($user);

    foreach (['settings', 'settings/company', 'settings/history', 'settings/history/download'] as $page) {
        $this->get("{$this->base}/{$page}")->assertForbidden();
    }
    $this->get("{$this->base}/you")->assertOk();
})->with([Role::Accountant, Role::Staff, Role::Ca]);

it('downloads history without letting a name run as a formula', function (): void {
    $this->sunil->update(['name' => '=HYPERLINK("x")']);
    $file = $this->get("{$this->base}/settings/history/download")->streamedContent();
    expect($file)->toContain('created First Company')->toContain("'=HYPERLINK");
});

it('adds a second contact only after its own code', function (): void {
    $this->post("{$this->base}/you/contact", ['contact' => '98765 43210'])->assertSessionHasNoErrors();
    $this->put("{$this->base}/you/contact", ['code' => '000000'])->assertSessionHasErrors('code');
    expect($this->sunil->refresh()->mobile)->toBeNull();

    $this->put("{$this->base}/you/contact", ['code' => '482916'])->assertSessionHasNoErrors();
    expect($this->sunil->refresh()->mobile)->toBe('+919876543210');
});

it('ends only a person\'s own devices', function (): void {
    $make = fn (User $user) => Device::create(['user_id' => $user->id, 'token_hash' => Str::random(64), 'name' => 'Chrome on Android', 'last_used_at' => now()]);
    $mine = $make($this->sunil);
    $theirs = $make(User::factory()->create());

    $this->delete("{$this->base}/you/devices/{$mine->id}")->assertSessionHasNoErrors();
    $this->delete("{$this->base}/you/devices/{$theirs->id}")->assertNotFound();
    expect($mine->refresh()->ended_at)->not->toBeNull()->and($theirs->refresh()->ended_at)->toBeNull();
});

it('writes a sign-in in the history of the company', function (): void {
    $this->post('/sign-out');
    $this->post('/sign-in', ['contact' => 'sunil@example.com']);
    $this->post('/sign-in/code', ['code' => '482916'])->assertRedirect('/home')->assertSessionHasNoErrors();
    expect(($this->in)(fn () => HistoryEntry::query()->where('action', 'signed.in')->count()))->toBe(1);
});

it('writes money the Indian way', function (int $paise, string $words): void {
    expect(Rupees::format($paise))->toBe($words);
})->with([[0, '₹0'], [99900, '₹999'], [100000, '₹1,000'], [175503000, '₹17,55,030'], [-37250, '−₹372.50'], [12345678905, '₹12,34,56,789.05']]);
