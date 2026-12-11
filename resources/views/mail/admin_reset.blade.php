@php
$body = view('mail._p', ['slot' => e(__('mail.hello', ['name' => $d['name']]))])->render()
  . view('mail._p', ['slot' => e(__('mail.admin_reset.intro'))])->render()
  . view('mail._button', ['url' => $d['url'], 'label' => __('mail.admin_reset.button')])->render();
@endphp
@include('mail.layout', ['title' => __('mail.admin_reset.title'), 'badge' => __('mail.badge.backoffice'), 'preheader' => __('mail.admin_reset.preheader'), 'body' => $body, 'note' => __('mail.admin_reset.note')])
