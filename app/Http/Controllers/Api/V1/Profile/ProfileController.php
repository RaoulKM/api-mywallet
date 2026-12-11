<?php

namespace App\Http\Controllers\Api\V1\Profile;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Resources\Auth\UserResource;
use App\Models\SavingsTransaction;
use App\Models\Transfer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class ProfileController extends Controller
{
    public function show(Request $request)
    {
        return new UserResource($request->user());
    }

    public function update(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'first_name' => 'sometimes|string|max:80',
            'last_name' => 'sometimes|string|max:80',
            'email' => ['sometimes', 'nullable', 'email', Rule::unique('users')->ignore($user->id)],
            'locale' => 'sometimes|in:fr,en',
        ]);
        $user->update($data);

        return new UserResource($user);
    }

    public function avatar(Request $request)
    {
        $request->validate(['avatar' => 'required|image|max:2048']);
        $user = $request->user();
        if ($user->avatar_path) {
            Storage::disk('public')->delete($user->avatar_path);
        }
        $user->update(['avatar_path' => $request->file('avatar')->store('avatars', 'public')]);

        return new UserResource($user);
    }

    public function changePin(Request $request)
    {
        $data = $request->validate([
            'current_pin' => 'required|digits_between:4,6',
            'pin' => 'required|digits_between:4,6|confirmed|different:current_pin',
        ]);
        if (! $request->user()->checkPin($data['current_pin'])) {
            throw new ApiException('INVALID_PIN');
        }
        $request->user()->update(['pin' => $data['pin']]);
        app(\App\Services\Notifier::class)->send($request->user(), 'pin_changed');

        return response()->json(['message' => __('messages.pin_changed')]);
    }

    /** Bank-style balance reveal: the app hides amounts until the user types their PIN (4-6 digits). */
    public function verifyPin(Request $request)
    {
        $data = $request->validate(['pin' => 'required|digits_between:4,6']);
        $user = $request->user();
        if (! $user->attemptPin($data['pin'])) {
            $left = max(0, config('mywallet.pin.max_attempts') - $user->pin_failed_attempts);
            throw new ApiException('INVALID_PIN', [], null, ['attempts_left' => $left]);
        }

        return response()->json(['verified' => true, 'message' => __('messages.pin_verified')]);
    }

    /** Appareils connectés (jetons Sanctum). */
    public function sessions(Request $request)
    {
        return $request->user()->tokens()->get(['id', 'name', 'last_used_at', 'created_at'])
            ->map(fn ($t) => [...$t->toArray(), 'current' => $t->id === $request->user()->currentAccessToken()->id]);
    }

    public function revokeSession(Request $request, int $id)
    {
        $request->user()->tokens()->whereKey($id)->delete();

        return response()->noContent();
    }

    /** Accueil de l'app : solde total épargné, épargnes, dernières opérations. */
    public function home(Request $request)
    {
        $user = $request->user();
        $accounts = $user->savingsAccounts()->where('status', 'active')->get();

        return response()->json([
            'user' => new UserResource($user),
            'savings_total' => (float) $accounts->sum('balance'),
            'currency' => config('mywallet.currency'),
            'savings' => \App\Http\Resources\Savings\SavingsAccountResource::collection($accounts),
            'pending_operations' => SavingsTransaction::where('user_id', $user->id)->where('status', 'pending')->count()
                + Transfer::where('sender_id', $user->id)->whereIn('status', [Transfer::PENDING, Transfer::COLLECTED, Transfer::DISBURSING, Transfer::REFUND_PENDING])->count(),
            'unread_notifications' => $user->appNotifications()->whereNull('read_at')->count(),
            'recent' => app(\App\Http\Controllers\Api\V1\History\HistoryController::class)->items($user, [], 5),
        ]);
    }
}
