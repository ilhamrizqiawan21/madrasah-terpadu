<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\Feature;
use App\Enums\StudentStatus;
use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\CooperativeProduct;
use App\Models\CooperativeSale;
use App\Models\Enrollment;
use App\Models\ProductCategory;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Cooperative\CooperativeProductService;
use App\Services\Cooperative\CooperativeSaleService;
use App\Services\Features\FeatureFlags;
use App\Services\Reports\ReportExportService;
use App\Support\AppTimezone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Fasilitas > Produk Koperasi (master barang, seragam per ukuran, ATK) dan Penjualan Koperasi
 * (pengambilan barang oleh siswa, dibayar potong saldo atau dijadikan tagihan).
 */
class CooperativeController extends Controller
{
    /** Ukuran/satuan cepat seperti di aplikasi lama; tetap boleh diketik bebas. */
    private const SIZE_PRESETS = ['S', 'M', 'L', 'XL', 'XXL', 'Pcs', 'Pack'];

    public function __construct(
        private readonly CooperativeSaleService $sales,
        private readonly ReportExportService $exports,
        private readonly CooperativeProductService $products,
        private readonly FeatureFlags $features,
    ) {}

    public function products(Request $request): Response
    {
        $filters = $this->productFilters($request);
        $paginator = $this->productQuery($filters)->with(['unit:id,name', 'category:id,name'])
            ->orderBy('unit_id')->orderBy('product_category_id')->orderBy('name')->orderBy('size')->orderBy('id')
            ->paginate(50)->withQueryString();

        return Inertia::render('admin/cooperative/products', [
            'rows' => $this->rows($paginator, fn (CooperativeProduct $p): array => [
                'id' => $p->id, 'unit_name' => $p->unit->name, 'category_id' => $p->product_category_id,
                'category_name' => $p->category->name, 'name' => $p->name, 'size' => $p->size, 'price' => $p->price,
                'stock' => $p->stock, 'is_active' => $p->is_active,
            ]),
            'filters' => $filters,
            'unitOptions' => $this->unitOptions(),
            'categoryOptions' => array_values(ProductCategory::query()->with('unit:id,code')->where('module', 'cooperative')
                ->when($filters['unit'] !== null, fn (Builder $q) => $q->where('unit_id', $filters['unit']))
                ->orderBy('unit_id')->orderBy('name')->get()
                ->map(fn (ProductCategory $c): array => ['value' => (string) $c->id, 'label' => "{$c->name} ({$c->unit->code})"])->all()),
            'sizePresets' => self::SIZE_PRESETS,
        ]);
    }

    public function productsPdf(Request $request): HttpResponse
    {
        $filters = $this->productFilters($request);
        $items = $this->productQuery($filters)->with(['unit:id,code', 'category:id,name'])
            ->orderBy('unit_id')->orderBy('product_category_id')->orderBy('name')->orderBy('size')->get();

        $rows = array_values($items->map(fn (CooperativeProduct $p): array => [
            $p->name, $p->category->name, $p->size, $p->unit->code, $p->price, $p->stock, $p->is_active ? 'Dijual' : 'Disembunyikan',
        ])->all());

        return $this->exports->toPdfResponse(
            'daftar-barang-koperasi.pdf',
            'Daftar Barang Koperasi, Seragam & ATK',
            $items->count().' barang · total stok '.$items->sum('stock'),
            ['Nama barang', 'Kategori', 'Ukuran', 'Unit', 'Harga jual (Rp)', 'Sisa stok', 'Status'],
            $rows,
            'portrait',
        );
    }

    public function storeProduct(Request $request): RedirectResponse
    {
        $this->products->save(null, $this->productData($request, null), $this->actor($request));

        return $this->done('Barang ditambahkan.');
    }

    public function updateProduct(Request $request, CooperativeProduct $product): RedirectResponse
    {
        $this->products->save($product, $this->productData($request, $product), $this->actor($request));

        return $this->done('Barang diperbarui.');
    }

    /** Riwayat penjualan menyimpan salinan nama, ukuran & harga, jadi barang boleh dihapus. */
    public function destroyProduct(Request $request, CooperativeProduct $product): RedirectResponse
    {
        $this->products->delete($product, $this->actor($request));

        return $this->done('Barang dihapus.');
    }

    public function sales(Request $request): Response
    {
        $search = trim($request->string('search')->toString());
        $yearId = AcademicYear::query()->where('is_active', true)->value('id');

        $recent = CooperativeSale::query()
            ->with(['student:id,nis,name', 'unit:id,code', 'seller:id,name'])
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->whereLike('product_name', "%{$search}%")
                ->orWhereHas('student', fn (Builder $s) => $s->whereLike('name', "%{$search}%")->orWhereLike('nis', "%{$search}%"))))
            ->orderByDesc('sold_at')->orderByDesc('id')
            ->paginate(25)->withQueryString();
        $classes = $this->classesOf(array_map(fn (CooperativeSale $s): int => $s->student_id, $recent->items()), $yearId);

        return Inertia::render('admin/cooperative/sales', [
            'rows' => $this->rows($recent, fn (CooperativeSale $s): array => [
                'id' => $s->id,
                'sold_at' => $s->sold_at->timezone(AppTimezone::name())->toIso8601String(),
                'nis' => $s->student->nis, 'student_name' => $s->student->name,
                'classroom' => $classes[$s->student_id] ?? '-', 'unit_code' => $s->unit->code,
                'item' => trim("{$s->product_name} {$s->product_size}"), 'qty' => $s->qty, 'total' => $s->total,
                'payment_method' => $s->payment_method, 'payment_label' => CooperativeSale::METHODS[$s->payment_method] ?? $s->payment_method,
                'invoice_id' => $s->invoice_id, 'seller' => $s->seller->name,
                'cancelled' => $s->cancelled_at !== null, 'cancel_reason' => $s->cancel_reason,
            ]),
            'filters' => ['search' => $search],
            'unitOptions' => $this->unitOptions(),
            'classroomOptions' => $yearId === null ? [] : array_values(Classroom::query()->where('academic_year_id', $yearId)->where('is_active', true)
                ->orderBy('unit_id')->orderBy('grade')->orderBy('name')->get(['id', 'unit_id', 'name'])
                ->map(fn (Classroom $c): array => ['value' => (string) $c->id, 'label' => $c->name, 'unit_id' => $c->unit_id])->all()),
            'students' => $this->studentPicker($yearId),
            'products' => array_values(CooperativeProduct::query()->where('is_active', true)
                ->orderBy('name')->orderBy('size')->get(['id', 'unit_id', 'name', 'size', 'price', 'stock'])
                ->map(fn (CooperativeProduct $p): array => [
                    'id' => $p->id, 'unit_id' => $p->unit_id, 'label' => trim("{$p->name} {$p->size}"), 'price' => $p->price, 'stock' => $p->stock,
                ])->all()),
            'walletEnabled' => $this->walletEnabled(),
        ]);
    }

    public function storeSale(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'student_id' => ['required', 'integer', Rule::exists('students', 'id')],
            'cooperative_product_id' => ['required', 'integer', Rule::exists('cooperative_products', 'id')],
            'qty' => ['required', 'integer', 'min:1', 'max:100'],
            'payment_method' => ['required', Rule::in(array_keys(CooperativeSale::METHODS))],
        ], [], ['student_id' => 'siswa', 'cooperative_product_id' => 'barang', 'qty' => 'jumlah', 'payment_method' => 'jalur pembayaran']);

        if ($data['payment_method'] === CooperativeSale::METHOD_WALLET && ! $this->walletEnabled()) {
            throw ValidationException::withMessages(['payment_method' => 'Dompet siswa belum diaktifkan. Pilih "Jadi tagihan".']);
        }

        $sale = $this->sales->sell(
            $this->actor($request),
            Student::query()->findOrFail((int) $data['student_id']),
            CooperativeProduct::query()->findOrFail((int) $data['cooperative_product_id']),
            (int) $data['qty'],
            (string) $data['payment_method'],
        );

        return $this->done($sale->payment_method === CooperativeSale::METHOD_WALLET
            ? 'Transaksi tersimpan. Saldo siswa sudah dipotong.'
            : 'Transaksi tersimpan. Tagihan baru terbit dan bisa dibayar di Kasir Sekolah.');
    }

    public function cancelSale(Request $request, CooperativeSale $sale): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:200']], [], ['reason' => 'alasan pembatalan']);
        $this->sales->cancel($this->actor($request), $sale, (string) $data['reason']);

        return $this->done('Penjualan dibatalkan dan stok dikembalikan.');
    }

    /**
     * @return array{unit_id: int, product_category_id: int, name: string, size: string, price: int, stock: int, is_active: bool}
     */
    private function productData(Request $request, ?CooperativeProduct $product): array
    {
        $data = $request->validate([
            'product_category_id' => ['required', 'integer', Rule::exists('product_categories', 'id')->where('module', 'cooperative')],
            'name' => ['required', 'string', 'max:100'],
            'size' => ['required', 'string', 'max:30'],
            'price' => ['required', 'integer', 'min:100', 'max:10000000'],
            'stock' => ['required', 'integer', 'min:0', 'max:100000'],
            'is_active' => ['required', 'in:0,1'],
        ], [], ['product_category_id' => 'kategori', 'name' => 'nama barang', 'size' => 'ukuran/satuan', 'price' => 'harga jual', 'stock' => 'stok gudang', 'is_active' => 'status']);

        // Unit barang mengikuti unit kategorinya.
        $unitId = (int) ProductCategory::query()->whereKey((int) $data['product_category_id'])->value('unit_id');
        $name = trim((string) $data['name']);
        $size = trim((string) $data['size']);
        $duplicate = CooperativeProduct::query()->where('unit_id', $unitId)->where('name', $name)->where('size', $size)
            ->when($product !== null, fn (Builder $q) => $q->whereKeyNot($product->id))->exists();
        if ($duplicate) {
            throw ValidationException::withMessages(['size' => 'Barang dengan nama dan ukuran ini sudah ada di unit yang sama.']);
        }

        return [
            'unit_id' => $unitId, 'product_category_id' => (int) $data['product_category_id'], 'name' => $name, 'size' => $size,
            'price' => (int) $data['price'], 'stock' => (int) $data['stock'], 'is_active' => (string) $data['is_active'] === '1',
        ];
    }

    /**
     * @return array{search: string, unit: int|null, category: int|null}
     */
    private function productFilters(Request $request): array
    {
        return [
            'search' => trim($request->string('search')->toString()),
            'unit' => $request->integer('unit') ?: null,
            'category' => $request->integer('category') ?: null,
        ];
    }

    /**
     * @param  array{search: string, unit: int|null, category: int|null}  $f
     * @return Builder<CooperativeProduct>
     */
    private function productQuery(array $f): Builder
    {
        return CooperativeProduct::query()
            ->when($f['unit'] !== null, fn (Builder $q) => $q->where('unit_id', $f['unit']))
            ->when($f['category'] !== null, fn (Builder $q) => $q->where('product_category_id', $f['category']))
            ->when($f['search'] !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->whereLike('name', "%{$f['search']}%")->orWhereLike('size', "%{$f['search']}%")));
    }

    /**
     * Siswa aktif + rombel tahun aktif + saldo dompet, untuk dipilih di form penjualan.
     *
     * @return list<array{id: int, nis: string, name: string, unit_id: int, classroom_id: int|null, classroom: string|null, balance: int|null}>
     */
    private function studentPicker(?int $yearId): array
    {
        $students = Student::query()->where('status', StudentStatus::Active->value)
            ->orderBy('name')->orderBy('id')->get(['id', 'unit_id', 'nis', 'name']);
        $classes = $yearId === null ? collect() : Enrollment::query()->with('classroom:id,name')
            ->where('academic_year_id', $yearId)->whereIn('student_id', $students->pluck('id'))->get()->keyBy('student_id');
        $balances = Wallet::query()->whereIn('student_id', $students->pluck('id'))->pluck('balance', 'student_id');

        return array_values($students->map(function (Student $s) use ($classes, $balances): array {
            $enrollment = $classes->get($s->id);

            return [
                'id' => $s->id, 'nis' => $s->nis, 'name' => $s->name, 'unit_id' => $s->unit_id,
                'classroom_id' => $enrollment?->classroom_id, 'classroom' => $enrollment?->classroom->name,
                'balance' => $balances->has($s->id) ? (int) $balances->get($s->id) : null,
            ];
        })->all());
    }

    /**
     * @param  array<int>  $studentIds
     * @return array<int, string>
     */
    private function classesOf(array $studentIds, ?int $yearId): array
    {
        if ($studentIds === [] || $yearId === null) {
            return [];
        }

        return Enrollment::query()->with('classroom:id,name')->where('academic_year_id', $yearId)
            ->whereIn('student_id', array_unique($studentIds))->get()
            ->mapWithKeys(fn (Enrollment $e): array => [$e->student_id => $e->classroom->name])->all();
    }

    private function walletEnabled(): bool
    {
        return $this->features->enabled(Feature::Wallet);
    }

    /**
     * @template T of \Illuminate\Database\Eloquent\Model
     *
     * @param  LengthAwarePaginator<int, T>  $paginator
     * @param  callable(T): array<string, mixed>  $map
     * @return array{data: list<array<string, mixed>>, meta: array<string, int|null>}
     */
    private function rows(LengthAwarePaginator $paginator, callable $map): array
    {
        return [
            'data' => array_values(array_map($map, $paginator->items())),
            'meta' => [
                'current_page' => $paginator->currentPage(), 'last_page' => $paginator->lastPage(), 'per_page' => $paginator->perPage(),
                'total' => $paginator->total(), 'from' => $paginator->firstItem(), 'to' => $paginator->lastItem(),
            ],
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function unitOptions(): array
    {
        return array_values(Unit::query()->where('is_active', true)->orderBy('id')->get(['id', 'name'])
            ->map(fn (Unit $u): array => ['value' => (string) $u->id, 'label' => $u->name])->all());
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
