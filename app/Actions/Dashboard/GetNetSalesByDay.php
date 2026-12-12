<?php

declare(strict_types=1);

namespace App\Actions\Dashboard;

use App\Enums\WalletTransactionDirection;
use App\Enums\WalletTransactionType;
use App\Models\Order;
use App\Models\WalletTransaction;
use App\Support\LedgerMoney;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class GetNetSalesByDay
{
    /** @return array<string, string> Signed decimal totals keyed by the local movement day. */
    public function handle(CarbonInterface $start, CarbonInterface $end): array
    {
        $ledger = DB::table('wallet_transactions as tx')
            ->join('wallets', 'wallets.id', '=', 'tx.wallet_id')
            ->where('wallets.currency', config('billing.currency', 'USD'))
            ->where('tx.status', WalletTransaction::STATUS_POSTED);

        $purchaseDate = 'COALESCE(tx.posted_at, orders.paid_at, tx.created_at)';
        $purchases = (clone $ledger)
            ->join('orders', 'orders.id', '=', 'tx.reference_id')
            ->where('tx.reference_type', Order::class)
            ->whereColumn('orders.user_id', 'wallets.user_id')
            ->whereColumn('orders.currency', 'wallets.currency')
            ->where('tx.type', WalletTransactionType::Purchase->value)
            ->where('tx.direction', WalletTransactionDirection::Debit->value)
            ->whereBetween(DB::raw($purchaseDate), [$start, $end])
            ->selectRaw("DATE($purchaseDate) AS movement_day, SUM(tx.amount) AS total")
            ->groupByRaw("DATE($purchaseDate)")
            ->get();

        $net = $purchases->mapWithKeys(fn ($row) => [
            (string) $row->movement_day => LedgerMoney::normalize((string) $row->total),
        ])->all();

        // The approval action writes an ISO date with an offset. Bound candidates
        // by its date prefix, then convert to the report timezone before bucketing.
        $approvalFrom = $start->copy()->subDays(2)->toDateString();
        $approvalUntil = $end->copy()->addDays(3)->toDateString();
        $refunds = (clone $ledger)
            ->where('tx.type', WalletTransactionType::Refund->value)
            ->where('tx.direction', WalletTransactionDirection::Credit->value)
            ->where(fn ($query) => $query
                ->whereBetween('tx.posted_at', [$start, $end])
                ->orWhere(fn ($approved) => $approved
                    ->where('tx.meta->approved_at', '>=', $approvalFrom)
                    ->where('tx.meta->approved_at', '<', $approvalUntil)))
            ->select('tx.id', 'tx.amount', 'tx.posted_at', 'tx.meta')
            ->lazyById(500, 'tx.id', 'id');

        foreach ($refunds as $refund) {
            $meta = json_decode($refund->meta ?? '{}', true);
            $approvedAt = $meta['approved_at'] ?? null;
            // Legacy approvals lacked posted_at; some backfilled timestamps are
            // request dates. Explicit, valid approval evidence is more reliable.
            $when = $this->approvalDate($approvedAt, $start)
                ?? ($refund->posted_at ? Carbon::parse($refund->posted_at, $start->getTimezone()) : null);

            if ($when === null || $when->lt($start) || $when->gt($end)) {
                continue;
            }

            $day = $when->toDateString();
            $net[$day] = LedgerMoney::sub($net[$day] ?? LedgerMoney::ZERO, (string) $refund->amount);
        }

        return $net;
    }

    private function approvalDate(mixed $value, CarbonInterface $reportStart): ?Carbon
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}:\d{2}/', $value)) {
            return null;
        }

        try {
            return Carbon::parse($value, $reportStart->getTimezone())->setTimezone($reportStart->getTimezone());
        } catch (\InvalidArgumentException) {
            return null;
        }
    }
}
