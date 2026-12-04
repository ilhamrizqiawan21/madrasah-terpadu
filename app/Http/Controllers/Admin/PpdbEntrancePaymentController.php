<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ppdb\ApproveLateEntrancePaymentRequest;
use App\Http\Requests\Ppdb\ReceiveEntrancePaymentRequest;
use App\Models\PpdbEntranceBill;
use App\Models\User;
use App\Services\Ppdb\PpdbEntrancePaymentService;
use Illuminate\Http\RedirectResponse;

final class PpdbEntrancePaymentController extends Controller
{
    public function pay(ReceiveEntrancePaymentRequest $request, PpdbEntranceBill $bill, PpdbEntrancePaymentService $payments): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $data = $request->validated();
        $payments->payCash($bill, (int) $data['cash_box_id'], $actor);

        return back()->with('success', 'Pelunasan uang pangkal tercatat.');
    }

    public function approveLate(ApproveLateEntrancePaymentRequest $request, PpdbEntranceBill $bill, PpdbEntrancePaymentService $payments): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $data = $request->validated();
        $payments->approveLate($bill, (string) $data['reason'], $actor);

        return back()->with('success', 'Persetujuan pembayaran setelah tenggat tercatat.');
    }
}
