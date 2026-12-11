<?php

namespace Tests\Feature;

use App\Mail\BrandedMail;
use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class BrandedMailTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_mail_renders_in_english_and_french(): void
    {
        $cases = [
            'admin_code' => ['name' => 'Awa', 'code' => '482913'],
            'admin_reset' => ['name' => 'Awa', 'url' => 'https://admin.test/reset-password?token=abc&email=a%40b.cm'],
            'admin_invite' => ['name' => 'Awa', 'inviter' => 'Raoul', 'role' => 'Support', 'url' => 'https://admin.test/invitation?token=xyz'],
        ];
        foreach (['en', 'fr'] as $locale) {
            app()->setLocale($locale);
            foreach ($cases as $tpl => $data) {
                $mail = new BrandedMail($tpl, $data);
                $html = $mail->render();
                $this->assertStringContainsString('MyWallet', $html);
                $this->assertStringContainsString(e(__('mail.'.$tpl.'.title')), $html);
                $this->assertStringNotContainsString('mail.'.$tpl, $html, "missing $locale string in $tpl");
                if (isset($data['code'])) {
                    $this->assertStringContainsString($data['code'], $html);
                }
                if (isset($data['url'])) {
                    $this->assertStringContainsString(e($data['url']), $html);
                }
            }
        }
    }

    public function test_invite_sends_the_invitation_mail(): void
    {
        Mail::fake();
        $boss = Admin::create(['name' => 'Raoul', 'email' => 'boss@mywallet.test', 'password' => 'secret-password-1', 'role' => 'super_admin', 'status' => 'active']);
        $this->actingAs($boss, 'sanctum');
        $boss->withAccessToken($boss->createToken('t', ['admin'])->accessToken);

        $res = $this->postJson('/api/v1/admin/admins/invite', ['email' => 'new@mywallet.test', 'role' => 'support', 'name' => 'Awa'])->assertCreated();

        Mail::assertSent(BrandedMail::class, fn (BrandedMail $m) => $m->template === 'admin_invite'
            && $m->hasTo('new@mywallet.test')
            && str_contains($m->data['url'], $res->json('invitation_token')));
    }
}
