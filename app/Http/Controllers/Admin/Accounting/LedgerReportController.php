<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\Accounting;

use App\Http\Controllers\Controller;
use App\Models\LedgerAccount;
use App\Services\Accounting\LedgerReportService;
use App\Support\AppTimezone;
use App\Support\TableExport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Akuntansi > Laporan Akuntansi (neraca saldo + buku besar), Penghasilan Komprehensif (dulu Laba Rugi), dan Neraca (ADR-037).
 */
class LedgerReportController extends Controller
{
    public function __construct(private readonly LedgerReportService $reports) {}

    public function trialBalance(Request $request): Response|HttpResponse
    {
        [$unitId, $from, $to] = $this->scope($request);
        $accountId = $request->integer('account') ?: null;
        $data = $this->reports->compute($unitId, $from, $to, $accountId);

        $lines = [];
        $totals = ['open_d' => 0, 'open_k' => 0, 'debit' => 0, 'credit' => 0, 'close_d' => 0, 'close_k' => 0];
        foreach ($data['accounts'] as $a) {
            $r = $data['rows'][$a->id];
            if ($r === ['open' => 0, 'debit' => 0, 'credit' => 0] && ! $a->is_active) {
                continue;
            }
            $close = $r['open'] + $r['debit'] - $r['credit'];
            $line = [
                'id' => $a->id, 'code' => $a->code, 'name' => $a->name, 'type' => $a->type,
                'open_d' => max($r['open'], 0), 'open_k' => max(-$r['open'], 0), 'debit' => $r['debit'], 'credit' => $r['credit'],
                'close_d' => max($close, 0), 'close_k' => max(-$close, 0),
            ];
            foreach ($totals as $k => $_) {
                $totals[$k] += $line[$k];
            }
            $lines[] = $line;
        }

        $account = $accountId !== null ? collect($data['accounts'])->firstWhere('id', $accountId) : null;
        $ledger = null;
        if ($account instanceof LedgerAccount) {
            $balance = $data['rows'][$account->id]['open'];
            $ledgerRows = [];
            foreach ($data['detail'] as $d) {
                $balance += $d['debit'] - $d['credit'];
                $ledgerRows[] = $d + ['balance' => $account->isDebitNormal() ? $balance : -$balance];
            }
            $ledger = [
                'account' => $account->label(),
                'opening' => $account->isDebitNormal() ? $data['rows'][$account->id]['open'] : -$data['rows'][$account->id]['open'],
                'rows' => $ledgerRows,
            ];
        }

        $unitName = CashAccountController::unitLabel($unitId);
        $subtitle = sprintf('%s · Periode %s s.d. %s', $unitName, CarbonImmutable::parse($from)->format('d/m/Y'), CarbonImmutable::parse($to)->format('d/m/Y'));
        if ($export = TableExport::respond(
            $request, 'Neraca Saldo', $subtitle,
            ['Kode', 'Akun', 'Saldo awal (D)', 'Saldo awal (K)', 'Mutasi (D)', 'Mutasi (K)', 'Saldo akhir (D)', 'Saldo akhir (K)'],
            fn (): array => array_map(static fn (array $l): array => [$l['code'], $l['name'], $l['open_d'], $l['open_k'], $l['debit'], $l['credit'], $l['close_d'], $l['close_k']], $lines),
            'landscape', [], static fn (): array => ['', 'Total', $totals['open_d'], $totals['open_k'], $totals['debit'], $totals['credit'], $totals['close_d'], $totals['close_k']],
        )) {
            return $export;
        }

        return Inertia::render('admin/accounting/ledger-report', [
            'filters' => ['unit' => $unitId, 'from' => $from, 'to' => $to, 'account' => $accountId],
            'unitOptions' => CashAccountController::unitOptions(),
            'accountOptions' => array_map(fn (LedgerAccount $a): array => ['value' => (string) $a->id, 'label' => $a->label()], $data['accounts']),
            'lines' => $lines,
            'totals' => $totals,
            'ledger' => $ledger,
        ]);
    }

    public function profitLoss(Request $request): Response|HttpResponse
    {
        [$unitId, $from, $to] = $this->scope($request);
        $report = $this->reports->profitLoss($unitId, $from, $to);

        $unitName = CashAccountController::unitLabel($unitId);
        $subtitle = sprintf('%s · Periode %s s.d. %s', $unitName, CarbonImmutable::parse($from)->format('d/m/Y'), CarbonImmutable::parse($to)->format('d/m/Y'));
        if ($export = TableExport::respond(
            $request, 'Laporan Penghasilan Komprehensif', $subtitle, ['Kelompok', 'Kode', 'Akun', 'Jumlah'],
            fn (): array => [
                ...array_map(static fn (array $l): array => ['Pendapatan', $l['code'], $l['name'], $l['amount']], $report['income']),
                ['Pendapatan', '', 'Total pendapatan', $report['total_income']],
                ...array_map(static fn (array $l): array => ['Beban', $l['code'], $l['name'], $l['amount']], $report['expense']),
                ['Beban', '', 'Total beban', $report['total_expense']],
            ],
            'portrait', [], static fn (): array => ['', '', $report['net'] >= 0 ? 'Laba bersih' : 'Rugi bersih', $report['net']],
        )) {
            return $export;
        }

        return Inertia::render('admin/accounting/profit-loss', [
            'filters' => ['unit' => $unitId, 'from' => $from, 'to' => $to],
            'unitOptions' => CashAccountController::unitOptions(),
            'report' => $report,
        ]);
    }

    public function balanceSheet(Request $request): Response|HttpResponse
    {
        $unitId = $request->integer('unit') ?: (int) (CashAccountController::unitOptions()[0]['value'] ?? 0);
        $asOf = $request->date('as_of')?->toDateString() ?? CarbonImmutable::now(AppTimezone::name())->toDateString();
        $report = $this->reports->balanceSheet($unitId, $asOf);

        $unitName = CashAccountController::unitLabel($unitId);
        if ($export = TableExport::respond(
            $request, 'Neraca', "{$unitName} · Posisi per ".CarbonImmutable::parse($asOf)->format('d/m/Y'), ['Kelompok', 'Kode', 'Akun', 'Saldo'],
            fn (): array => [
                ...array_map(static fn (array $l): array => ['Aset', $l['code'], $l['name'], $l['amount']], $report['assets']),
                ['Aset', '', 'Total aset', $report['total_assets']],
                ...array_map(static fn (array $l): array => ['Kewajiban', $l['code'], $l['name'], $l['amount']], $report['liabilities']),
                ['Kewajiban', '', 'Total kewajiban', $report['total_liabilities']],
                ...array_map(static fn (array $l): array => ['Ekuitas', $l['code'], $l['name'], $l['amount']], $report['equity']),
                ['Ekuitas', '', 'Laba (rugi) berjalan', $report['earnings']],
                ['Ekuitas', '', 'Total ekuitas', $report['total_equity']],
            ],
            'portrait',
        )) {
            return $export;
        }

        return Inertia::render('admin/accounting/balance-sheet', [
            'filters' => ['unit' => $unitId, 'as_of' => $asOf],
            'unitOptions' => CashAccountController::unitOptions(),
            'report' => $report,
        ]);
    }

    /**
     * @return array{0: int, 1: string, 2: string}
     */
    private function scope(Request $request): array
    {
        $unitId = $request->integer('unit') ?: (int) (CashAccountController::unitOptions()[0]['value'] ?? 0);
        $now = CarbonImmutable::now(AppTimezone::name());
        $from = $request->date('from')?->toDateString() ?? $now->startOfYear()->toDateString();
        $to = $request->date('to')?->toDateString() ?? $now->toDateString();
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        return [$unitId, $from, $to];
    }
}
