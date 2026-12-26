<?php

declare(strict_types=1);

use App\Modules\Bank\Jobs\AddLargeStatement;
use App\Modules\Bank\Models\BankLine;
use App\Modules\Bank\Models\MoneyAccount;
use App\Modules\Bank\Models\Statement;
use App\Modules\Companies\Enums\Role;
use App\Support\Messages\DeliverMessage;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route as OneRoute;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Office;

/** Every address inside a company, also ones that are added later. */
$inside = fn () => collect(Route::getRoutes()->getRoutes())->filter(fn (OneRoute $r): bool => str_starts_with($r->uri(), 'c/{company}'));
$url = fn (OneRoute $r, string $company): string => '/'.preg_replace_callback('/\{(\w+)\??\}/', fn (array $m): string => match (true) {
    $m[1] === 'company' => $company, preg_match('/^[a-z]+(\|[a-z]+)+$/', $r->wheres[$m[1]] ?? '') === 1 => explode('|', $r->wheres[$m[1]])[0], default => (string) Str::uuid7(),
}, $r->uri());

it('hides every page of a company from strangers and from people who left', function () use ($inside, $url): void {
    $office = new Office;
    $stranger = (new Office('Other'))->owner;
    expect($inside()->count())->toBeGreaterThan(90);

    foreach ($inside() as $route) {
        $method = strtolower($route->methods()[0]);
        $address = $url($route, $office->company->id);
        $this->actingAs($stranger);
        expect($this->{$method}($address)->getStatusCode())->toBe(404, "{$method} {$address}");
        auth()->logout();
        expect($this->{$method}($address)->getStatusCode())->toBe(302, "{$method} {$address} without signing in");
    }
});

it('never answers with an error for a wrong ID', function () use ($inside, $url): void {
    $office = new Office;
    $this->withoutExceptionHandling([HttpException::class, ValidationException::class, ModelNotFoundException::class]);

    foreach ($inside() as $route) {
        $method = strtolower($route->methods()[0]);
        $address = $url($route, $office->company->id);
        $this->actingAs($office->owner);
        expect($this->{$method}($address)->getStatusCode())->toBeLessThan(500, "{$method} {$address}");
    }
});

it('gives staff no more than their own work', function () use ($inside, $url): void {
    $office = new Office;
    $this->actingAs($office->add('Arjun', Role::Staff));
    // Pages without an ID that a staff member may open. A new page must be added here on purpose.
    $may = ['', '/expenses', '/expenses/new', '/bills', '/questions', '/you', '/notices'];
    $opened = [];

    foreach ($inside() as $route) {
        if ($route->methods()[0] === 'GET' && substr_count($route->uri(), '{') === 1 && $this->get($url($route, $office->company->id))->getStatusCode() === 200) {
            $opened[] = Str::after($route->uri(), 'c/{company}');
        }
    }

    expect($opened)->toEqualCanonicalizing($may);
});

it('sorts a long statement in the background, once', function (): void {
    Storage::fake('local');
    $office = new Office;
    $this->actingAs($office->owner);
    $csv = "Date,Narration,Ref No,Debit,Credit\n".implode('', array_map(fn (int $n): string => "01/12/2026,SMS ALERT CHGS {$n},,{$n},\n", range(1, 301)));
    $account = $office->in(fn () => MoneyAccount::create(['name' => 'Main', 'kind' => 'bank']));
    $this->post("{$office->url}/bank/statements", ['account_id' => $account->id, 'file' => UploadedFile::fake()->createWithContent('s.csv', $csv)]);
    $id = $office->in(fn () => Statement::query()->sole()->id);
    Queue::fake([AddLargeStatement::class, DeliverMessage::class]);
    $this->post("{$office->url}/bank/statements/{$id}/add")->assertSessionHas('done', 'We are sorting 301 lines. You can go on with other work.');
    $this->get("{$office->url}/bank")->assertInertia(fn ($page) => $page->where('adding', ['Main']));
    $job = Queue::pushed(AddLargeStatement::class)->sole();
    app()->call([$job, 'handle']);
    app()->call([$job, 'handle']);
    expect($office->in(fn () => [BankLine::query()->count(), Statement::query()->sole()->status]))->toBe([301, 'added']);
});

it('says what is not ready on a server, and never shows a key', function (): void {
    config(['services.brevo.key' => 'very-secret', 'app.debug' => true]);
    $this->artisan('app:ready')->expectsOutputToContain('Set APP_DEBUG=false')->doesntExpectOutputToContain('very-secret')->assertFailed();
});
