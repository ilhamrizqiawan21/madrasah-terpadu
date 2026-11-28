<?php

declare(strict_types=1);

namespace App\Services\Helpdesk;

use App\Models\HelpdeskTicket;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\AppTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Penulis tunggal tiket pengaduan dan tanggapannya.
 */
final class HelpdeskService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * @param  array{unit_id?: int|null, category: string, priority: string, subject: string, description: string}  $data
     */
    public function create(array $data, User $actor): HelpdeskTicket
    {
        return DB::transaction(function () use ($data, $actor): HelpdeskTicket {
            $dateCode = CarbonImmutable::now(AppTimezone::name())->format('Ymd');
            $code = 'TKT-'.$dateCode.'-'.Str::upper(Str::random(4));

            $ticket = HelpdeskTicket::query()->create([
                'unit_id' => $data['unit_id'] ?? null,
                'ticket_code' => $code,
                'reporter_user_id' => $actor->id,
                'category' => $data['category'],
                'priority' => $data['priority'],
                'subject' => trim($data['subject']),
                'description' => trim($data['description']),
                'status' => 'open',
            ]);

            $this->auditLogger->record(
                action: 'created',
                subject: $ticket,
                after: ['ticket_code' => $ticket->ticket_code, 'category' => $ticket->category],
                userId: $actor->id,
            );

            return $ticket;
        });
    }

    /**
     * @param  array{status: string, response: string}  $data
     */
    public function respond(HelpdeskTicket $ticket, array $data, User $actor): HelpdeskTicket
    {
        return DB::transaction(function () use ($ticket, $data, $actor): HelpdeskTicket {
            $locked = HelpdeskTicket::query()->whereKey($ticket->id)->lockForUpdate()->firstOrFail();
            $beforeStatus = $locked->status;

            $locked->forceFill([
                'status' => $data['status'],
                'response' => trim($data['response']),
                'responded_by' => $actor->id,
                'responded_at' => CarbonImmutable::now(),
            ])->save();

            $this->auditLogger->record(
                action: 'responded',
                subject: $locked,
                before: ['status' => $beforeStatus],
                after: ['status' => $locked->status],
                userId: $actor->id,
            );

            return $locked;
        });
    }
}
