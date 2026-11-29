<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A commercial plan managed by the platform owner (phase 5). Not
 * tenant-owned: plans are the same for every clinic. Seeded from
 * config('belivya.billing.plans') the first time they are read.
 *
 * @property int $id
 * @property string $key
 * @property string $name
 * @property int $price_minor
 * @property int $setup_fee_minor
 * @property int|null $staff_limit
 * @property bool $whatsapp
 * @property array<int, string> $features stored as JSON; normalised to a list when read
 * @property bool $available
 * @property int $sort
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['key', 'name', 'price_minor', 'setup_fee_minor', 'staff_limit', 'whatsapp', 'features', 'available', 'sort'])]
class Plan extends Model
{
    /** Request-scoped cache key in the container (reset per request/test). */
    private const string CACHE_BINDING = 'belivya.plan-catalog';

    /**
     * All plans as arrays keyed by plan key, in display order.
     *
     * @return array<string, array{name: string, price_minor: int, setup_fee_minor: int, staff_limit: int|null, whatsapp: bool, features: list<string>, available: bool}>
     */
    public static function catalog(): array
    {
        if (app()->bound(self::CACHE_BINDING)) {
            /** @var array<string, array{name: string, price_minor: int, setup_fee_minor: int, staff_limit: int|null, whatsapp: bool, features: list<string>, available: bool}> */
            return app(self::CACHE_BINDING);
        }

        if (! self::query()->exists()) {
            self::seedDefaults();
        }

        $catalog = self::query()
            ->orderBy('sort')
            ->orderBy('id')
            ->get()
            ->mapWithKeys(fn (Plan $plan): array => [$plan->key => [
                'name' => $plan->name,
                'price_minor' => $plan->price_minor,
                'setup_fee_minor' => $plan->setup_fee_minor,
                'staff_limit' => $plan->staff_limit,
                'whatsapp' => $plan->whatsapp,
                'features' => array_values($plan->features),
                'available' => $plan->available,
            ]])
            ->all();

        app()->instance(self::CACHE_BINDING, $catalog);

        return $catalog;
    }

    /**
     * Plans currently offered for sale.
     *
     * @return array<string, array{name: string, price_minor: int, setup_fee_minor: int, staff_limit: int|null, whatsapp: bool, features: list<string>, available: bool}>
     */
    public static function forSale(): array
    {
        return array_filter(self::catalog(), fn (array $plan): bool => $plan['available']);
    }

    public static function flush(): void
    {
        app()->forgetInstance(self::CACHE_BINDING);
    }

    private static function seedDefaults(): void
    {
        $sort = 0;

        foreach ((array) config('belivya.billing.plans') as $key => $plan) {
            self::query()->firstOrCreate(['key' => $key], [
                'name' => $plan['name'],
                'price_minor' => (int) $plan['price_minor'],
                'setup_fee_minor' => (int) ($plan['setup_fee_minor'] ?? 0),
                'staff_limit' => $plan['staff_limit'] ?? null,
                'whatsapp' => (bool) ($plan['whatsapp'] ?? false),
                'features' => array_values($plan['features'] ?? []),
                'available' => (bool) ($plan['available'] ?? true),
                'sort' => $sort++,
            ]);
        }
    }

    protected static function booted(): void
    {
        static::saved(fn () => self::flush());
        static::deleted(fn () => self::flush());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price_minor' => 'integer',
            'setup_fee_minor' => 'integer',
            'staff_limit' => 'integer',
            'whatsapp' => 'boolean',
            'features' => 'array',
            'available' => 'boolean',
            'sort' => 'integer',
        ];
    }
}
