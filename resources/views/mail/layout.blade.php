@php
    $brand = '#062F1E'; $action = '#0D5C3A'; $gold = '#E9B526'; $ink = '#14231B'; $muted = '#5B6B62'; $soft = '#F3F6F4';
    $font = "Inter, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif";
    $logoPath = public_path('brand/mywallet.png');
    // Real e-mails embed the logo inline (cid:); a browser preview (Mailable::render) gets a data URI.
    $logo = ! is_file($logoPath) ? null
        : (isset($message) ? $message->embed($logoPath) : 'data:image/png;base64,'.base64_encode(file_get_contents($logoPath)));
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="x-apple-disable-message-reformatting">
<meta name="color-scheme" content="light only">
<title>{{ $title ?? 'MyWallet' }}</title>
<style>
  @media only screen and (max-width: 620px) {
    .mw-card { width: 100% !important; border-radius: 0 !important; }
    .mw-pad { padding-left: 22px !important; padding-right: 22px !important; }
    .mw-code { font-size: 30px !important; letter-spacing: 8px !important; }
  }
  a { color: {{ $action }}; }
</style>
</head>
<body style="margin:0; padding:0; background:{{ $soft }}; -webkit-text-size-adjust:100%;">
<div style="display:none; max-height:0; overflow:hidden; opacity:0; mso-hide:all;">{{ $preheader ?? '' }}&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;&#847;&zwnj;&nbsp;</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:{{ $soft }};">
  <tr><td align="center" style="padding:28px 12px;">
    <table role="presentation" class="mw-card" width="600" cellpadding="0" cellspacing="0" border="0" style="width:600px; max-width:600px; background:#ffffff; border-radius:18px; overflow:hidden; border:1px solid #E3EAE6;">
      {{-- Header band --}}
      <tr><td style="background:{{ $brand }}; padding:26px 36px;" class="mw-pad">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>
          <td valign="middle">
            @if ($logo)
              <span style="display:inline-block; background:#ffffff; border-radius:12px; padding:7px 12px;"><img src="{{ $logo }}" width="78" alt="MyWallet" style="display:block; width:78px; height:auto; border:0;"></span>
            @else
              <span style="font-family:{{ $font }}; font-size:22px; font-weight:800; color:#ffffff;">My<span style="color:{{ $gold }};">Wallet</span></span>
            @endif
          </td>
          @isset($badge)
          <td valign="middle" align="right">
            <span style="font-family:{{ $font }}; font-size:11px; font-weight:700; letter-spacing:1.2px; text-transform:uppercase; color:{{ $brand }}; background:{{ $gold }}; border-radius:999px; padding:6px 12px;">{{ $badge }}</span>
          </td>
          @endisset
        </tr></table>
      </td></tr>
      <tr><td style="height:4px; background:{{ $gold }}; font-size:0; line-height:0;">&nbsp;</td></tr>
      {{-- Body --}}
      <tr><td class="mw-pad" style="padding:36px 40px 8px; font-family:{{ $font }}; color:{{ $ink }};">
        @isset($title)
          <h1 style="margin:0 0 14px; font-family:Manrope, {{ $font }}; font-size:24px; line-height:1.25; font-weight:800; color:{{ $brand }};">{{ $title }}</h1>
        @endisset
        {!! $body !!}
      </td></tr>
      {{-- Security note --}}
      @isset($note)
      <tr><td class="mw-pad" style="padding:8px 40px 32px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#FFF8E5; border-left:4px solid {{ $gold }}; border-radius:10px;">
          <tr><td style="padding:14px 18px; font-family:{{ $font }}; font-size:13px; line-height:1.55; color:#6B5413;">{{ $note }}</td></tr>
        </table>
      </td></tr>
      @endisset
      {{-- Footer --}}
      <tr><td class="mw-pad" style="background:{{ $soft }}; padding:22px 40px; font-family:{{ $font }}; font-size:12px; line-height:1.6; color:{{ $muted }}; border-top:1px solid #E3EAE6;">
        {{ __('mail.footer.auto') }}<br>
        &copy; {{ date('Y') }} MyWallet &middot; {{ __('mail.footer.tagline') }}
      </td></tr>
    </table>
  </td></tr>
</table>
</body>
</html>
