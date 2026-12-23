<?php

declare(strict_types=1);

use App\Modules\Companies\Actions\CreateCompany;
use App\Modules\Companies\Enums\Role;
use App\Modules\Companies\Models\Membership;
use App\Modules\History\Models\HistoryEntry;
use App\Modules\Identity\Models\User;
use App\Modules\People\Models\Invite;
use App\Support\Company\CompanyContext;
use App\Support\Messages\DeliverMessage;
use App\Support\Messages\PlainMail;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    config(['auth.test_code' => '482916']);
    $this->sunil = User::factory()->create(['name' => 'Sunil']);
    $this->company = app(CreateCompany::class)->handle($this->sunil, 'First Company');
    $this->base = "/c/{$this->company->id}";
    $this->in = fn (callable $work) => app(CompanyContext::class)->run($this->company->id, $work(...));
    $this->add = fn (User $user, Role $role): Membership => ($this->in)(fn () => Membership::create(['company_id' => $this->company->id, 'user_id' => $user->id, 'role' => $role]));
    $this->invite = function (string $contact, string $role = 'staff'): string {
        Queue::fake([DeliverMessage::class]);
        $this->actingAs($this->sunil)->post("{$this->base}/people/invites", ['name' => 'Arjun', 'contact' => $contact, 'role' => $role])->assertSessionHasNoErrors();
        $url = '';
        Queue::assertPushed(DeliverMessage::class, function (DeliverMessage $job) use (&$url): bool {
            $url = (string) $job->message->url;

            return true;
        });
        $this->app['auth']->forgetGuards();
        $this->flushSession();

        return $url;
    };
});

it('invites a person, who joins with the code sent to the invited number', function (): void {
    Mail::fake();
    $url = ($this->invite)('arjun@example.com');

    $this->get($url)->assertInertia(fn ($page) => $page->component('people/invite')->where('role', 'Staff')->where('company', 'First Company'));
    $this->post($url)->assertRedirect('/sign-in/code');
    $this->post('/sign-in/code', ['code' => '482916'])->assertRedirect($url);
    $this->post($url)->assertRedirect($this->base);

    $arjun = User::query()->where('email', 'arjun@example.com')->sole();
    $membership = ($this->in)(fn () => Membership::query()->where('user_id', $arjun->id)->sole());
    expect($arjun->name)->toBe('Arjun')->and($membership->role)->toBe(Role::Staff);

    // Used once: it does not work again.
    $this->get($url)->assertInertia(fn ($page) => $page->component('people/invite-ended')->where('by', 'Sunil'));
});

it('does not let anyone else use a forwarded invite', function (): void {
    $url = ($this->invite)('arjun@example.com');
    $other = User::factory()->create(['email' => 'other@example.com']);

    $this->actingAs($other)->get($url)->assertInertia(fn ($page) => $page->where('wrongPerson', true));
    $this->actingAs($other)->post($url);
    expect(($this->in)(fn () => Membership::query()->where('user_id', $other->id)->exists()))->toBeFalse();
});

it('refuses an old, cancelled or made-up invite', function (): void {
    $url = ($this->invite)('arjun@example.com');
    $arjun = User::factory()->create(['email' => 'arjun@example.com']);

    $this->travel(8)->days();
    $this->actingAs($arjun)->post($url)->assertRedirect($url);
    $this->get($url)->assertInertia(fn ($page) => $page->component('people/invite-ended'));
    $this->travelBack();

    ($this->in)(fn () => Invite::query()->sole()->update(['cancelled_at' => now()]));
    $this->actingAs($arjun)->post($url);
    expect(($this->in)(fn () => Membership::query()->where('user_id', $arjun->id)->exists()))->toBeFalse();

    $this->get("/invite/{$this->company->id}/made-up")->assertInertia(fn ($page) => $page->component('people/invite-ended')->where('by', null));
});

it('sends the invite by email in plain words', function (): void {
    Mail::fake();
    $this->actingAs($this->sunil)->post("{$this->base}/people/invites", ['name' => 'Asha', 'contact' => 'asha@example.com', 'role' => 'ca']);
    Mail::assertSent(PlainMail::class, function (PlainMail $mail): bool {
        $mail->assertSeeInHtml('Sunil invited you to First Company')->assertSeeInText('You will join as CA');

        return $mail->hasTo('asha@example.com');
    });
});

it('keeps people pages for the owner', function (Role $role): void {
    $user = User::factory()->create();
    $member = ($this->add)($user, $role);
    $this->actingAs($user);

    $this->get("{$this->base}/people")->assertForbidden();
    $this->post("{$this->base}/people/invites", ['name' => 'X', 'contact' => 'x@example.com', 'role' => 'owner'])->assertForbidden();
    $this->put("{$this->base}/people/{$member->id}", ['role' => 'owner', 'allowed' => [], 'approve_limit_paise' => 0])->assertForbidden();
    $this->get("{$this->base}/setup/sells")->assertForbidden();
})->with([Role::Accountant, Role::Staff, Role::Ca]);

it('changes what a person may do, and writes it in history', function (): void {
    $priya = User::factory()->create(['name' => 'Priya']);
    $member = ($this->add)($priya, Role::Accountant);

    $this->actingAs($this->sunil)->put("{$this->base}/people/{$member->id}", ['role' => 'accountant', 'allowed' => ['see_profit', 'manage_people'], 'approve_limit_paise' => 500000])->assertSessionHasNoErrors();

    ($this->in)(function () use ($member): void {
        $member->refresh();
        // "manage_people" can never be handed out this way.
        expect($member->allowed)->toBe(['see_profit'])->and($member->approve_limit_paise)->toBe(500000);
        $entry = HistoryEntry::query()->where('action', 'person.changed')->sole();
        expect($entry->before['approve_limit_paise'])->toBe(0)->and($entry->after['approve_limit_paise'])->toBe(500000);
    });
});

it('always keeps one owner', function (): void {
    $me = ($this->in)(fn () => Membership::query()->where('user_id', $this->sunil->id)->sole());
    $this->actingAs($this->sunil);

    $this->delete("{$this->base}/people/{$me->id}")->assertSessionHasErrors('person');
    $this->put("{$this->base}/people/{$me->id}", ['role' => 'staff', 'allowed' => [], 'approve_limit_paise' => 0])->assertSessionHasErrors('person');

    ($this->add)(User::factory()->create(), Role::Owner);
    $this->delete("{$this->base}/people/{$me->id}")->assertSessionHasNoErrors();
});

it('ends access at once and keeps the past', function (): void {
    $arjun = User::factory()->create(['name' => 'Arjun']);
    $member = ($this->add)($arjun, Role::Staff);
    $this->actingAs($this->sunil)->delete("{$this->base}/people/{$member->id}");

    $this->actingAs($arjun)->get($this->base)->assertNotFound();
    expect(($this->in)(fn () => Membership::query()->whereKey($member->id)->exists()))->toBeTrue();
});

it('shows the app as another person, without letting anything change', function (): void {
    $member = ($this->add)(User::factory()->create(['name' => 'Arjun']), Role::Staff);
    $this->actingAs($this->sunil)->post("{$this->base}/people/{$member->id}/preview")->assertRedirect($this->base);

    $this->get($this->base)->assertInertia(fn ($page) => $page->where('shell.person', 'Arjun')->where('shell.preview', true)->has('shell.menu', 2));
    $this->get("{$this->base}/people")->assertForbidden();
    $this->post("{$this->base}/people/invites", ['name' => 'X', 'contact' => 'x@example.com', 'role' => 'staff'])->assertForbidden();

    $this->post("{$this->base}/people/preview/stop")->assertRedirect();
    $this->get("{$this->base}/people")->assertOk();
    expect(($this->in)(fn () => HistoryEntry::query()->where('action', 'preview.started')->sole()->user_id))->toBe($this->sunil->id);
});

it('does not reach people of another company', function (): void {
    $other = app(CreateCompany::class)->handle($meena = User::factory()->create(), 'Second Company');
    $theirs = app(CompanyContext::class)->run($other->id, fn () => Membership::query()->where('user_id', $meena->id)->sole());

    $this->actingAs($this->sunil)->delete("{$this->base}/people/{$theirs->id}")->assertNotFound();
    $this->post("{$this->base}/people/{$theirs->id}/preview")->assertNotFound();
});
