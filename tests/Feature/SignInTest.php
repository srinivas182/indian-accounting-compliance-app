<?php

declare(strict_types=1);

use App\Modules\Companies\Actions\CreateCompany;
use App\Modules\Identity\Actions\SendCode;
use App\Modules\Identity\Enums\Channel;
use App\Modules\Identity\Jobs\DeliverCode;
use App\Modules\Identity\Mail\SignInCode;
use App\Modules\Identity\Models\Device;
use App\Modules\Identity\Models\LoginCode;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Support\Contact;
use App\Modules\Identity\Support\DeviceName;
use App\Support\WhatsApp\WhatsApp;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    config(['auth.test_code' => '482916']);
    Mail::fake();
});

$ask = fn (string $contact) => test()->post('/sign-in', ['contact' => $contact]);
$enter = fn (string $code, bool $remember = false) => test()->post('/sign-in/code', ['code' => $code, 'remember' => $remember]);

it('signs a new person in with a mobile number and a code', function () use ($ask, $enter): void {
    $ask('98765 43210')->assertRedirect('/sign-in/code');
    $enter('482916')->assertRedirect('/home');

    $this->assertAuthenticatedAs(User::query()->where('mobile', '+919876543210')->sole());
});

it('writes a contact the same way however it is typed', function (string $typed, string $saved): void {
    expect(Contact::from($typed)->value)->toBe($saved);
})->with([['+91 98765-43210', '+919876543210'], ['09876543210', '+919876543210'], ['919876543210', '+919876543210'], [' Sunil@Example.com ', 'sunil@example.com'], ['+1 415 555 0100', '+14155550100']]);

it('explains a contact that cannot be right', function (string $typed) use ($ask): void {
    $ask($typed)->assertSessionHasErrors('contact');
    expect(LoginCode::query()->count())->toBe(0);
})->with(['12345', '1234567890', 'name@', '+91 12345 67890', '']);

it('answers the same for a known and an unknown person', function () use ($ask): void {
    User::factory()->create(['email' => 'known@example.com']);
    $known = $ask('known@example.com');
    $unknown = $ask('unknown@example.com');

    expect($known->status())->toBe($unknown->status())
        ->and($known->headers->get('Location'))->toBe($unknown->headers->get('Location'));
    Mail::assertSent(SignInCode::class, 2);
});

it('does not say if a number has an email', function () use ($ask): void {
    foreach (['+919876543210' => 'has@example.com', '+919876543211' => null] as $mobile => $email) {
        User::factory()->create(['mobile' => $mobile, 'email' => $email]);
        $ask($mobile);
        $this->travel(31)->seconds();
        $this->post('/sign-in/resend', ['email' => true])->assertRedirect('/sign-in/code')->assertSessionHas('done');
        $this->get('/sign-in/code')->assertInertia(fn ($page) => $page->where('sentTo', 'the email on your account, if there is one'));
    }
    Mail::assertSent(SignInCode::class, 1);
});

it('blocks a code after five wrong tries', function () use ($ask, $enter): void {
    $ask('9876543210');
    foreach ([4, 3, 2] as $left) {
        $enter('000000')->assertSessionHasErrors(['code' => "That code did not match. {$left} tries left."]);
    }
    $enter('000000')->assertSessionHasErrors(['code' => 'That code did not match. 1 try left.']);
    $enter('000000')->assertSessionHasErrors(['code' => 'Too many tries. Send a new code.']);
    $enter('482916')->assertSessionHasErrors('code');
    $this->assertGuest();
});

it('refuses an old code and a used code', function () use ($ask, $enter): void {
    $ask('9876543210');
    $this->travel(6)->minutes();
    $enter('482916')->assertSessionHasErrors(['code' => 'This code has expired. Send a new one.']);

    $this->travel(1)->minutes();
    $ask('9876543210');
    $enter('482916')->assertRedirect('/home');
    $this->post('/sign-out');
    $this->withSession(['sign_in' => ['contact' => '+919876543210', 'channel' => 'whatsapp', 'sent_at' => 0]]);
    $enter('482916')->assertSessionHasErrors('code');
});

it('stops the old code when a new one is sent', function () use ($ask): void {
    $ask('9876543210');
    $ask('9876543210');
    expect(LoginCode::query()->whereNull('used_at')->count())->toBe(1);
});

it('limits how many codes one number can ask for', function () use ($ask): void {
    foreach (range(1, 5) as $i) {
        $ask('9876543210')->assertSessionHasNoErrors();
    }
    $ask('9876543210')->assertSessionHasErrors('contact');
    $ask('9876543211')->assertSessionHasNoErrors();
});

it('makes the person wait before asking again', function () use ($ask): void {
    $ask('9876543210');
    $this->post('/sign-in/resend')->assertSessionHasErrors('code');
    $this->travel(31)->seconds();
    $this->post('/sign-in/resend')->assertSessionHasNoErrors();
});

it('never stores the code itself, and encrypts it in the queue', function () use ($ask): void {
    Queue::fake();
    $ask('9876543210');
    expect(LoginCode::query()->sole()->code_hash)->not->toContain('482916')
        ->and(new DeliverCode(Channel::Email, 'a@b.c', '1', 1))->toBeInstanceOf(ShouldBeEncrypted::class);
    Queue::assertPushed(DeliverCode::class);
});

it('ignores the test code in production', function (): void {
    Queue::fake();
    app()->detectEnvironment(fn () => 'production');
    app(SendCode::class)->handle(Contact::from('9876543210'));
    app()->detectEnvironment(fn () => 'testing');

    expect(LoginCode::query()->sole()->code_hash)->not->toBe(LoginCode::hash('+919876543210', '482916'));
});

describe('new device', function () use ($ask, $enter): void {
    beforeEach(function (): void {
        $this->sunil = User::factory()->create(['mobile' => '+919876543210', 'email' => 'sunil@example.com']);
    });

    it('asks an owner for a second code, on their other contact', function () use ($ask, $enter): void {
        app(CreateCompany::class)->handle($this->sunil, 'First Company');
        $ask('9876543210');
        $enter('482916')->assertRedirect('/sign-in/code');
        $this->assertGuest();
        Mail::assertSent(SignInCode::class, fn (SignInCode $mail) => $mail->hasTo('sunil@example.com'));

        $this->get('/home')->assertRedirect('/');
        $enter('482916')->assertRedirect('/home');
        $this->assertAuthenticatedAs($this->sunil);
    });

    it('does not ask staff twice', function () use ($ask, $enter): void {
        $ask('9876543210');
        $enter('482916')->assertRedirect('/home');
    });

    it('remembers the device and lets it be ended', function () use ($ask, $enter): void {
        $ask('9876543210');
        $cookie = $enter('482916', true)->getCookie(Device::COOKIE);
        expect($cookie)->not->toBeNull();

        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->withCookie(Device::COOKIE, (string) $cookie->getValue())->get('/home')->assertRedirect('/start');

        Device::query()->update(['ended_at' => now()]);
        $this->app['auth']->forgetGuards();
        $this->get('/home')->assertRedirect('/');
    });

    it('keeps the device signed in while it is used, and forgets it after 90 quiet days', function () use ($ask, $enter): void {
        $ask('9876543210');
        $token = (string) $enter('482916', true)->getCookie(Device::COOKIE)?->getValue();
        $open = function () use ($token) {
            $this->app['auth']->forgetGuards();
            $this->flushSession();

            return $this->withCookie(Device::COOKIE, $token)->get('/home');
        };
        $this->travel(80)->days();
        $kept = $open()->assertRedirect('/start')->getCookie(Device::COOKIE);
        expect($kept?->getValue())->toBe($token)->and($kept?->getExpiresTime())->toBeGreaterThan(now()->addDays(89)->getTimestamp());
        $this->travel(80)->days();
        $open()->assertRedirect('/start');
        $this->travel(91)->days();
        $open()->assertRedirect('/');
    });
});

it('uses only email on a live server until WhatsApp is ready', function (): void {
    $this->app['env'] = 'production';
    $this->get('/')->assertInertia(fn ($page) => $page->where('emailFirst', true));
    config(['services.whatsapp.token' => 't', 'services.whatsapp.phone_id' => '1']);
    $this->get('/')->assertInertia(fn ($page) => $page->where('emailFirst', false));
});

it('sends the code with the approved WhatsApp message', function (): void {
    config(['services.whatsapp.token' => 'test', 'services.whatsapp.phone_id' => '1']);
    Http::fake();
    app(WhatsApp::class)->sendSignInCode('+919876543210', '482916');
    Http::assertSent(fn ($request) => $request['to'] === '919876543210' && $request['template']['name'] === 'sign_in_code');
});

it('gives a device a name people know', function (string $agent, string $name): void {
    expect(DeviceName::from($agent))->toBe($name);
})->with([
    ['Mozilla/5.0 (Linux; Android 15) Chrome/140 Mobile Safari/537', 'Chrome on Android'],
    ['Mozilla/5.0 (Windows NT 10.0) Chrome/140 Safari/537 Edg/140', 'Edge on Windows'],
    ['', 'Browser on a device'],
]);
