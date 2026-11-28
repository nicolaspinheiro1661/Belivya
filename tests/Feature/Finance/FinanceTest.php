<?php

use App\Data\CurrentTenant;
use App\Enums\PaymentMethod;
use App\Enums\TeamRole;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\Customer;
use App\Models\FinancialTransaction;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Livewire\Livewire;

/**
 * Finance module (Belivya): income/expense registration with Brazilian
 * amounts, indicators counting only paid transactions, mark-as-paid,
 * deletion, CSV export, owner/admin-only access and tenant isolation.
 */
beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->admin = User::factory()->create();
    $this->staffUser = User::factory()->create();

    $this->team = Team::factory()->create(['timezone' => 'America/Sao_Paulo', 'currency' => 'BRL']);
    $this->team->members()->attach($this->owner, ['role' => TeamRole::Owner->value]);
    $this->team->members()->attach($this->admin, ['role' => TeamRole::Admin->value]);
    $this->team->members()->attach($this->staffUser, ['role' => TeamRole::Staff->value]);

    $this->travelTo(now()->setDate(2026, 11, 15)->setTime(12, 0));

    app(CurrentTenant::class)->set($this->team);
});

/**
 * Create a record that belongs to another clinic: the tenant guard refuses
 * cross-tenant creates while a context is active, so it is lifted briefly.
 *
 * @template T
 *
 * @param  callable(): T  $create
 * @return T
 */
function financeForeign(callable $create): mixed
{
    $tenant = app(CurrentTenant::class)->get();
    app(CurrentTenant::class)->clear();

    try {
        return $create();
    } finally {
        app(CurrentTenant::class)->set($tenant);
    }
}

test('owners and admins can open finance, staff-role members cannot', function () {
    $this->actingAs($this->owner)->get(route('finance.index', ['current_team' => $this->team->slug]))->assertOk();
    $this->actingAs($this->admin)->get(route('finance.index', ['current_team' => $this->team->slug]))->assertOk();
    $this->actingAs($this->staffUser)->get(route('finance.index', ['current_team' => $this->team->slug]))->assertForbidden();
});

test('an owner registers income with a Brazilian formatted amount and a linked client', function () {
    $customer = Customer::factory()->create(['team_id' => $this->team->id, 'name' => 'Flávia Nunes']);

    $this->actingAs($this->owner);

    Livewire::test('pages::finance.index', ['current_team' => $this->team])
        ->call('openCreateForm', 'income')
        ->set('description', 'Limpeza de pele')
        ->set('category', 'Procedure')
        ->set('amount', '1.250,50')
        ->set('occurredOn', '2026-11-10')
        ->set('paymentMethod', 'pix')
        ->set('customerSearch', 'Flávia')
        ->call('selectCustomer', $customer->id)
        ->call('saveTransaction')
        ->assertHasNoErrors();

    expect(FinancialTransaction::query()->firstOrFail())
        ->type->toBe(TransactionType::Income)
        ->status->toBe(TransactionStatus::Paid)
        ->amount_minor->toBe(125050)
        ->payment_method->toBe(PaymentMethod::Pix)
        ->customer_id->toBe($customer->id)
        ->created_by->toBe($this->owner->id)
        ->team_id->toBe($this->team->id);
});

test('amounts must be valid and greater than zero', function (string $amount) {
    $this->actingAs($this->owner);

    Livewire::test('pages::finance.index', ['current_team' => $this->team])
        ->call('openCreateForm', 'expense')
        ->set('description', 'Aluguel')
        ->set('category', 'Rent')
        ->set('amount', $amount)
        ->set('occurredOn', '2026-11-10')
        ->call('saveTransaction')
        ->assertHasErrors('amount');

    expect(FinancialTransaction::query()->count())->toBe(0);
})->with(['zero' => '0', 'negative' => '-10', 'text' => 'abc', 'empty' => '']);

test('required fields are validated', function () {
    $this->actingAs($this->owner);

    Livewire::test('pages::finance.index', ['current_team' => $this->team])
        ->call('openCreateForm', 'income')
        ->set('occurredOn', 'not-a-date')
        ->call('saveTransaction')
        ->assertHasErrors(['description', 'category', 'amount', 'occurredOn']);
});

test('indicators count only paid transactions of the selected month', function () {
    FinancialTransaction::factory()->create(['team_id' => $this->team->id, 'amount_minor' => 30000, 'occurred_on' => '2026-11-03']);
    FinancialTransaction::factory()->create(['team_id' => $this->team->id, 'amount_minor' => 10000, 'occurred_on' => '2026-11-20']);
    FinancialTransaction::factory()->pending()->create(['team_id' => $this->team->id, 'amount_minor' => 5000, 'occurred_on' => '2026-11-21']);
    FinancialTransaction::factory()->expense()->create(['team_id' => $this->team->id, 'amount_minor' => 12000, 'occurred_on' => '2026-11-05']);
    FinancialTransaction::factory()->expense()->pending()->create(['team_id' => $this->team->id, 'amount_minor' => 7000, 'occurred_on' => '2026-11-25']);
    // Other month and other clinic never count.
    FinancialTransaction::factory()->create(['team_id' => $this->team->id, 'amount_minor' => 99900, 'occurred_on' => '2026-10-31']);
    financeForeign(fn () => FinancialTransaction::factory()->create(['team_id' => Team::factory()->create()->id, 'amount_minor' => 88800, 'occurred_on' => '2026-11-10']));

    $this->actingAs($this->owner);

    $component = Livewire::test('pages::finance.index', ['current_team' => $this->team])
        ->assertSet('month', '2026-11');

    expect($component->get('indicators'))->toBe([
        'income' => 40000,
        'expense' => 12000,
        'balance' => 28000,
        'receivable' => 5000,
        'payable' => 7000,
        'averageTicket' => 20000,
        'incomeCount' => 2,
    ]);

    $chart = $component->get('monthlyChart');

    expect($chart)->toHaveCount(6)
        ->and($chart[5]['income'])->toBe(40000)
        ->and($chart[5]['expense'])->toBe(12000)
        ->and($chart[4]['income'])->toBe(99900);
});

test('a pending transaction can be marked as paid and deleted', function () {
    $transaction = FinancialTransaction::factory()->pending()->create(['team_id' => $this->team->id, 'occurred_on' => '2026-11-10']);

    $this->actingAs($this->owner);

    Livewire::test('pages::finance.index', ['current_team' => $this->team])
        ->call('markAsPaid', $transaction->id)
        ->assertHasNoErrors();

    expect($transaction->fresh()->status)->toBe(TransactionStatus::Paid);

    Livewire::test('pages::finance.index', ['current_team' => $this->team])
        ->call('confirmDelete', $transaction->id)
        ->call('deleteTransaction');

    expect(FinancialTransaction::query()->count())->toBe(0);
});

test('an existing transaction can be edited', function () {
    $transaction = FinancialTransaction::factory()->create(['team_id' => $this->team->id, 'amount_minor' => 10000, 'occurred_on' => '2026-11-10']);

    $this->actingAs($this->admin);

    Livewire::test('pages::finance.index', ['current_team' => $this->team])
        ->call('editTransaction', $transaction->id)
        ->assertSet('amount', '100,00')
        ->set('amount', '180,00')
        ->set('status', 'pending')
        ->call('saveTransaction')
        ->assertHasNoErrors();

    expect($transaction->fresh())->amount_minor->toBe(18000)->status->toBe(TransactionStatus::Pending);
});

test('another clinic\'s transaction cannot be touched', function () {
    $foreign = financeForeign(fn () => FinancialTransaction::factory()->create(['team_id' => Team::factory()->create()->id]));

    $this->actingAs($this->owner);

    $component = fn () => Livewire::test('pages::finance.index', ['current_team' => $this->team]);

    expect(fn () => $component()->call('editTransaction', $foreign->id))->toThrow(ModelNotFoundException::class)
        ->and(fn () => $component()->call('markAsPaid', $foreign->id))->toThrow(ModelNotFoundException::class)
        ->and(fn () => $component()->call('confirmDelete', $foreign->id))->toThrow(ModelNotFoundException::class);
});

test('the CSV export contains the period, neutralises formulas and is owner/admin only', function () {
    FinancialTransaction::factory()->create([
        'team_id' => $this->team->id, 'description' => '=HYPERLINK("http://evil")', 'amount_minor' => 15050, 'occurred_on' => '2026-11-10',
    ]);
    FinancialTransaction::factory()->create(['team_id' => $this->team->id, 'description' => 'Out of range', 'occurred_on' => '2026-12-01']);

    $url = route('finance.export', ['current_team' => $this->team->slug, 'from' => '2026-11-01', 'until' => '2026-11-30']);

    $response = $this->actingAs($this->owner)->get($url);
    $response->assertOk();

    $csv = $response->streamedContent();

    expect($csv)->toContain("'=HYPERLINK")
        ->toContain('150,50')
        ->toContain('10/11/2026')
        ->not->toContain('Out of range');

    $this->actingAs($this->staffUser)->get($url)->assertForbidden();
});

test('the export rejects an invalid period', function () {
    $this->actingAs($this->owner)
        ->get(route('finance.export', ['current_team' => $this->team->slug, 'from' => '2026-11-30', 'until' => '2026-11-01']))
        ->assertSessionHasErrors('until');
});
