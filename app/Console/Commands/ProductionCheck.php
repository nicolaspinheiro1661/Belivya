<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Launch gate (phase 4): checks the production configuration and the
 * database security settings. Exits with 1 while any blocking item fails,
 * so a deploy pipeline can refuse to go live.
 */
#[Signature('belivya:production-check')]
#[Description('Check that the production configuration is safe to launch')]
class ProductionCheck extends Command
{
    /** @var list<array{string, string, string}> */
    private array $rows = [];

    private int $blocking = 0;

    public function handle(): int
    {
        $this->checkApplication();
        $this->checkSessionAndHttps();
        $this->checkDatabase();
        $this->checkServices();
        $this->checkLegal();

        $this->table(['Status', 'Check', 'Detail'], $this->rows);

        if ($this->blocking > 0) {
            $this->error("{$this->blocking} blocking item(s). Do not launch yet.");

            return self::FAILURE;
        }

        $this->info('All blocking checks passed.');

        return self::SUCCESS;
    }

    private function checkApplication(): void
    {
        $this->check(app()->isProduction(), 'APP_ENV is production', (string) config('app.env'));
        $this->check(! config('app.debug'), 'APP_DEBUG is off', config('app.debug') ? 'debug on: stack traces would leak' : 'off');
        $this->check(filled(config('app.key')), 'APP_KEY is set', filled(config('app.key')) ? 'set' : 'missing');
        $this->check(str_starts_with((string) config('app.url'), 'https://'), 'APP_URL uses HTTPS', (string) config('app.url'));
        $this->check((bool) config('belivya.billing.enforced'), 'Billing is enforced', config('belivya.billing.enforced') ? 'on' : 'off: clinics would use the system without paying');
    }

    private function checkSessionAndHttps(): void
    {
        $this->check((bool) config('session.secure'), 'Session cookie is secure (HTTPS only)', 'SESSION_SECURE_COOKIE');
        $this->check((bool) config('session.encrypt'), 'Session payload is encrypted', 'SESSION_ENCRYPT');
        $this->check(config('session.http_only') !== false, 'Session cookie is HttpOnly', 'session.http_only');
    }

    private function checkDatabase(): void
    {
        try {
            DB::connection()->select('select 1');
        } catch (Throwable $exception) {
            $this->check(false, 'Database reachable', $exception->getMessage());

            return;
        }

        $this->check(DB::getDriverName() === 'pgsql', 'Database is PostgreSQL', DB::getDriverName());

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $gist = DB::selectOne("select 1 as present from pg_extension where extname = 'btree_gist'");
        $this->check($gist !== null, 'btree_gist extension (double-booking constraint)', $gist !== null ? 'installed' : 'missing');

        $withoutRls = collect(DB::select("select tablename from pg_tables where schemaname = 'public' and rowsecurity = false"))->pluck('tablename');
        $this->check($withoutRls->isEmpty(), 'Row Level Security on every table', $withoutRls->isEmpty() ? 'all tables protected' : 'missing on: '.$withoutRls->implode(', '));

        $anonGrants = DB::selectOne("select count(*) as total from information_schema.role_table_grants where table_schema = 'public' and grantee in ('anon', 'authenticated')");
        $this->check((int) ($anonGrants->total ?? 0) === 0, 'No table grants to Supabase anon/authenticated roles', ((int) ($anonGrants->total ?? 0)).' grant(s)');

        try {
            $migrator = app(Migrator::class);
            $files = array_keys($migrator->getMigrationFiles([database_path('migrations'), ...$migrator->paths()]));
            $pending = collect(array_diff($files, $migrator->getRepository()->getRan()));
            $this->check($pending->isEmpty(), 'All migrations applied', $pending->isEmpty() ? 'up to date' : $pending->count().' pending');
        } catch (Throwable $exception) {
            $this->check(false, 'All migrations applied', $exception->getMessage());
        }
    }

    private function checkServices(): void
    {
        $this->check(! in_array(config('mail.default'), ['log', 'array'], true), 'Real mail transport', (string) config('mail.default'));
        $this->check(filled(config('belivya.mercadopago.access_token')), 'Mercado Pago access token', filled(config('belivya.mercadopago.access_token')) ? 'set' : 'MERCADOPAGO_ACCESS_TOKEN missing');
        $this->check(filled(config('belivya.mercadopago.webhook_secret')), 'Mercado Pago webhook secret', filled(config('belivya.mercadopago.webhook_secret')) ? 'set' : 'MERCADOPAGO_WEBHOOK_SECRET missing');
        $this->check(filled(config('services.cron.secret')), 'Cron secret (scheduler + queue trigger)', filled(config('services.cron.secret')) ? 'set' : 'CRON_SECRET missing');

        $serverless = (bool) config('app.serverless');
        $disk = (string) config('filesystems.public_images_disk');
        $this->check(! $serverless || $disk !== 'public', 'Image uploads on object storage', $serverless ? "disk: {$disk}" : "disk: {$disk} (not serverless)");
        $this->check(! $serverless || filled(config('livewire.temporary_file_upload.disk')), 'Temporary uploads on shared storage', (string) (config('livewire.temporary_file_upload.disk') ?? 'default'));

        $this->checkImageStorageReachable($disk);

        // The demo deployment legitimately has it on; the one with real
        // clinics must not (sign-up closed, emails only logged).
        $this->warn_(! config('belivya.demo.enabled'), 'Demo mode off (required for real clinics)', config('belivya.demo.enabled') ? 'BELIVYA_DEMO_MODE=true: only for the separate demo deployment' : 'off');
        $this->warn_(filled(config('belivya.sales.whatsapp')) && filled(config('belivya.sales.email')), 'Sales contacts (landing WhatsApp + demo requests)', 'SALES_WHATSAPP / SALES_EMAIL');
        $this->warn_(filled(config('services.whatsapp.app_secret')) && filled(config('services.whatsapp.webhook_verify_token')), 'WhatsApp webhook configured (optional)', 'WHATSAPP_APP_SECRET / WHATSAPP_WEBHOOK_VERIFY_TOKEN');
        $this->warn_(filled(config('services.error_tracking.dsn')), 'Error tracking DSN (recommended)', 'ERROR_TRACKING_DSN');
    }

    /**
     * Read-only probe: a missing bucket or wrong S3 keys would only show up
     * when the first clinic uploads a logo.
     */
    private function checkImageStorageReachable(string $disk): void
    {
        try {
            Storage::disk($disk)->exists('.belivya-production-check');
            $this->check(true, 'Image storage reachable', "disk: {$disk}");
        } catch (Throwable $exception) {
            $this->check(false, 'Image storage reachable', "disk: {$disk}: ".$exception->getMessage());
        }
    }

    private function checkLegal(): void
    {
        foreach (['company_name' => 'LEGAL_COMPANY_NAME', 'cnpj' => 'LEGAL_CNPJ', 'address' => 'LEGAL_ADDRESS', 'privacy_email' => 'LEGAL_PRIVACY_EMAIL', 'dpo_name' => 'LEGAL_DPO_NAME', 'jurisdiction_city' => 'LEGAL_JURISDICTION_CITY'] as $key => $env) {
            $this->check(filled(config("belivya.legal.{$key}")), "Legal data: {$env}", filled(config("belivya.legal.{$key}")) ? 'set' : 'missing (shown as pending on Terms/Privacy)');
        }
    }

    private function check(bool $ok, string $label, string $detail): void
    {
        $this->rows[] = [$ok ? 'PASS' : 'FAIL', $label, $detail];

        if (! $ok) {
            $this->blocking++;
        }
    }

    private function warn_(bool $ok, string $label, string $detail): void
    {
        $this->rows[] = [$ok ? 'PASS' : 'WARN', $label, $detail];
    }
}
