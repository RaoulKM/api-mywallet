<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Resources\Auth\UserResource;
use App\Models\User;
use App\Services\Notifier;
use App\Services\OtpService;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AuthController extends Controller
{
    public function __construct(private OtpService $otp, private Notifier $notifier) {}

    /** Étape 1 (inscription, PIN oublié) : envoi d'un code SMS. */
    public function requestOtp(Request $request)
    {
        $data = $request->validate([
            'phone' => 'required|string',
            'purpose' => ['required', Rule::in(['signup', 'pin_reset'])],
        ]);
        $phone = $this->phone($data['phone']);
        if ($data['purpose'] === 'signup') {
            Phone::assertMtn($phone);
        }
        $exists = User::where('phone', $phone)->exists();

        if ($data['purpose'] === 'signup' && $exists) {
            throw new ApiException('PHONE_TAKEN');
        }
        if ($data['purpose'] === 'pin_reset' && ! $exists) {
            // Réponse identique pour ne pas révéler l'existence d'un compte
            return response()->json(['message' => __('messages.otp_sent_if_registered'), 'expires_in' => config('mywallet.otp.ttl_minutes') * 60]);
        }

        $code = $this->otp->send($phone, $data['purpose']);

        return response()->json(array_filter([
            'message' => __('messages.otp_sent', ['phone' => Phone::mask($phone)]),
            'expires_in' => config('mywallet.otp.ttl_minutes') * 60,
            'dev_code' => config('mywallet.otp.expose_in_response') ? $code : null,
        ]));
    }

    /** Étape 2 : vérification du code → jeton de vérification. */
    public function verifyOtp(Request $request)
    {
        $data = $request->validate([
            'phone' => 'required|string',
            'purpose' => ['required', Rule::in(['signup', 'pin_reset'])],
            'code' => 'required|digits:'.config('mywallet.otp.length'),
        ]);

        $token = $this->otp->verify($this->phone($data['phone']), $data['purpose'], $data['code']);

        return response()->json(['verification_token' => $token, 'expires_in' => 900]);
    }

    /** Étape 3 : création du compte avec le PIN. */
    public function register(Request $request)
    {
        $data = $request->validate([
            'verification_token' => 'required|string',
            'first_name' => 'required|string|max:80',
            'last_name' => 'required|string|max:80',
            'email' => 'nullable|email|unique:users,email',
            'birth_date' => 'required|date|before:-18 years',
            'id_document_type' => 'nullable|in:cni,passeport,carte_sejour',
            'id_document_number' => 'nullable|string|max:40',
            'pin' => 'required|digits_between:4,6|confirmed',
            'device_name' => 'nullable|string|max:100',
            'locale' => 'nullable|in:en,fr',
        ]);

        $phone = $this->otp->consumeToken($data['verification_token'], 'signup');
        if (User::where('phone', $phone)->exists()) {
            throw new ApiException('PHONE_TAKEN');
        }

        $user = User::create([
            ...collect($data)->only(['first_name', 'last_name', 'email', 'birth_date', 'id_document_type', 'id_document_number'])->all(),
            'locale' => $data['locale'] ?? app()->getLocale(),
            'phone' => $phone,
            'pin' => $data['pin'],
            'phone_verified_at' => now(),
        ]);

        return response()->json([
            'token' => $user->createToken($data['device_name'] ?? 'mobile', ['user'])->plainTextToken,
            'user' => new UserResource($user),
        ], 201);
    }

    /** Connexion : numéro + PIN. 5 erreurs → blocage 30 min. */
    public function login(Request $request)
    {
        $data = $request->validate([
            'phone' => 'required|string',
            'pin' => 'required|digits_between:4,6',
            'device_name' => 'nullable|string|max:100',
        ]);

        $user = User::where('phone', $this->phone($data['phone']))->first();
        if (! $user) {
            throw new ApiException('INVALID_CREDENTIALS');
        }
        if ($user->pin_locked_until?->isFuture()) {
            throw new ApiException('PIN_LOCKED', ['time' => $user->pin_locked_until->format('H:i')]);
        }
        if (! $user->checkPin($data['pin'])) {
            $this->registerPinFailure($user);
            throw new ApiException('INVALID_CREDENTIALS');
        }
        if ($user->status === 'suspended') {
            throw new ApiException('ACCOUNT_SUSPENDED');
        }

        $user->forceFill(['pin_failed_attempts' => 0, 'pin_locked_until' => null, 'last_login_at' => now()])->save();

        // Security notification when this device name has never been used on the account
        $device = $data['device_name'] ?? 'mobile';
        if ($user->tokens()->exists() && ! $user->tokens()->where('name', $device)->exists()) {
            $this->notifier->send($user, 'new_login', ['device' => $device]);
        }

        return response()->json([
            'token' => $user->createToken($device, ['user'])->plainTextToken,
            'user' => new UserResource($user),
        ]);
    }

    /** PIN oublié : jeton SMS + vérification d'identité + nouveau PIN. Bloque transferts et retraits 24 h. */
    public function resetPin(Request $request)
    {
        $data = $request->validate([
            'verification_token' => 'required|string',
            'birth_date' => 'required|date',
            'id_document_number' => 'nullable|string|max:40',
            'pin' => 'required|digits_between:4,6|confirmed',
        ]);

        $phone = $this->otp->peekToken($data['verification_token'], 'pin_reset');
        $user = User::where('phone', $phone)->firstOrFail();

        $identityOk = $user->birth_date?->isSameDay($data['birth_date'])
            && (! $user->id_document_number || $user->id_document_number === ($data['id_document_number'] ?? null));
        if (! $identityOk) {
            throw new ApiException('IDENTITY_MISMATCH');
        }

        $this->otp->consumeToken($data['verification_token'], 'pin_reset');
        $user->forceFill([
            'pin' => $data['pin'],
            'pin_failed_attempts' => 0,
            'pin_locked_until' => null,
            'sensitive_ops_locked_until' => now()->addHours(config('mywallet.pin_reset_lock_hours')),
        ])->save();
        $user->tokens()->delete(); // déconnexion de tous les appareils
        $user->biometricDevices()->delete(); // l'empreinte devra être réactivée
        $this->notifier->send($user, 'pin_reset');

        return response()->json([
            'message' => __('messages.pin_reset_done'),
            'sensitive_ops_locked_until' => $user->sensitive_ops_locked_until,
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => __('messages.logged_out')]);
    }

    private function phone(string $raw): string
    {
        $phone = Phone::normalize($raw);
        if (! Phone::isValid($phone)) {
            throw new ApiException('INVALID_PHONE');
        }

        return $phone;
    }

    private function registerPinFailure(User $user): void
    {
        $attempts = $user->pin_failed_attempts + 1;
        $user->forceFill([
            'pin_failed_attempts' => $attempts,
            'pin_locked_until' => $attempts >= config('mywallet.pin.max_attempts') ? now()->addMinutes(config('mywallet.pin.lock_minutes')) : null,
        ])->save();
    }
}
