<?php

use App\Data\CurrentTenant;
use App\Enums\TeamRole;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Staff;
use App\Models\Team;
use App\Models\User;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * Phase 4 security review, as executable checks: every clinic route is
 * closed to guests and non-members, owner/admin-only areas reject the
 * staff role, the database denies the Supabase API roles (RLS), sensitive
 * notes are encrypted at rest, response headers are hardened, the cron
 * trigger requires its secret and the launch gate fails on unsafe config.
 */
beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->staffUser = User::factory()->create();
    $this->outsider = User::factory()->create();

    $this->team = Team::factory()->create();
    $this->team->members()->attach($this->owner, ['role' => TeamRole::Owner->value]);
    $this->team->members()->attach($this->staffUser, ['role' => TeamRole::Staff->value]);

    $otherTeam = Team::factory()->create();
    $otherTeam->members()->attach($this->outsider, ['role' => TeamRole::Owner->value]);
});

/**
 * Every GET route of the clinic area ({current_team}/...).
 *
 * @return list<string>
 */
function tenantGetRoutes(): array
{
    return collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $route): bool => in_array('GET', $route->methods(), true) && str_starts_with($route->uri(), '{current_team}/'))
        ->map(fn (RoutingRoute $route): string => $route->uri())
        ->values()
        ->all();
}

function fillTenantUri(string $uri, Team $team): string
{
    return '/'.str_replace(['{current_team}', '{customer}', '{staff}'], [$team->slug, '1', '1'], $uri);
}

test('every clinic page requires login', function () {
    expect(tenantGetRoutes())->not->toBeEmpty();

    foreach (tenantGetRoutes() as $uri) {
        $this->get(fillTenantUri($uri, $this->team))->assertRedirect(route('login'));
    }
});

test('members of another clinic get a 404 on every clinic page', function () {
    foreach (tenantGetRoutes() as $uri) {
        $this->actingAs($this->outsider)
            ->get(fillTenantUri($uri, $this->team))
            ->assertNotFound();
    }
});

test('owner/admin-only areas reject the staff role', function (string $route) {
    $this->actingAs($this->staffUser)
        ->get(route($route, ['current_team' => $this->team->slug]))
        ->assertForbidden();
})->with(['finance.index', 'clinic.settings', 'privacy.requests', 'billing.index']);

test('every table has Row Level Security and no grants to the Supabase API roles', function () {
    $withoutRls = collect(DB::select("select tablename from pg_tables where schemaname = 'public' and rowsecurity = false"))->pluck('tablename');

    expect($withoutRls->all())->toBe([]);

    $grants = DB::selectOne("select count(*) as total from information_schema.role_table_grants where table_schema = 'public' and grantee in ('anon', 'authenticated')");

    expect((int) $grants->total)->toBe(0);
})->skip(fn () => DB::getDriverName() !== 'pgsql', 'PostgreSQL only');

test('client and appointment notes are encrypted at rest', function () {
    app(CurrentTenant::class)->set($this->team);

    $customer = Customer::factory()->create(['team_id' => $this->team->id, 'notes' => 'Alergia a látex']);
    $appointment = Appointment::factory()->create([
        'team_id' => $this->team->id,
        'customer_id' => $customer->id,
        'staff_id' => Staff::factory()->create(['team_id' => $this->team->id])->id,
        'service_id' => Service::factory()->create(['team_id' => $this->team->id])->id,
        'notes' => 'Gestante',
    ]);

    expect(DB::table('customers')->where('id', $customer->id)->value('notes'))->not->toContain('látex')
        ->and(DB::table('appointments')->where('id', $appointment->id)->value('notes'))->not->toContain('Gestante')
        ->and($customer->fresh()->notes)->toBe('Alergia a látex')
        ->and($appointment->fresh()->notes)->toBe('Gestante');
});

test('responses carry hardened security headers', function () {
    $response = $this->get('/');

    $response->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Permissions-Policy');

    expect($response->headers->get('Content-Security-Policy'))
        ->toContain("frame-ancestors 'none'")
        ->toContain("object-src 'none'")
        ->and($response->headers->has('Strict-Transport-Security'))->toBeFalse();
});

test('the CSP allows images from the configured object storage only', function () {
    config([
        'filesystems.public_images_disk' => 's3',
        'filesystems.disks.s3.url' => 'https://abc.supabase.co/storage/v1/object/public/belivya',
    ]);

    expect($this->get('/')->headers->get('Content-Security-Policy'))
        ->toContain("img-src 'self' data: https://abc.supabase.co;");
});

test('HSTS is sent on HTTPS in production', function () {
    app()->detectEnvironment(fn () => 'production');

    $response = $this->get('https://localhost/');

    expect($response->headers->get('Strict-Transport-Security'))->toBe('max-age=31536000; includeSubDomains')
        ->and($response->headers->get('Content-Security-Policy'))->toContain('upgrade-insecure-requests');

    app()->detectEnvironment(fn () => 'testing');
});

test('the cron trigger requires the secret', function () {
    config(['services.cron.secret' => 'a-long-random-cron-secret-value']);

    $this->get('/internal/cron')->assertUnauthorized();
    $this->get('/internal/cron', ['Authorization' => 'Bearer wrong'])->assertUnauthorized();
    $this->get('/internal/cron', ['Authorization' => 'Bearer a-long-random-cron-secret-value'])->assertOk()->assertJson(['schedule' => 0, 'queue' => 0]);

    config(['services.cron.secret' => null]);
    $this->get('/internal/cron', ['Authorization' => 'Bearer '])->assertUnauthorized();
});

test('the launch gate fails while the configuration is unsafe', function () {
    config(['app.debug' => true, 'belivya.mercadopago.access_token' => null]);

    expect(Artisan::call('belivya:production-check'))->toBe(1)
        ->and(Artisan::output())->toContain('APP_DEBUG is off')->toContain('Do not launch yet');
});

test('the launch gate fails when the image storage cannot be reached and flags demo mode', function () {
    config(['belivya.demo.enabled' => true, 'filesystems.public_images_disk' => 'unreachable']);

    $broken = Mockery::mock(Filesystem::class);
    $broken->shouldReceive('exists')->andThrow(new RuntimeException('NoSuchBucket'));
    Storage::shouldReceive('disk')->with('unreachable')->andReturn($broken);

    expect(Artisan::call('belivya:production-check'))->toBe(1);

    $output = Artisan::output();

    expect($output)->toMatch('/FAIL\s*\|\s*Image storage reachable.*NoSuchBucket/')
        ->toMatch('/WARN\s*\|\s*Demo mode off/');
});
