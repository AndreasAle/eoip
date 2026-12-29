<?php

namespace App\Support;

use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;

/**
 * Menentukan toko mana yang boleh dilihat user (berdasarkan role + penempatan)
 * dan menggabungkannya dengan filter yang dipilih di layar. Semua query operasional
 * wajib melewati kelas ini, sehingga batas akses diterapkan di backend.
 */
class DataScope
{
    /** @var array<int>|null null = tanpa batas */
    public ?array $allowedStoreIds;

    public ?int $regionId = null;

    public ?int $areaId = null;

    public ?int $storeId = null;

    public string $from;

    public string $to;

    public function __construct(public User $user, array $filters = [])
    {
        $this->allowedStoreIds = self::allowedFor($user);
        $this->regionId = ! empty($filters['region_id']) ? (int) $filters['region_id'] : null;
        $this->areaId = ! empty($filters['area_id']) ? (int) $filters['area_id'] : null;
        $this->storeId = ! empty($filters['store_id']) ? (int) $filters['store_id'] : null;
        $latest = cache()->remember('eoip.latest_sales_date', 60, fn () => \DB::table('sales_daily')->max('sales_date')) ?? now()->toDateString();
        $this->to = $filters['to'] ?? $latest;
        $this->from = $filters['from'] ?? date('Y-m-d', strtotime($this->to.' -29 days'));
        if ($this->from > $this->to) {
            [$this->from, $this->to] = [$this->to, $this->from];
        }
    }

    public static function fromRequest(Request $request): self
    {
        return new self($request->user(), $request->only(['region_id', 'area_id', 'store_id', 'from', 'to']));
    }

    /** @return array<int>|null */
    public static function allowedFor(User $user): ?array
    {
        $scope = config('eoip.roles.'.$user->role.'.scope', 'store');

        return match ($scope) {
            'all' => null,
            'region' => Store::whereHas('area', fn ($q) => $q->where('region_id', $user->region_id))->pluck('id')->all(),
            'area' => Store::where('area_id', $user->area_id)->pluck('id')->all(),
            default => $user->store_id ? [$user->store_id] : [],
        };
    }

    /** Toko efektif = izin ∩ filter. @return array<int>|null */
    public function storeIds(): ?array
    {
        $ids = $this->allowedStoreIds;
        if ($this->regionId || $this->areaId || $this->storeId) {
            $q = Store::query();
            if ($this->storeId) {
                $q->where('id', $this->storeId);
            } elseif ($this->areaId) {
                $q->where('area_id', $this->areaId);
            } else {
                $q->whereHas('area', fn ($a) => $a->where('region_id', $this->regionId));
            }
            $filtered = $q->pluck('id')->all();
            $ids = $ids === null ? $filtered : array_values(array_intersect($ids, $filtered));
        }

        return $ids;
    }

    public function canAccessStore(int $storeId): bool
    {
        return $this->allowedStoreIds === null || in_array($storeId, $this->allowedStoreIds, true);
    }

    public function apply(EloquentBuilder|QueryBuilder $q, string $column = 'store_id'): EloquentBuilder|QueryBuilder
    {
        $ids = $this->storeIds();
        if ($ids !== null) {
            $q->whereIn($column, $ids ?: [0]);
        }

        return $q;
    }

    /** Membatasi dengan izin saja (tanpa filter layar). */
    public function applyAllowed(EloquentBuilder|QueryBuilder $q, string $column = 'store_id'): EloquentBuilder|QueryBuilder
    {
        if ($this->allowedStoreIds !== null) {
            $q->whereIn($column, $this->allowedStoreIds ?: [0]);
        }

        return $q;
    }

    public function filters(): array
    {
        return ['region_id' => $this->regionId, 'area_id' => $this->areaId, 'store_id' => $this->storeId, 'from' => $this->from, 'to' => $this->to];
    }
}
