<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentOrderPurpose;
use App\Enums\PaymentOrderStatus;
use App\Enums\Role;
use App\Enums\StudentStatus;
use App\Exceptions\Payments\MidtransException;
use App\Models\Guardian;
use App\Models\Invoice;
use App\Models\PaymentOrder;
use App\Models\PaymentOrderItem;
use App\Models\PpdbApplicant;
use App\Models\PpdbEntranceBill;
use App\Models\Student;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Ppdb\PpdbEntrancePaymentService;
use App\Services\Ppdb\PpdbPortalService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Membuat order Midtrans Snap untuk wali (T-702, PAYMENTS §3).
 *
 * Nominal selalu dihitung dari database; browser hanya mengirim id tagihan atau nominal top-up.
 * Status order setelah dibuat hanya diubah oleh webhook (MidtransNotificationProcessor).
 */
final class PaymentOrderService
{
    private const int ITEM_NAME_MAX = 50;

    public function __construct(
        private readonly MidtransClient $midtrans,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  list<int>  $invoiceIds
     *
     * @throws ModelNotFoundException bila wali tidak terhubung ke siswa atau tagihan bukan milik siswa itu.
     */
    public function createForInvoices(Guardian $guardian, Student $student, array $invoiceIds): PaymentOrder
    {
        $this->assertGuardianOwnsStudent($guardian, $student);

        $invoiceIds = array_values(array_unique(array_map(intval(...), $invoiceIds)));
        sort($invoiceIds);

        if ($invoiceIds === []) {
            throw ValidationException::withMessages(['invoice_ids' => 'Pilih minimal satu tagihan untuk dibayar.']);
        }

        $order = DB::transaction(function () use ($guardian, $student, $invoiceIds): PaymentOrder {
            // Kunci baris tagihan agar dua wali yang membayar bersamaan tidak membuat dua order untuk tagihan yang sama.
            $invoices = Invoice::query()
                ->whereIn('id', $invoiceIds)
                ->where('student_id', $student->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($invoices->count() !== count($invoiceIds)) {
                throw (new ModelNotFoundException)->setModel(Invoice::class, $invoiceIds);
            }

            foreach ($invoices as $invoice) {
                if ($invoice->status !== InvoiceStatus::Unpaid || $invoice->remaining() <= 0) {
                    throw ValidationException::withMessages([
                        'invoice_ids' => "Tagihan {$invoice->description} tidak dapat dibayar online. Tagihan yang sudah dicicil dilunasi di kasir sekolah.",
                    ]);
                }
            }

            $busy = PaymentOrderItem::query()
                ->whereIn('invoice_id', $invoiceIds)
                ->whereHas('order', static fn ($query) => $query
                    ->where('status', PaymentOrderStatus::Pending->value)
                    ->where('expires_at', '>', now()))
                ->exists();

            if ($busy) {
                throw ValidationException::withMessages([
                    'invoice_ids' => 'Sebagian tagihan sedang menunggu pembayaran di order lain. Selesaikan atau tunggu order itu kedaluwarsa.',
                ]);
            }

            $order = $this->newOrder(
                purpose: PaymentOrderPurpose::Invoices,
                grossAmount: (int) $invoices->sum(static fn (Invoice $invoice): int => $invoice->remaining()),
                guardian: $guardian,
                student: $student,
            );

            foreach ($invoices as $invoice) {
                PaymentOrderItem::query()->create([
                    'payment_order_id' => $order->id,
                    'invoice_id' => $invoice->id,
                    'description' => Str::limit($invoice->description, 100, ''),
                    'amount' => $invoice->remaining(),
                ]);
            }

            $this->audit->record('payment_order.created', $order, null, [
                'order_id' => $order->order_id,
                'purpose' => $order->purpose->value,
                'student_id' => $student->id,
                'gross_amount' => $order->gross_amount,
                'invoice_ids' => $invoiceIds,
            ]);

            return $order;
        });

        return $this->requestSnapToken($order, $guardian);
    }

    public function createForTopUp(Guardian $guardian, Student $student, int $amount): PaymentOrder
    {
        $this->assertGuardianOwnsStudent($guardian, $student);

        $min = (int) config('sekolah.wallet.min_top_up', 10_000);
        $max = (int) config('sekolah.wallet.max_top_up', 1_000_000);

        if ($amount < $min || $amount > $max) {
            throw ValidationException::withMessages([
                'amount' => 'Nominal isi saldo harus antara Rp '.number_format($min, 0, ',', '.').' dan Rp '.number_format($max, 0, ',', '.').'.',
            ]);
        }

        if ($student->status !== StudentStatus::Active) {
            throw ValidationException::withMessages(['amount' => 'Saldo kantin hanya dapat diisi untuk siswa aktif.']);
        }

        $order = DB::transaction(function () use ($guardian, $student, $amount): PaymentOrder {
            $order = $this->newOrder(
                purpose: PaymentOrderPurpose::WalletTopup,
                grossAmount: $amount,
                guardian: $guardian,
                student: $student,
            );

            PaymentOrderItem::query()->create([
                'payment_order_id' => $order->id,
                'invoice_id' => null,
                'description' => Str::limit('Isi saldo kantin '.($student->nickname ?? $student->name), 100, ''),
                'amount' => $amount,
            ]);

            $this->audit->record('payment_order.created', $order, null, [
                'order_id' => $order->order_id,
                'purpose' => $order->purpose->value,
                'student_id' => $student->id,
                'gross_amount' => $amount,
            ]);

            return $order;
        });

        return $this->requestSnapToken($order, $guardian);
    }

    /**
     * Membuat atau memakai ulang order Midtrans Snap untuk biaya formulir PPDB (ADR-041).
     * Nominal selalu diambil dari ppdb_waves.form_fee di database.
     */
    public function createForPpdb(PpdbApplicant $applicant): PaymentOrder
    {
        $order = DB::transaction(function () use ($applicant): PaymentOrder {
            $locked = PpdbApplicant::query()->with('wave')->whereKey($applicant->id)->lockForUpdate()->firstOrFail();
            $locked->assertNotDisqualified();
            $locked->assertNotExpired();

            if ($locked->wave->form_fee <= 0) {
                throw ValidationException::withMessages([
                    'ppdb' => 'Gelombang ini tidak memiliki biaya formulir.',
                ]);
            }

            if ($locked->status !== PpdbApplicant::REGISTERED) {
                throw ValidationException::withMessages([
                    'ppdb' => 'Biaya formulir pendaftar ini sudah lunas.',
                ]);
            }

            // Satu order pending aktif per pendaftar (pakai ulang agar tidak menggandakan tagihan Snap).
            $existing = PaymentOrder::query()
                ->where('ppdb_applicant_id', $locked->id)
                ->where('purpose', PaymentOrderPurpose::PpdbFee->value)
                ->where('status', PaymentOrderStatus::Pending->value)
                ->where('expires_at', '>', now())
                ->whereNotNull('snap_token')
                ->orderByDesc('id')
                ->first();

            if ($existing instanceof PaymentOrder && $existing->gross_amount === $locked->wave->form_fee) {
                return $existing;
            }

            $order = $this->newOrder(
                purpose: PaymentOrderPurpose::PpdbFee,
                grossAmount: $locked->wave->form_fee,
                ppdbApplicant: $locked,
            );

            PaymentOrderItem::query()->create([
                'payment_order_id' => $order->id,
                'invoice_id' => null,
                'description' => Str::limit("Biaya formulir PPDB {$locked->wave->name}", 100, ''),
                'amount' => $locked->wave->form_fee,
            ]);

            $this->audit->record('payment_order.created', $order, null, [
                'order_id' => $order->order_id,
                'purpose' => $order->purpose->value,
                'ppdb_applicant_id' => $locked->id,
                'gross_amount' => $order->gross_amount,
            ]);

            return $order;
        });

        if ($order->snap_token !== null) {
            return $order;
        }

        return $this->requestSnapToken($order);
    }

    public function createForPpdbEntrance(PpdbEntranceBill $bill, User $actor): PaymentOrder
    {
        [$order, $created] = app(PpdbEntrancePaymentService::class)->withLockedBill($bill, function (PpdbEntranceBill $locked, PpdbApplicant $applicant) use ($actor): array {
            app(PpdbPortalService::class)->assertCanAccessApplicant($applicant, $actor);
            app(PpdbEntrancePaymentService::class)->assertPayable($locked, $applicant);
            if ($locked->paid_at !== null) {
                throw ValidationException::withMessages(['ppdb' => 'Uang pangkal sudah lunas.']);
            }
            if (PaymentOrder::query()->where('ppdb_entrance_bill_id', $locked->id)->where('purpose', PaymentOrderPurpose::PpdbEntranceFee->value)->where('status', PaymentOrderStatus::Paid->value)->exists()) {
                throw ValidationException::withMessages(['ppdb' => 'Dana sudah terkonfirmasi. Selesaikan rekonsiliasi sebelum membuat pembayaran baru.']);
            }
            // Tanpa kunci order: pemroses webhook sudah memegang order sebelum mengambil kunci bill.
            $existing = PaymentOrder::query()->where('ppdb_entrance_bill_id', $locked->id)
                ->where('purpose', PaymentOrderPurpose::PpdbEntranceFee->value)
                ->where('status', PaymentOrderStatus::Pending->value)->where('expires_at', '>', now())->orderByDesc('id')->first();
            if ($existing !== null) {
                if ($existing->snap_token === null || $existing->gross_amount !== $locked->amount) {
                    throw ValidationException::withMessages(['ppdb' => 'Order sedang disiapkan atau perlu diperiksa. Coba lagi setelah proses selesai.']);
                }

                return [$existing, false];
            }
            $order = $this->newOrder(PaymentOrderPurpose::PpdbEntranceFee, $locked->amount, ppdbApplicant: $applicant);
            $order->forceFill(['ppdb_entrance_bill_id' => $locked->id])->save();
            foreach ($locked->lines() as $line) {
                PaymentOrderItem::query()->create([
                    'payment_order_id' => $order->id,
                    'invoice_id' => null,
                    'description' => Str::limit($line['label'].' PPDB '.$applicant->wave->name, 100, ''),
                    'amount' => $line['amount'],
                ]);
            }
            $this->audit->record('payment_order.created', $order, null, ['order_id' => $order->order_id, 'purpose' => $order->purpose->value, 'ppdb_entrance_bill_id' => $locked->id, 'gross_amount' => $locked->amount], $actor->id);

            return [$order, true];
        });

        $finishUrl = $actor->hasRole(Role::Guardian->value) ? route('guardian.ppdb.payment.finish', $order) : route('student.portal.payment.finish', $order);

        return $created ? $this->requestSnapToken($order, finishUrl: $finishUrl) : $order;
    }

    /**
     * Menyusun body Snap dari order yang tersimpan (PAYMENTS §3 langkah 4).
     *
     * @return array<string, mixed>
     */
    public function snapPayload(PaymentOrder $order, ?Guardian $guardian = null): array
    {
        $order->loadMissing('items');

        $items = $order->items
            ->sortBy('id')
            ->map(static fn (PaymentOrderItem $item): array => [
                'id' => match (true) {
                    $item->invoice_id !== null => "invoice-{$item->invoice_id}",
                    $order->purpose === PaymentOrderPurpose::PpdbFee => "ppdb-{$order->ppdb_applicant_id}",
                    $order->purpose === PaymentOrderPurpose::PpdbEntranceFee => "ppdb-entrance-{$order->ppdb_entrance_bill_id}-{$item->id}",
                    default => 'wallet-topup',
                },
                'price' => $item->amount,
                'quantity' => 1,
                'name' => Str::limit($item->description, self::ITEM_NAME_MAX, ''),
            ])
            ->values()
            ->all();

        $hours = (int) config('sekolah.payments.order_expiry_hours', 24);
        $customerLastName = null;

        if (in_array($order->purpose, [PaymentOrderPurpose::PpdbFee, PaymentOrderPurpose::PpdbEntranceFee], true)) {
            $order->loadMissing('ppdbApplicant');
            $applicant = $order->ppdbApplicant;
            $customerName = $applicant !== null
                ? (match ($applicant->guardian_type) {
                    'mother' => $applicant->mother_name,
                    'other' => $applicant->guardian_name,
                    default => $applicant->father_name,
                } ?: $applicant->name)
                : 'Pendaftar PPDB';
            $customerPhone = $applicant !== null
                ? (($applicant->guardian_type === 'other' ? $applicant->guardian_phone : $applicant->parent_phone)
                    ?? $applicant->parent_phone
                    ?? $applicant->guardian_phone
                    ?? '')
                : '';
            $finishUrl = $order->purpose === PaymentOrderPurpose::PpdbFee ? route('site.ppdb.check') : route('student.portal.payment.finish', $order);
        } else {
            // Nama siswa (bukan wali) agar bendahara langsung tahu siswa mana yang membayar dari
            // email Midtrans, seperti aplikasi lama. Nomor telepon tetap milik wali.
            $order->loadMissing('student:id,name,nis');
            $guardian ??= $order->guardian;
            $customerName = $order->student->name ?? $guardian->name ?? 'Wali Murid';
            $customerLastName = filled($order->student?->nis) ? "({$order->student->nis})" : null;
            $customerPhone = $guardian->phone ?? '';
            $finishUrl = route('guardian.payments.finish', $order);
        }

        return [
            'transaction_details' => [
                'order_id' => $order->order_id,
                'gross_amount' => $order->gross_amount,
            ],
            'item_details' => $items,
            'customer_details' => array_filter([
                'first_name' => Str::limit($customerName, 50, ''),
                'last_name' => $customerLastName !== null ? Str::limit($customerLastName, 50, '') : null,
                'phone' => $customerPhone,
            ], static fn (?string $value): bool => $value !== null),
            'enabled_payments' => array_values((array) config('sekolah.payments.enabled_payments', [])),
            'expiry' => ['unit' => 'hours', 'duration' => $hours],
            'callbacks' => [
                'finish' => $finishUrl,
            ],
        ];
    }

    private function newOrder(
        PaymentOrderPurpose $purpose,
        int $grossAmount,
        ?Guardian $guardian = null,
        ?Student $student = null,
        ?PpdbApplicant $ppdbApplicant = null,
    ): PaymentOrder {
        $this->assertSingleOwner($purpose, $guardian, $student, $ppdbApplicant);

        if ($grossAmount <= 0) {
            throw ValidationException::withMessages(['invoice_ids' => 'Tidak ada sisa tagihan yang perlu dibayar.']);
        }

        return PaymentOrder::query()->create([
            'order_id' => $purpose->orderPrefix().Str::ulid()->toBase32(),
            'purpose' => $purpose,
            'student_id' => $student?->id,
            'guardian_id' => $guardian?->id,
            'ppdb_applicant_id' => $ppdbApplicant?->id,
            'gross_amount' => $grossAmount,
            'status' => PaymentOrderStatus::Pending,
            'expires_at' => now()->addHours((int) config('sekolah.payments.order_expiry_hours', 24)),
        ]);
    }

    private function assertSingleOwner(
        PaymentOrderPurpose $purpose,
        ?Guardian $guardian,
        ?Student $student,
        ?PpdbApplicant $ppdbApplicant,
    ): void {
        $valid = match ($purpose) {
            PaymentOrderPurpose::PpdbFee, PaymentOrderPurpose::PpdbEntranceFee => $ppdbApplicant !== null && $student === null && $guardian === null,
            PaymentOrderPurpose::Invoices, PaymentOrderPurpose::WalletTopup => $student !== null && $guardian !== null && $ppdbApplicant === null,
        };

        if (! $valid) {
            throw new InvalidArgumentException("Pemilik order tidak sesuai untuk tujuan {$purpose->value}.");
        }
    }

    /**
     * Dipanggil setelah transaksi DB selesai: panggilan HTTP tidak boleh menahan kunci baris tagihan.
     */
    private function requestSnapToken(PaymentOrder $order, ?Guardian $guardian = null, ?string $finishUrl = null): PaymentOrder
    {
        try {
            $payload = $this->snapPayload($order, $guardian);
            if ($finishUrl !== null) {
                $payload['callbacks'] = ['finish' => $finishUrl];
            }
            $snap = $this->midtrans->createSnapTransaction($payload);
        } catch (MidtransException $e) {
            // Order gagal membebaskan tagihan untuk dicoba lagi; status ini bukan hasil pembayaran.
            DB::transaction(function () use ($order): void {
                $locked = PaymentOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
                if ($locked->status === PaymentOrderStatus::Pending && $locked->snap_token === null) {
                    $locked->forceFill(['status' => PaymentOrderStatus::Failed])->save();
                    $this->audit->record('payment_order.snap_failed', $locked, null, ['order_id' => $locked->order_id]);
                }
            });
            Log::warning('Snap Midtrans gagal dibuat.', ['order_id' => $order->order_id, 'error' => $e->getMessage()]);

            // Kunci galat mengikuti form pemanggil: portal tagihan membaca `payment`, form isi saldo `amount`, PPDB `ppdb`.
            $field = match ($order->purpose) {
                PaymentOrderPurpose::WalletTopup => 'amount',
                PaymentOrderPurpose::PpdbFee, PaymentOrderPurpose::PpdbEntranceFee => 'ppdb',
                default => 'payment',
            };

            throw ValidationException::withMessages([
                $field => 'Gagal menghubungi layanan pembayaran. Silakan coba lagi beberapa saat lagi.',
            ]);
        }

        $order->forceFill([
            'snap_token' => $snap['token'],
            'snap_redirect_url' => $snap['redirect_url'],
        ])->save();

        return $order;
    }

    private function assertGuardianOwnsStudent(Guardian $guardian, Student $student): void
    {
        if (! $guardian->students()->whereKey($student->id)->exists()) {
            throw (new ModelNotFoundException)->setModel(Student::class, [$student->id]);
        }
    }
}
