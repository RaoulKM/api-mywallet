<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * In-app notifications. Each type has a category (tab filter) and an icon used by the apps.
 * Texts live in lang/{en,fr}/notifications.php and are rendered in the reader's locale.
 */
class Notifier
{
    public const TYPES = [
        'transfer_success' => ['category' => 'operations', 'icon' => 'check', 'tone' => 'success'],
        'transfer_received' => ['category' => 'operations', 'icon' => 'download', 'tone' => 'success'],
        'transfer_failed' => ['category' => 'operations', 'icon' => 'x', 'tone' => 'danger'],
        'transfer_refunded' => ['category' => 'operations', 'icon' => 'refresh', 'tone' => 'info'],
        'refund_failed' => ['category' => 'operations', 'icon' => 'alert', 'tone' => 'warning'],
        'deposit_success' => ['category' => 'savings', 'icon' => 'upload', 'tone' => 'success'],
        'auto_deposit' => ['category' => 'savings', 'icon' => 'upload', 'tone' => 'success'],
        'auto_deposit_failed' => ['category' => 'savings', 'icon' => 'alert', 'tone' => 'warning'],
        'withdrawal_success' => ['category' => 'savings', 'icon' => 'download', 'tone' => 'success'],
        'withdrawal_failed' => ['category' => 'savings', 'icon' => 'alert', 'tone' => 'warning'],
        'savings_unlock_soon' => ['category' => 'savings', 'icon' => 'unlock', 'tone' => 'lime'],
        'savings_unlocked' => ['category' => 'savings', 'icon' => 'unlock', 'tone' => 'lime'],
        'goal_progress' => ['category' => 'savings', 'icon' => 'target', 'tone' => 'success'],
        'goal_reached' => ['category' => 'savings', 'icon' => 'target', 'tone' => 'lime'],
        'new_login' => ['category' => 'security', 'icon' => 'shield', 'tone' => 'danger'],
        'biometric_enabled' => ['category' => 'security', 'icon' => 'fingerprint', 'tone' => 'info'],
        'pin_changed' => ['category' => 'security', 'icon' => 'key', 'tone' => 'info'],
        'pin_reset' => ['category' => 'security', 'icon' => 'key', 'tone' => 'warning'],
    ];

    /** Never breaks the money flow: a failed notification is only logged. */
    public function send(?User $user, string $type, array $data = [], ?string $reference = null): ?UserNotification
    {
        if (! $user || ! isset(self::TYPES[$type])) {
            return null;
        }
        try {
            return UserNotification::create([
                'user_id' => $user->id,
                'type' => $type,
                'category' => self::TYPES[$type]['category'],
                'data' => $data,
                'reference' => $reference,
            ]);
        } catch (\Throwable $e) {
            Log::warning("Notification $type for user {$user->id} not saved: {$e->getMessage()}");

            return null;
        }
    }

    /** Title + body in the current locale. */
    public static function render(UserNotification $n, ?string $locale = null): array
    {
        $locale ??= app()->getLocale();
        $params = [];
        foreach ((array) $n->data as $key => $value) {
            $params[$key] = match (true) {
                in_array($key, ['amount', 'left', 'goal'], true) => self::money($value, $locale),
                $key === 'date' => self::date($value, $locale),
                default => (string) $value,
            };
        }

        return [
            'title' => __("notifications.types.{$n->type}.title", $params, $locale),
            'body' => __("notifications.types.{$n->type}.body", $params, $locale),
        ];
    }

    public static function money(mixed $value, string $locale): string
    {
        $n = (float) $value;
        $txt = $locale === 'fr'
            ? number_format($n, 0, ',', ' ')
            : number_format($n, 0, '.', ',');

        return $txt.' '.config('mywallet.currency_label', 'FCFA');
    }

    public static function date(mixed $value, string $locale): string
    {
        try {
            return Carbon::parse($value)->locale($locale)->translatedFormat($locale === 'fr' ? 'j M Y' : 'M j, Y');
        } catch (\Throwable) {
            return (string) $value;
        }
    }
}
