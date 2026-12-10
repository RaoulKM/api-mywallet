<?php

namespace App\Http\Controllers\Api\V1\Admin\Settings;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\AdminAuditLog;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Business settings: limits, fees, Mobile Money retries. */
class SettingsController extends Controller
{
    public function index()
    {
        return response()->json(['settings' => Settings::all(), 'currency' => config('mywallet.currency'), 'momo_currency' => config('momo.currency'), 'momo_environment' => config('momo.environment')]);
    }

    public function update(Request $request)
    {
        $this->superAdmin($request);
        $data = $request->validate([
            'limits.deposit_min' => 'sometimes|numeric|min:1',
            'limits.transfer_min' => 'sometimes|numeric|min:1',
            'limits.transfer_max' => 'sometimes|numeric|min:1',
            'limits.transfer_daily' => 'sometimes|numeric|min:1',
            'limits.withdrawal_max' => 'sometimes|numeric|min:1',
            'fees.transfer_percent' => 'sometimes|numeric|between:0,20',
            'fees.transfer_fixed' => 'sometimes|numeric|min:0',
            'momo.max_disbursement_attempts' => 'sometimes|integer|between:1,10',
            'momo.poll_timeout_minutes' => 'sometimes|integer|between:2,60',
            'momo.max_refund_attempts' => 'sometimes|integer|between:1,10',
        ]);
        $flat = \Illuminate\Support\Arr::dot($data);
        $before = array_intersect_key(Settings::all(), $flat);
        Settings::set($flat, $request->user()->id);
        AdminAuditLog::record($request->user(), 'settings.update', null, ['before' => $before, 'after' => $flat]);

        return $this->index();
    }

    private function superAdmin(Request $request): void
    {
        if (! $request->user()->hasRole('super_admin')) {
            throw new ApiException('SUPER_ADMIN_ONLY');
        }
    }
}
