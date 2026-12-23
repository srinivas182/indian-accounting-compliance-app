<?php

declare(strict_types=1);

use App\Modules\Companies\Models\Company;
use App\Modules\Identity\Models\User;
use App\Support\Company\CompanyContext;
use App\Support\India\GstCompany;
use App\Support\India\Gstin;
use App\Support\India\GstLookup;

beforeEach(function (): void {
    $this->user = User::factory()->create(['name' => '']);
    $this->actingAs($this->user);
    $this->number = '29ABCDE1234F1Z'.Gstin::checkCharacter('29ABCDE1234F1Z');
});

$company = fn (): ?Company => app(CompanyContext::class)->actAs(test()->user->id) ?? Company::query()->first();

it('knows real check characters', function (string $number): void {
    expect(Gstin::isValid($number))->toBeTrue();
})->with(['27AAPFU0939F1ZV', '29AAGCB7383J1Z4', '27aapfu0939f1zv ']);

it('says which part of a GST number is wrong', function (string $typed, string $words): void {
    $this->post('/start/gst', ['gstin' => $typed])->assertSessionHasErrors('gstin');
    expect(session('errors')->first('gstin'))->toContain($words);
})->with([['27AAPFU0939F1ZX', 'last character'], ['27AAPFU0939F1Z', 'This one has 14'], ['99AAPFU0939F1ZV', 'state code'], ['AAAAPFU0939F1ZV', 'letters and digits']]);

it('reads state and PAN from the number and saves the company', function () use ($company): void {
    $this->post('/start/gst', ['gstin' => $this->number])->assertRedirect('/start');
    $this->get('/start')->assertInertia(fn ($page) => $page->where('found.state', 'Karnataka')->where('found.pan', 'ABCDE1234F')->where('found.matched', false));

    $this->post('/start', ['gstin' => $this->number, 'name' => 'Sample IT', 'your_name' => 'Sunil'])->assertSessionHasNoErrors();
    $saved = $company();

    expect($saved->only('gstin', 'pan', 'state_code', 'gst_kind', 'setup_step'))
        ->toBe(['gstin' => $this->number, 'pan' => 'ABCDE1234F', 'state_code' => '29', 'gst_kind' => 'regular', 'setup_step' => 2])
        ->and($this->user->refresh()->name)->toBe('Sunil');
});

it('fills in the name when the provider answers', function (): void {
    $this->app->bind(GstLookup::class, fn () => new class implements GstLookup
    {
        public function find(Gstin $gstin): GstCompany
        {
            return new GstCompany('Sample IT', '1 Test Road');
        }
    });
    $this->post('/start/gst', ['gstin' => $this->number]);
    $this->get('/start')->assertInertia(fn ($page) => $page->where('found.name', 'Sample IT')->where('found.matched', true));
});

it('works without a GST number', function () use ($company): void {
    $this->post('/start', ['name' => 'Small Studio', 'your_name' => 'Asha'])->assertSessionHasErrors('state_code');
    $this->post('/start', ['name' => 'Small Studio', 'your_name' => 'Asha', 'state_code' => '07', 'pan' => 'abcde1234f'])->assertSessionHasNoErrors();

    expect($company()->only('gst_kind', 'state_code', 'pan'))->toBe(['gst_kind' => 'none', 'state_code' => '07', 'pan' => 'ABCDE1234F']);
});

it('continues where the owner stopped', function () use ($company): void {
    $this->get('/home')->assertRedirect('/start');
    $this->post('/start', ['name' => 'A', 'your_name' => 'B', 'state_code' => '07']);
    $id = $company()->id;

    $this->get("/c/{$id}")->assertRedirect("/c/{$id}/setup/sells");
    $this->post("/c/{$id}/setup/sells", ['sells' => 'services'])->assertRedirect("/c/{$id}/setup/people");
    $this->get("/c/{$id}")->assertRedirect("/c/{$id}/setup/people");
    $this->post("/c/{$id}/setup/people")->assertRedirect("/c/{$id}");
    $this->get("/c/{$id}")->assertOk();
});

it('does not take a GST number twice, and does not name the owner', function (): void {
    $this->post('/start', ['gstin' => $this->number, 'name' => 'First', 'your_name' => 'Sunil']);
    $this->actingAs(User::factory()->create())->post('/start', ['gstin' => $this->number, 'name' => 'Second'])->assertSessionHasErrors('gstin');

    expect(session('errors')->first('gstin'))->not->toContain('Sunil');
});
