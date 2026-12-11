@php
$body = view('mail._p', ['slot' => e(__('mail.hello', ['name' => $d['name']]))])->render()
  . view('mail._p', ['slot' => __('mail.admin_invite.intro', ['inviter' => '<strong>'.e($d['inviter']).'</strong>', 'role' => '<strong>'.e($d['role']).'</strong>'])])->render()
  . view('mail._button', ['url' => $d['url'], 'label' => __('mail.admin_invite.button')])->render();
@endphp
@include('mail.layout', ['title' => __('mail.admin_invite.title'), 'badge' => __('mail.badge.backoffice'), 'preheader' => __('mail.admin_invite.preheader'), 'body' => $body, 'note' => __('mail.admin_invite.note')])
