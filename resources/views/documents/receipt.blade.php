<!doctype html>
<html lang="{{ app()->getLocale() }}"><head><meta charset="utf-8"><title>{{ __('documents.receipt') }} {{ $item->reference }}</title>
@include('documents._style')
@include('documents._receipt_compact')
@php
    [$badge, $money] = \App\Support\DocHelpers::fns();
    [$cls, $lbl] = $badge($item->status);
    $title = match ($kind) {
        'transfer' => __($incoming ? 'documents.transfer_received' : 'documents.transfer_sent'),
        'deposit' => __('documents.deposit'),
        'withdrawal' => __('documents.withdrawal'),
    };
    $cur = $item->currency;
    $amountNum = number_format((float) $item->amount, $item->currency === 'XAF' ? 0 : 2, ',', ' ');
@endphp
</head><body class="compact">
@include('documents._footer', ['footText' => __('documents.receipt_footer')])
@include('documents._logos')

<div class="doc-head">
    <div class="kicker">{{ __('documents.receipt') }}</div>
    <div class="doc-title">{{ $title }}</div>
    <div class="doc-sub">{{ __('documents.issued_on', ['date' => now()->format('d/m/Y H:i')]) }}</div>
</div>

<table class="hero"><tr>
    <td>
        <div class="lbl">{{ __('documents.amount') }}</div>
        <div class="big">{{ $amountNum }} <span class="cur">{{ $cur }}</span></div>
        <div class="meta">{{ __('documents.reference') }} · <b>{{ $item->reference }}</b></div>
    </td>
</tr><tr>
    <td class="hero-foot"><span class="badge {{ $cls }}">{{ $lbl }}</span> <span class="meta">&nbsp; {{ $item->created_at->format('d/m/Y · H:i') }}</span></td>
</tr></table>

@if ($kind === 'transfer')
    <div class="sec">{{ __('documents.parties') }}</div>
    <div class="party">
        <div class="pl">{{ __('documents.sender') }}</div>
        <div class="pn">{{ $item->sender?->full_name ?? '—' }}</div>
        <div class="pp">{{ $item->sender_msisdn }}</div>
    </div>
    <div class="arrow-down"><img src="data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSIyOCIgaGVpZ2h0PSIyOCIgdmlld0JveD0iMCAwIDI4IDI4Ij48Y2lyY2xlIGN4PSIxNCIgY3k9IjE0IiByPSIxNCIgZmlsbD0iI0U5QjUyNiIvPjxwYXRoIGQ9Ik0xNCA4djExTTkuNSAxNWw0LjUgNC41IDQuNS00LjUiIGZpbGw9Im5vbmUiIHN0cm9rZT0iIzA2MkYxRSIgc3Ryb2tlLXdpZHRoPSIyLjQiIHN0cm9rZS1saW5lY2FwPSJyb3VuZCIgc3Ryb2tlLWxpbmVqb2luPSJyb3VuZCIvPjwvc3ZnPg==" width="22" height="22" alt="↓"></div>
    <div class="party">
        <div class="pl">{{ __('documents.recipient') }}</div>
        <div class="pn">{{ $item->recipient_name ?? '—' }}</div>
        <div class="pp">{{ $item->recipient_msisdn }}</div>
    </div>
@endif

<div class="sec">{{ __('documents.details') }}</div>
<table class="kv">
    <tr><td class="k">{{ __('documents.date') }}</td><td class="v">{{ $item->created_at->format('d/m/Y H:i') }}</td></tr>
    @if ($item->completed_at)<tr><td class="k">{{ __('documents.completed_on') }}</td><td class="v">{{ $item->completed_at->format('d/m/Y H:i') }}</td></tr>@endif
    @if ($kind === 'transfer')
        @if ($item->note)<tr><td class="k">{{ __('documents.note') }}</td><td class="v">{{ $item->note }}</td></tr>@endif
        <tr><td class="k">{{ __('documents.payment_method') }}</td><td class="v">MTN Mobile Money</td></tr>
        @unless ($incoming)
            <tr><td class="k">{{ __('documents.amount_sent') }}</td><td class="v">{{ $money($item->amount, $item->currency) }}</td></tr>
            <tr><td class="k">{{ __('documents.fee') }}</td><td class="v">{{ $money($item->fee, $item->currency) }}</td></tr>
            <tr class="total"><td>{{ __('documents.total_debited') }}</td><td class="v">{{ $money($item->totalDebited(), $item->currency) }}</td></tr>
        @endunless
    @else
        <tr><td class="k">{{ __('documents.savings') }}</td><td class="v">{{ $item->savingsAccount->name }} · {{ __('statuses.savings_type.'.$item->savingsAccount->type) }}</td></tr>
        <tr><td class="k">{{ __('documents.momo_number') }}</td><td class="v">{{ $item->msisdn }}</td></tr>
        <tr><td class="k">{{ __('documents.payment_method') }}</td><td class="v">MTN Mobile Money</td></tr>
        @if ($item->balance_after !== null && $item->status === 'successful')
            <tr class="total"><td>{{ __('documents.balance_after') }}</td><td class="v">{{ $money($item->balance_after, $item->currency) }}</td></tr>
        @endif
    @endif
</table>

<div class="note">{{ __('documents.receipt_keep') }}</div>
</body></html>
