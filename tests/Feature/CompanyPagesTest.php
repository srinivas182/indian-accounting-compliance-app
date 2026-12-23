<?php

declare(strict_types=1);

use App\Modules\Companies\Actions\CreateCompany;
use App\Modules\Companies\Models\Membership;
use App\Modules\Identity\Models\User;
use App\Support\Company\CompanyContext;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    $this->sunil = User::factory()->create();
    $this->meena = User::factory()->create();
    $this->first = app(CreateCompany::class)->handle($this->sunil, 'First Company');
    app(CreateCompany::class)->handle($this->meena, 'Second Company');
});

it('opens a company for its member', function (): void {
    $this->actingAs($this->sunil)->get("/c/{$this->first->id}")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('company-home')->where('shell.company.name', 'First Company'));
});

it('answers "not found" to a member of another company', function (): void {
    $this->actingAs($this->meena)->get("/c/{$this->first->id}")->assertNotFound();
});

it('answers "not found" for an address that is not real', function (string $id): void {
    $this->actingAs($this->sunil)->get("/c/{$id}")->assertNotFound();
})->with(['1', 'abc', '00000000-0000-0000-0000-000000000000', "' or 1=1"]);

it('answers "not found" after the person has left', function (): void {
    app(CompanyContext::class)->run($this->first->id, fn () => Membership::query()
        ->where('user_id', $this->sunil->id)->update(['ended_at' => now()]));

    $this->actingAs($this->sunil)->get("/c/{$this->first->id}")->assertNotFound();
});

it('sends a visitor who is not signed in to the start page', function (): void {
    $this->get("/c/{$this->first->id}")->assertRedirect('/');
});

it('forgets the company after each request', function (): void {
    $this->actingAs($this->sunil)->get("/c/{$this->first->id}")->assertOk();

    expect(DB::selectOne("select current_setting('app.company_id', true) as id")->id)->toBe('')
        ->and(app(CompanyContext::class)->companyId())->toBeNull();
});

it('sends the safety headers', function (): void {
    $this->get('/')->assertOk()->assertHeader('X-Frame-Options', 'DENY')->assertHeader('X-Content-Type-Options', 'nosniff');
});
