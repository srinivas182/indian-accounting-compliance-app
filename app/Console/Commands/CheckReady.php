<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\WhatsApp\WhatsApp;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/** Run it on the server before real people use it. It changes nothing and never prints a key. */
final class CheckReady extends Command
{
    protected $signature = 'app:ready';

    protected $description = 'Checks that this server is safe and complete';

    public function handle(WhatsApp $whatsApp): int
    {
        $isLive = app()->isProduction();
        // What must be true, and what a person should do when it is not.
        $must = [
            ['The app runs in production mode', $isLive, 'Set APP_ENV=production'],
            ['Error details are hidden', ! config('app.debug'), 'Set APP_DEBUG=false'],
            ['The app has its own key', is_string(config('app.key')) && strlen(config('app.key')) > 40, 'Run php artisan key:generate --show and set APP_KEY. Keep a copy in a safe place: without it, encrypted data is lost'],
            ['The address starts with https', str_starts_with((string) config('app.url'), 'https://'), 'Set APP_URL'],
            ['There is no fixed sign-in code', blank(config('auth.test_code')), 'Remove SIGN_IN_TEST_CODE'],
            ['Cookies are only sent over https', config('session.secure') === true, 'Set SESSION_SECURE_COOKIE=true'],
            ['Sessions are encrypted', config('session.encrypt') === true, 'Set SESSION_ENCRYPT=true'],
            ['The website cannot switch off the company rules', $this->works(fn (): bool => $this->loginIsLimited()), 'DB_USERNAME must not be a superuser, must not have BYPASSRLS, and must not own the tables'],
            ['Every company table is protected', $this->works(fn (): bool => $this->tablesAreProtected()), 'A table with company_id has no row rule. Use CompanyTable::protect()'],
            ['The database is up to date', $this->works(fn (): bool => $this->isMigrated()), 'Run php artisan migrate --database=owner --force'],
            ['The cache works', $this->works(fn (): bool => Cache::put('ready', 1, 5) && is_numeric(Cache::get('ready'))), 'Check REDIS_HOST and REDIS_PASSWORD'],
            ['Work runs in the background', config('queue.default') !== 'sync', 'Set QUEUE_CONNECTION=redis and start the worker'],
            ['Files can be stored and read', $this->works(fn (): bool => $this->canStore()), 'Check DOCUMENT_DISK and the AWS_ settings'],
            ['PDF and photo readers are installed', $this->works(fn (): bool => Process::run('pdftotext -v')->successful() && Process::run('tesseract --version')->successful()), 'Install poppler-utils and tesseract-ocr'],
            ['Email can be sent', ! in_array(config('mail.default'), ['log', 'array'], true) && ! str_ends_with((string) config('mail.from.address'), 'example.com') && (config('mail.default') !== 'brevo' || filled(config('services.brevo.key'))), 'Set MAIL_MAILER=brevo, BREVO_API_KEY and MAIL_FROM_ADDRESS'],
        ];
        $good = [
            ['Files are kept outside this server', config('filesystems.disks.'.config('filesystems.documents').'.driver') === 's3', 'Set DOCUMENT_DISK=s3. Then a lost server loses no bills'],
            ['WhatsApp is connected', $whatsApp->isReady() && filled(config('services.whatsapp.app_secret')) && filled(config('services.whatsapp.verify_token')), 'See docs/whatsapp-setup.md. Until then codes go by email'],
            ['Bills by email are connected', filled(config('services.brevo.inbound_secret')) && filled(config('services.brevo.bills_domain')), 'Set BILLS_DOMAIN and BREVO_INBOUND_SECRET'],
            ['Someone is told when work fails', filled(config('app.alert_email')), 'Set ALERT_EMAIL'],
        ];

        $failed = 0;

        foreach ($must as [$what, $isGood, $fix]) {
            $this->line(($isGood ? '<info>OK  </info> ' : '<error>STOP</error> ').$what.($isGood ? '' : ". {$fix}"));
            $failed += $isGood ? 0 : 1;
        }

        foreach ($good as [$what, $isGood, $fix]) {
            $this->line(($isGood ? '<info>OK  </info> ' : '<comment>LATER</comment> ').$what.($isGood ? '' : ". {$fix}"));
        }

        $this->newLine();
        $this->line($failed === 0 ? '<info>Ready.</info>' : "<error>Not ready. {$failed} to fix.</error>");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    /** @param callable(): bool $check */
    private function works(callable $check): bool
    {
        try {
            return $check();
        } catch (Throwable) {
            return false;
        }
    }

    private function loginIsLimited(): bool
    {
        $me = DB::selectOne('select rolsuper, rolbypassrls from pg_roles where rolname = current_user');
        $owns = DB::selectOne("select count(*) as n from pg_tables where schemaname = 'public' and tableowner = current_user");

        return ! $me->rolsuper && ! $me->rolbypassrls && (int) $owns->n === 0;
    }

    private function tablesAreProtected(): bool
    {
        return DB::select("select c.relname from pg_class c join pg_namespace n on n.oid = c.relnamespace join pg_attribute a on a.attrelid = c.oid and a.attname = 'company_id' and not a.attisdropped where n.nspname = 'public' and c.relkind = 'r' and not (c.relrowsecurity and c.relforcerowsecurity) and has_table_privilege(c.oid, 'select, insert, update, delete')") === [];
    }

    private function isMigrated(): bool
    {
        $there = DB::table('migrations')->pluck('migration')->flip();

        return collect(glob(database_path('migrations/*.php')) ?: [])->every(fn (string $f): bool => $there->has(basename($f, '.php')));
    }

    private function canStore(): bool
    {
        $disk = Storage::disk((string) config('filesystems.documents'));
        $path = 'ready/'.Str::uuid().'.txt';
        $works = $disk->put($path, 'ok') && $disk->get($path) === 'ok';
        $disk->delete($path);

        return $works;
    }
}
