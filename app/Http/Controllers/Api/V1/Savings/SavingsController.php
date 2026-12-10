<?php

namespace App\Http\Controllers\Api\V1\Savings;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Resources\Savings\SavingsAccountResource;
use App\Http\Resources\Savings\SavingsTransactionResource;
use App\Models\SavingsAccount;
use App\Services\SavingsService;
use Illuminate\Http\Request;

class SavingsController extends Controller
{
    public function __construct(private SavingsService $savings) {}

    public function index(Request $request)
    {
        return SavingsAccountResource::collection(
            $request->user()->savingsAccounts()->orderByRaw("status = 'active' desc")->latest()->get()
        );
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:80',
            'type' => 'required|in:libre,bloquee',
            'goal_amount' => 'nullable|numeric|min:1',
            'unlock_date' => 'required_if:type,bloquee|nullable|date|after:today',
            'auto_deposit_enabled' => 'boolean',
            'auto_deposit_amount' => 'required_if:auto_deposit_enabled,true|nullable|numeric|min:1',
            'auto_deposit_day' => 'required_if:auto_deposit_enabled,true|nullable|integer|between:1,28',
            'initial_deposit' => 'nullable|numeric|min:1',
        ]);
        if ($data['type'] === 'libre') {
            $data['unlock_date'] = null;
        }

        $account = $request->user()->savingsAccounts()->create([
            ...collect($data)->except('initial_deposit')->all(),
            'currency' => config('mywallet.currency'),
            'next_auto_deposit_on' => ! empty($data['auto_deposit_enabled'])
                ? SavingsService::nextAutoDepositDate((int) $data['auto_deposit_day']) : null,
        ]);

        $deposit = null;
        if (! empty($data['initial_deposit'])) {
            $deposit = $this->savings->deposit($request->user(), $account, (float) $data['initial_deposit']);
        }

        return response()->json([
            'savings' => new SavingsAccountResource($account->fresh()),
            'deposit' => $deposit ? new SavingsTransactionResource($deposit) : null,
        ], 201);
    }

    public function show(Request $request, SavingsAccount $savings)
    {
        $this->own($request, $savings);
        $savings->load(['transactions' => fn ($q) => $q->latest()->limit(50)]);

        return new SavingsAccountResource($savings);
    }

    /** Modifier nom, objectif, dépôt automatique. Le type et la date de déblocage ne peuvent pas être avancés. */
    public function update(Request $request, SavingsAccount $savings)
    {
        $this->own($request, $savings);
        $data = $request->validate([
            'name' => 'sometimes|string|max:80',
            'goal_amount' => 'sometimes|nullable|numeric|min:1',
            'unlock_date' => 'sometimes|date|after:today',
            'auto_deposit_enabled' => 'sometimes|boolean',
            'auto_deposit_amount' => 'required_if:auto_deposit_enabled,true|nullable|numeric|min:1',
            'auto_deposit_day' => 'required_if:auto_deposit_enabled,true|nullable|integer|between:1,28',
        ]);
        if (isset($data['unlock_date'])) {
            if ($savings->type !== SavingsAccount::TYPE_BLOQUEE || ($savings->unlock_date && $savings->unlock_date->gt($data['unlock_date']))) {
                throw new ApiException('UNLOCK_DATE_EARLIER');
            }
        }
        if (array_key_exists('auto_deposit_enabled', $data)) {
            $data['next_auto_deposit_on'] = $data['auto_deposit_enabled']
                ? SavingsService::nextAutoDepositDate((int) ($data['auto_deposit_day'] ?? $savings->auto_deposit_day)) : null;
        }
        $savings->update($data);

        return new SavingsAccountResource($savings);
    }

    /** Clôture : seulement si le solde est nul. */
    public function destroy(Request $request, SavingsAccount $savings)
    {
        $this->own($request, $savings);
        if ((float) $savings->balance > 0) {
            throw new ApiException('SAVINGS_NOT_EMPTY');
        }
        $savings->update(['status' => 'closed', 'closed_at' => now(), 'auto_deposit_enabled' => false]);

        return response()->noContent();
    }

    public function deposit(Request $request, SavingsAccount $savings)
    {
        $this->own($request, $savings);
        $data = $request->validate(['amount' => 'required|numeric|min:1']);
        $tx = $this->savings->deposit($request->user(), $savings, (float) $data['amount']);

        return (new SavingsTransactionResource($tx))->additional([
            'message' => __('messages.confirm_on_phone'),
        ])->response()->setStatusCode(202);
    }

    public function withdraw(Request $request, SavingsAccount $savings)
    {
        $this->own($request, $savings);
        $data = $request->validate(['amount' => 'required|numeric|min:1', 'pin' => 'required|digits_between:4,6']);
        if (! $request->user()->checkPin($data['pin'])) {
            throw new ApiException('INVALID_PIN');
        }
        $tx = $this->savings->withdraw($request->user(), $savings, (float) $data['amount']);

        return (new SavingsTransactionResource($tx))->response()->setStatusCode(202);
    }

    public function transaction(Request $request, string $reference)
    {
        $tx = $request->user()->savingsTransactions()->where('reference', $reference)->firstOrFail();
        if ($tx->status === 'pending') {
            // Do not wait for the background poller: ask MoMo now (at most every 3 s).
            app(\App\Services\MoMo\MoMoOperationService::class)->refreshFor($tx);
            $tx->refresh();
        }

        return new SavingsTransactionResource($tx);
    }

    private function own(Request $request, SavingsAccount $savings): void
    {
        if ($savings->user_id !== $request->user()->id) {
            throw new ApiException('NOT_FOUND');
        }
    }
}
