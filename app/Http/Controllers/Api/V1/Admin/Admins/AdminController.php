<?php

namespace App\Http\Controllers\Api\V1\Admin\Admins;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Mail\BrandedMail;
use App\Models\Admin;
use App\Models\AdminAuditLog;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/** Back-office team: list, invite, disable. */
class AdminController extends Controller
{
    public function index(Request $request)
    {
        return Admin::latest()->get(['id', 'name', 'email', 'role', 'status', 'last_login_at', 'created_at']);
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
        $this->sendInvitation($admin, $request->user());

        return response()->json(['admin' => $admin, 'invitation_token' => $admin->invitation_token], 201);
    }

    /** E-mails the invitation link; a mail failure must not cancel the invitation (the link is also returned). */
    private function sendInvitation(Admin $admin, Admin $inviter): void
    {
        $url = rtrim(config('mywallet.admin_url'), '/').'/invitation?'.http_build_query(['token' => $admin->invitation_token]);
        try {
            Mail::to($admin->email)->send(new BrandedMail('admin_invite', [
                'name' => $admin->name,
                'inviter' => $inviter->name,
                'role' => __('mail.roles.'.$admin->role),
                'url' => $url,
            ]));
        } catch (\Throwable $e) {
            report($e);
        }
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

    /** Super admin: e-mails a password reset link to an admin. */
    public function sendPasswordReset(Request $request, Admin $admin)
    {
        $this->superAdmin($request);
        $token = \App\Http\Controllers\Api\V1\Admin\Auth\AuthController::createResetToken($admin);
        AdminAuditLog::record($request->user(), 'admin.password.reset_sent', $admin);
        $payload = ['message' => __('messages.admin_reset_link_sent')];
        if (config('mywallet.otp.expose_in_response')) {
            $payload['dev_token'] = $token;
        }

        return response()->json($payload);
    }

    private function superAdmin(Request $request): void
    {
        if (! $request->user()->hasRole('super_admin')) {
            throw new ApiException('SUPER_ADMIN_ONLY');
        }
    }
}
