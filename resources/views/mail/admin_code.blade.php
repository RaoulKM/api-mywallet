@php
$body = view('mail._p', ['slot' => e(__('mail.hello', ['name' => $d['name']]))])->render()
  . view('mail._p', ['slot' => e(__('mail.admin_code.intro'))])->render()
  . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:6px 0 18px;"><tr><td align="center" style="background:#F3F6F4; border:1px dashed #0D5C3A; border-radius:14px; padding:22px 10px;">'
  . '<div class="mw-code" style="font-family:Manrope, \'Courier New\', monospace; font-size:36px; font-weight:800; letter-spacing:12px; color:#062F1E;">'.e($d['code']).'</div>'
  . '<div style="margin-top:8px; font-family:Inter, Arial, sans-serif; font-size:13px; color:#5B6B62;">'.e(__('mail.admin_code.validity')).'</div>'
  . '</td></tr></table>';
@endphp
@include('mail.layout', ['title' => __('mail.admin_code.title'), 'badge' => __('mail.badge.backoffice'), 'preheader' => __('mail.admin_code.preheader'), 'body' => $body, 'note' => __('mail.admin_code.note')])
