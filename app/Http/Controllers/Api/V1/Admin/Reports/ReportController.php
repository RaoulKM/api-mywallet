<?php

namespace App\Http\Controllers\Api\V1\Admin\Reports;

use App\Http\Controllers\Controller;
use App\Models\Refund;
use App\Models\SavingsAccount;
use App\Models\SavingsTransaction;
use App\Models\Transfer;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class ReportController extends Controller
{
    /** Rapport mensuel : ?month=2026-11&format=json|pdf|csv */
    public function monthly(Request $request)
    {
        $f = $request->validate(['month' => 'required|date_format:Y-m', 'format' => 'nullable|in:json,pdf,csv']);
        $start = Carbon::createFromFormat('Y-m', $f['month'])->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $report = $this->build($start, $end);
        $format = $f['format'] ?? 'json';

        if ($format === 'pdf') {
            return Pdf::loadView('documents.monthly-report', ['r' => $report, 'start' => $start])
                ->setPaper('a4')->download("report-mywallet-{$f['month']}.pdf");
        }
        if ($format === 'csv') {
            return response()->streamDownload(function () use ($report) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, ['Indicateur', 'Valeur'], ';');
                foreach (\Illuminate\Support\Arr::dot($report) as $k => $v) {
                    fputcsv($out, [$k, is_scalar($v) || $v === null ? $v : json_encode($v)], ';');
                }
                fclose($out);
            }, "report-mywallet-{$f['month']}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return response()->json($report);
    }

    /** Export CSV des listes du back-office : users | transfers | savings | withdrawals | refunds */
    public function export(Request $request, string $type)
    {
        $f = $request->validate(['from' => 'nullable|date', 'to' => 'nullable|date']);
        [$query, $columns] = match ($type) {
            'users' => [User::query(), ['uuid', 'first_name', 'last_name', 'phone', 'email', 'status', 'created_at']],
            'transfers' => [Transfer::query(), ['reference', 'sender_msisdn', 'recipient_msisdn', 'amount', 'fee', 'currency', 'status', 'disbursement_attempts', 'created_at', 'completed_at']],
            'savings' => [SavingsAccount::query(), ['uuid', 'user_id', 'name', 'type', 'balance', 'goal_amount', 'unlock_date', 'status', 'created_at']],
            'withdrawals' => [SavingsTransaction::where('type', 'withdrawal'), ['reference', 'user_id', 'msisdn', 'amount', 'currency', 'status', 'created_at', 'completed_at']],
            'refunds' => [Refund::query(), ['reference', 'transfer_id', 'msisdn', 'amount', 'currency', 'status', 'attempts', 'created_at', 'completed_at']],
            default => abort(404),
        };
        $query->when($f['from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', $v))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->where('created_at', '<=', Carbon::parse($v)->endOfDay()));

        return response()->streamDownload(function () use ($query, $columns) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $columns, ';');
            $query->orderBy('id')->chunk(500, function ($rows) use ($out, $columns) {
                foreach ($rows as $row) {
                    fputcsv($out, array_map(fn ($c) => (string) $row->getRawOriginal($c), $columns), ';');
                }
            });
            fclose($out);
        }, "mywallet-$type-".now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function build(Carbon $start, Carbon $end): array
    {
        $in = fn ($q) => $q->whereBetween('created_at', [$start, $end]);
        $transfers = Transfer::query()->tap($in);
        $savingsTx = SavingsTransaction::query()->tap($in);

        return [
            'period' => ['from' => $start->toDateString(), 'to' => $end->toDateString()],
            'currency' => config('mywallet.currency'),
            'users' => [
                'new' => User::query()->tap($in)->count(),
                'total_end_of_period' => User::where('created_at', '<=', $end)->count(),
            ],
            'transfers' => [
                'count' => (clone $transfers)->count(),
                'successful' => (clone $transfers)->where('status', Transfer::SUCCESSFUL)->count(),
                'failed_or_expired' => (clone $transfers)->whereIn('status', [Transfer::FAILED, Transfer::EXPIRED])->count(),
                'refunded' => (clone $transfers)->where('status', Transfer::REFUNDED)->count(),
                'volume' => (float) (clone $transfers)->where('status', Transfer::SUCCESSFUL)->sum('amount'),
                'fees' => (float) (clone $transfers)->where('status', Transfer::SUCCESSFUL)->sum('fee'),
            ],
            'savings' => [
                'new_accounts' => SavingsAccount::query()->tap($in)->count(),
                'deposits_count' => (clone $savingsTx)->where('type', 'deposit')->where('status', 'successful')->count(),
                'deposits_volume' => (float) (clone $savingsTx)->where('type', 'deposit')->where('status', 'successful')->sum('amount'),
                'withdrawals_count' => (clone $savingsTx)->where('type', 'withdrawal')->where('status', 'successful')->count(),
                'withdrawals_volume' => (float) (clone $savingsTx)->where('type', 'withdrawal')->where('status', 'successful')->sum('amount'),
                'outstanding_balance_now' => (float) SavingsAccount::where('status', 'active')->sum('balance'),
            ],
            'refunds' => [
                'count' => Refund::query()->tap($in)->count(),
                'successful' => Refund::query()->tap($in)->where('status', 'successful')->count(),
                'failed' => Refund::query()->tap($in)->where('status', 'failed')->count(),
                'volume' => (float) Refund::query()->tap($in)->where('status', 'successful')->sum('amount'),
            ],
        ];
    }
}
