<?php

namespace App\Http\Controllers\Api\V1\History;

use App\Http\Controllers\Controller;
use App\Models\SavingsTransaction;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** Historique unifié : dépôts, retraits, transferts envoyés et reçus. */
class HistoryController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'type' => 'nullable|in:deposit,withdrawal,transfer_out,transfer_in',
            'status' => 'nullable|string',
            'from' => 'nullable|date',
            'to' => 'nullable|date',
            'q' => 'nullable|string|max:100',
            'per_page' => 'nullable|integer|between:1,100',
            'page' => 'nullable|integer|min:1',
        ]);
        $all = $this->items($request->user(), $filters);
        $perPage = (int) ($filters['per_page'] ?? 20);
        $page = (int) ($filters['page'] ?? 1);

        return response()->json([
            'data' => $all->forPage($page, $perPage)->values(),
            'meta' => ['total' => $all->count(), 'page' => $page, 'per_page' => $perPage],
            'summary' => $this->monthSummary($request->user()),
        ]);
    }

    /** Résumé du mois en cours (cartes de l'historique web) : entrées, sorties, nombre d'opérations, frais. */
    private function monthSummary(User $user): array
    {
        $month = $this->items($user, ['from' => now()->startOfMonth()->toDateString()]);
        $ok = $month->where('status', 'successful');
        $in = $ok->whereIn('type', ['deposit', 'transfer_in'])->sum('amount');
        $out = $ok->whereIn('type', ['withdrawal', 'transfer_out'])->sum('amount');

        return [
            'month' => now()->startOfMonth()->toDateString(),
            'in' => (float) $in,
            'out' => (float) $out,
            'count' => $month->count(),
            'fees' => (float) $ok->where('type', 'transfer_out')->sum('fee'),
        ];
    }

    public function items(User $user, array $f, ?int $limit = null): Collection
    {
        $range = function ($q) use ($f) {
            if (! empty($f['from'])) {
                $q->where('created_at', '>=', $f['from']);
            }
            if (! empty($f['to'])) {
                $q->where('created_at', '<=', \Carbon\Carbon::parse($f['to'])->endOfDay());
            }
        };
        $type = $f['type'] ?? null;
        $items = collect();

        if (! $type || in_array($type, ['deposit', 'withdrawal'])) {
            $q = SavingsTransaction::with('savingsAccount:id,name')->where('user_id', $user->id)->tap($range);
            if ($type) {
                $q->where('type', $type);
            }
            $limit && $q->latest()->limit($limit);
            $items = $items->merge($q->get()->map(fn ($t) => [
                'reference' => $t->reference,
                'type' => $t->type,
                'label' => __('documents.history_'.$t->type, ['name' => $t->savingsAccount?->name]),
                'amount' => (float) $t->amount,
                'direction' => $t->type === 'deposit' ? 'out' : 'in', // sens vu depuis le compte MoMo
                'fee' => (float) $t->fee,
                'currency' => $t->currency,
                'status' => $t->status,
                'status_label' => __('statuses.transaction.'.$t->status),
                'created_at' => $t->created_at,
                'completed_at' => $t->completed_at,
            ]));
        }
        if (! $type || $type === 'transfer_out') {
            $q = Transfer::where('sender_id', $user->id)->tap($range);
            $limit && $q->latest()->limit($limit);
            $items = $items->merge($q->get()->map(fn ($t) => $this->transferItem($t, 'transfer_out')));
        }
        if (! $type || $type === 'transfer_in') {
            $q = Transfer::where('recipient_id', $user->id)->where('status', Transfer::SUCCESSFUL)->tap($range);
            $limit && $q->latest()->limit($limit);
            $items = $items->merge($q->get()->map(fn ($t) => $this->transferItem($t, 'transfer_in')));
        }

        if (! empty($f['status'])) {
            $items = $items->where('status', $f['status']);
        }
        if (! empty($f['q'])) {
            // Recherche simple (libellé, référence, montant), indépendante de la base de données.
            $needle = mb_strtolower(trim($f['q']));
            $digits = preg_replace('/\D/', '', $needle);
            $items = $items->filter(fn ($i) => str_contains(mb_strtolower($i['label'].' '.$i['reference']), $needle)
                || ($digits !== '' && str_contains((string) (int) $i['amount'], $digits)));
        }
        $items = $items->sortByDesc('created_at')->values();

        return $limit ? $items->take($limit)->values() : $items;
    }

    private function transferItem(Transfer $t, string $type): array
    {
        return [
            'reference' => $t->reference,
            'type' => $type,
            'label' => $type === 'transfer_out'
                ? __('documents.history_transfer_out', ['name' => $t->recipient_name ?? $t->recipient_msisdn])
                : __('documents.history_transfer_in', ['name' => $t->sender?->full_name ?? $t->sender_msisdn]),
            'amount' => (float) $t->amount,
            'direction' => $type === 'transfer_out' ? 'out' : 'in',
            'fee' => $type === 'transfer_out' ? (float) $t->fee : 0,
            'currency' => $t->currency,
            'status' => $t->status,
            'status_label' => __('statuses.transfer.'.$t->status),
            'created_at' => $t->created_at,
            'completed_at' => $t->completed_at,
        ];
    }
}
