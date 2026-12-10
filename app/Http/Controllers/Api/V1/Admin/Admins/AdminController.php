<?php

namespace App\Http\Controllers\Api\V1\Admin\Admins;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\AdminAuditLog;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Back-office team: list, invite, disable. */
class AdminController extends Controller
{
    public function index(Request $request)
    {
        return Admin::latest()->get(['id', 'name', 'email', 'role', 'status', 'last_login_at', 'two_factor_confirmed_at', 'created_at']);
    }

    public function invite(Request $request)
    {
        $this->superAdmin($request);
        $data = $request->validate(['email' => 'required|email|unique:admins,email', 'role' => 'required|in:super_admin,admin,support', 'name' => 'nullable|string']);
        $admin = Admin::create([
            'name' => $data['name'] ?? $data['email'],
            'email' => $data['email'],
            'role' => $data['role'],
            'status' => 'invited',
            'invitation_token' => Str::random(48),
            'invited_by' => $request->user()->id,
        ]);
        AdminAuditLog::record($request->user(), 'admin.invite', $admin, ['email' => $admin->email, 'role' => $admin->role]);

        return response()->json(['admin' => $admin, 'invitation_token' => $admin->invitation_token], 201);
    }

    public function disable(Request $request, Admin $admin)
    {
        $this->superAdmin($request);
        if ($admin->id === $request->user()->id) {
            throw new ApiException('CANNOT_DISABLE_SELF');
        }
        $admin->update(['status' => 'disabled']);
        $admin->tokens()->delete();
        AdminAuditLog::record($request->user(), 'admin.disable', $admin);

        return response()->json(['message' => __('messages.admin_disabled')]);
    }

    private function superAdmin(Request $request): void
    {
        if (! $request->user()->hasRole('super_admin')) {
            throw new ApiException('SUPER_ADMIN_ONLY');
        }
    }
}
