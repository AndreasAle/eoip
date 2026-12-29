<?php

namespace App\Http\Controllers;

use App\Models;
use App\Support\Audit;
use App\Support\DataScope;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * CRUD generik master data dengan unique constraint, relational integrity
 * (FK restrict di database), pencarian, filter, dan pagination.
 */
class MasterDataController extends Controller
{
    private function entities(): array
    {
        $opt = fn ($table, $label = 'name') => \DB::table($table)->orderBy('code')->get(['id', 'code', $label.' as name'])->map(fn ($r) => ['value' => $r->id, 'label' => "$r->code — $r->name"]);

        return [
            'regions' => ['label' => 'Regional', 'model' => Models\Region::class, 'search' => ['code', 'name'], 'with' => [], 'count' => 'areas',
                'columns' => ['code' => 'Kode', 'name' => 'Nama', 'areas_count' => 'Jumlah area', 'is_active' => 'Aktif'],
                'fields' => ['code' => ['Kode', 'text', 'required|string|max:20|unique'], 'name' => ['Nama', 'text', 'required|string|max:120'], 'is_active' => ['Aktif', 'boolean', 'boolean']]],
            'areas' => ['label' => 'Area', 'model' => Models\Area::class, 'search' => ['code', 'name'], 'with' => ['region:id,code,name'], 'count' => 'stores', 'filter' => 'region_id',
                'columns' => ['code' => 'Kode', 'name' => 'Nama', 'region.name' => 'Regional', 'stores_count' => 'Jumlah toko', 'is_active' => 'Aktif'],
                'fields' => ['code' => ['Kode', 'text', 'required|string|max:20|unique'], 'name' => ['Nama', 'text', 'required|string|max:120'], 'region_id' => ['Regional', 'select', 'required|exists:regions,id', fn () => $opt('regions')], 'is_active' => ['Aktif', 'boolean', 'boolean']]],
            'stores' => ['label' => 'Toko', 'model' => Models\Store::class, 'search' => ['code', 'name', 'city'], 'with' => ['area:id,code,name'], 'count' => 'employees', 'filter' => 'area_id', 'scoped' => 'id',
                'columns' => ['code' => 'Kode', 'name' => 'Nama', 'city' => 'Kota', 'area.name' => 'Area', 'format' => 'Format', 'employees_count' => 'Karyawan', 'is_active' => 'Aktif'],
                'fields' => ['code' => ['Kode', 'text', 'required|string|max:20|unique'], 'name' => ['Nama', 'text', 'required|string|max:120'], 'area_id' => ['Area', 'select', 'required|exists:areas,id', fn () => $opt('areas')], 'city' => ['Kota', 'text', 'nullable|string|max:80'], 'format' => ['Format', 'select', 'required|in:besar,reguler,express', fn () => collect(['besar', 'reguler', 'express'])->map(fn ($v) => ['value' => $v, 'label' => ucfirst($v)])], 'floor_area_m2' => ['Luas (m²)', 'number', 'nullable|numeric|min:0'], 'opened_at' => ['Tanggal buka', 'date', 'nullable|date'], 'is_active' => ['Aktif', 'boolean', 'boolean']]],
            'departments' => ['label' => 'Departemen', 'model' => Models\Department::class, 'search' => ['code', 'name'], 'with' => [], 'count' => 'employees',
                'columns' => ['code' => 'Kode', 'name' => 'Nama', 'employees_count' => 'Karyawan'],
                'fields' => ['code' => ['Kode', 'text', 'required|string|max:20|unique'], 'name' => ['Nama', 'text', 'required|string|max:120']]],
            'employees' => ['label' => 'Karyawan', 'model' => Models\Employee::class, 'search' => ['code', 'name', 'position'], 'with' => ['store:id,code,name', 'department:id,name'], 'filter' => 'store_id', 'scoped' => 'store_id', 'perm' => 'masterdata.employees',
                'columns' => ['code' => 'NIK', 'name' => 'Nama', 'position' => 'Jabatan', 'store.code' => 'Toko', 'department.name' => 'Departemen', 'employment_type' => 'Status', 'is_active' => 'Aktif'],
                'fields' => ['code' => ['NIK', 'text', 'required|string|max:20|unique'], 'name' => ['Nama', 'text', 'required|string|max:120'], 'store_id' => ['Toko', 'select', 'required|exists:stores,id', fn () => $opt('stores')], 'department_id' => ['Departemen', 'select', 'required|exists:departments,id', fn () => $opt('departments')], 'position' => ['Jabatan', 'text', 'required|string|max:80'], 'employment_type' => ['Status kerja', 'select', 'required|in:tetap,kontrak', fn () => [['value' => 'tetap', 'label' => 'Tetap'], ['value' => 'kontrak', 'label' => 'Kontrak']]], 'joined_at' => ['Tanggal masuk', 'date', 'nullable|date'], 'is_active' => ['Aktif', 'boolean', 'boolean']]],
            'categories' => ['label' => 'Kategori produk', 'model' => Models\ProductCategory::class, 'search' => ['code', 'name'], 'with' => [], 'count' => 'products',
                'columns' => ['code' => 'Kode', 'name' => 'Nama', 'products_count' => 'Produk'],
                'fields' => ['code' => ['Kode', 'text', 'required|string|max:20|unique'], 'name' => ['Nama', 'text', 'required|string|max:120']]],
            'products' => ['label' => 'Produk', 'model' => Models\Product::class, 'search' => ['sku', 'name'], 'with' => ['category:id,name'], 'filter' => 'category_id', 'key' => 'sku',
                'columns' => ['sku' => 'SKU', 'name' => 'Nama', 'category.name' => 'Kategori', 'unit_price' => 'Harga', 'min_stock' => 'Stok min', 'max_stock' => 'Stok max', 'is_active' => 'Aktif'],
                'fields' => ['sku' => ['SKU', 'text', 'required|string|max:30|unique'], 'name' => ['Nama', 'text', 'required|string|max:160'], 'category_id' => ['Kategori', 'select', 'required|exists:product_categories,id', fn () => $opt('product_categories')], 'unit' => ['Satuan', 'text', 'required|string|max:10'], 'unit_price' => ['Harga satuan', 'number', 'required|numeric|min:0'], 'min_stock' => ['Stok minimum', 'number', 'required|integer|min:0'], 'max_stock' => ['Stok maksimum', 'number', 'required|integer|gte:min_stock'], 'is_active' => ['Aktif', 'boolean', 'boolean']]],
            'targets' => ['label' => 'Target operasional', 'model' => Models\SalesTarget::class, 'search' => ['period'], 'with' => ['store:id,code,name'], 'filter' => 'store_id', 'scoped' => 'store_id', 'perm' => 'imports.dataset.targets', 'order' => ['period', 'desc'],
                'columns' => ['store.code' => 'Toko', 'store.name' => 'Nama toko', 'period' => 'Periode', 'target_amount' => 'Target (Rp)'],
                'fields' => ['store_id' => ['Toko', 'select', 'required|exists:stores,id', fn () => $opt('stores')], 'period' => ['Periode (YYYY-MM)', 'month', ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/']], 'target_amount' => ['Target (Rp)', 'number', 'required|numeric|min:1']], 'unique' => ['store_id', 'period']],
            'kpis' => ['label' => 'Definisi KPI', 'model' => Models\KpiDefinition::class, 'search' => ['code', 'name'], 'with' => [],
                'columns' => ['code' => 'Kode', 'name' => 'Nama', 'formula' => 'Rumus', 'unit' => 'Satuan', 'source_table' => 'Sumber', 'owner_role' => 'Pemilik'],
                'fields' => ['code' => ['Kode', 'text', 'required|string|max:40|unique'], 'name' => ['Nama', 'text', 'required|string|max:120'], 'formula' => ['Rumus', 'textarea', 'required|string|max:500'], 'unit' => ['Satuan', 'text', 'required|string|max:20'], 'source_table' => ['Tabel sumber', 'text', 'required|string|max:120'], 'green_threshold' => ['Ambang hijau', 'number', 'nullable|numeric'], 'red_threshold' => ['Ambang merah', 'number', 'nullable|numeric'], 'owner_role' => ['Pemilik data (role)', 'text', 'nullable|string|max:40']]],
        ];
    }

    private function entity(string $key): array
    {
        return $this->entities()[$key] ?? abort(404);
    }

    public function index(Request $request, string $entity)
    {
        $this->authorize('masterdata.view');
        $e = $this->entity($entity);
        $q = $e['model']::query()->with($e['with']);
        if (! empty($e['count'])) {
            $q->withCount($e['count']);
        }
        if (! empty($e['scoped'])) {
            $allowed = DataScope::allowedFor($request->user());
            if ($allowed !== null) $q->whereIn($e['scoped'], $allowed ?: [0]);
        }
        if (($s = $request->string('q')->toString()) !== '') {
            $q->where(fn ($w) => array_map(fn ($c) => $w->orWhere($c, 'like', "%$s%"), $e['search']));
        }
        if (! empty($e['filter']) && $request->filled('filter')) {
            $q->where($e['filter'], $request->integer('filter'));
        }
        if ($entity === 'targets' && $request->filled('period')) {
            $q->where('period', $request->string('period'));
        }
        [$col, $dir] = $e['order'] ?? [$e['key'] ?? ($entity === 'targets' ? 'period' : 'code'), 'asc'];

        return Inertia::render('data/master', [
            'entity' => $entity,
            'entities' => collect($this->entities())->map(fn ($x, $k) => ['key' => $k, 'label' => $x['label']])->values(),
            'meta' => ['label' => $e['label'], 'columns' => $e['columns'], 'fields' => collect($e['fields'])->map(fn ($f, $k) => ['key' => $k, 'label' => $f[0], 'type' => $f[1], 'required' => str_contains(is_array($f[2]) ? implode('|', $f[2]) : $f[2], 'required'), 'options' => isset($f[3]) ? $f[3]() : null])->values(), 'filter' => $e['filter'] ?? null],
            'rows' => $q->orderBy($col, $dir)->paginate(20)->withQueryString(),
            'query' => $request->only(['q', 'filter', 'period']),
            'canManage' => $request->user()->can($e['perm'] ?? 'masterdata.manage') || $request->user()->can('masterdata.manage'),
        ]);
    }

    private function rules(array $e, ?int $id, string $table): array
    {
        $rules = [];
        foreach ($e['fields'] as $k => $f) {
            $r = is_array($f[2]) ? $f[2] : explode('|', $f[2]);
            $rules[$k] = array_map(fn ($x) => $x === 'unique' ? Rule::unique($table, $k)->ignore($id) : $x, $r);
        }
        if (! empty($e['unique'])) {
            [$a, $b] = $e['unique'];
            $rules[$a][] = Rule::unique($table, $a)->where(fn ($q) => $q->where($b, request($b)))->ignore($id);
        }

        return $rules;
    }

    public function store(Request $request, string $entity)
    {
        return $this->save($request, $entity, null);
    }

    public function update(Request $request, string $entity, int $id)
    {
        return $this->save($request, $entity, $id);
    }

    private function save(Request $request, string $entity, ?int $id)
    {
        $e = $this->entity($entity);
        abort_unless($request->user()->can($e['perm'] ?? 'masterdata.manage') || $request->user()->can('masterdata.manage'), 403);
        $model = $id ? $e['model']::findOrFail($id) : new $e['model'];
        $data = $request->validate($this->rules($e, $id, $model->getTable()), [], collect($e['fields'])->map(fn ($f) => $f[0])->all());
        if (! empty($e['scoped']) && isset($data[$e['scoped']])) {
            abort_unless((new DataScope($request->user()))->canAccessStore((int) $data[$e['scoped']]), 403);
        }
        $before = $id ? $model->only(array_keys($data)) : null;
        $model->fill($data)->save();
        Audit::log('data', $id ? "$entity.update" : "$entity.create", ($id ? 'Mengubah ' : 'Menambah ').strtolower($e['label']).' '.($model->code ?? $model->sku ?? $model->id), $model, $id ? ['before' => $before, 'after' => $model->only(array_keys($data))] : $data);

        return back()->with('success', $e['label'].' tersimpan');
    }

    public function destroy(Request $request, string $entity, int $id)
    {
        $e = $this->entity($entity);
        abort_unless($request->user()->can($e['perm'] ?? 'masterdata.manage') || $request->user()->can('masterdata.manage'), 403);
        $model = $e['model']::findOrFail($id);
        try {
            $model->delete();
        } catch (QueryException) {
            return back()->with('error', $e['label'].' tidak dapat dihapus karena masih dipakai data lain. Nonaktifkan saja.');
        }
        Audit::log('data', "$entity.delete", 'Menghapus '.strtolower($e['label']).' '.($model->code ?? $model->sku ?? $model->id), $model, $model->toArray());

        return back()->with('success', $e['label'].' dihapus');
    }
}
