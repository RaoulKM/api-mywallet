<!doctype html>
<html lang="{{ app()->getLocale() }}"><head><meta charset="utf-8"><title>{{ __('documents.receipt') }} {{ $item->reference }}</title>
@include('documents._style')
@php [$badge, $money] = \App\Support\DocHelpers::fns(); @endphp
</head><body>
<div class="band">
    <div class="brand">My<span>Wallet</span></div>
    <div class="sub">{{ __('documents.receipt') }} · {{ __('documents.issued_on', ['date' => now()->format('d/m/Y H:i')]) }}</div>
</div>

@php
    [$cls, $lbl] = $badge($item->status);
    $title = match ($kind) {
        'transfer' => __($incoming ? 'documents.transfer_received' : 'documents.transfer_sent'),
        'deposit' => __('documents.deposit'),
        'withdrawal' => __('documents.withdrawal'),
    };
@endphp

<h2>{{ $title }}</h2>
<div class="amount">{{ $money($item->amount, $item->currency) }}</div>
<span class="badge {{ $cls }}">{{ $lbl }}</span>

<table class="kv" style="margin-top:14px">
    <tr><td>{{ __('documents.reference') }}</td><td><b>{{ $item->reference }}</b></td></tr>
    <tr><td>{{ __('documents.date') }}</td><td>{{ $item->created_at->format('d/m/Y H:i') }}</td></tr>
    @if ($kind === 'transfer')
        <tr><td>{{ __('documents.sender') }}</td><td>{{ $item->sender?->full_name }} · {{ $item->sender_msisdn }}</td></tr>
        <tr><td>{{ __('documents.recipient') }}</td><td>{{ $item->recipient_name ?? '—' }} · {{ $item->recipient_msisdn }}</td></tr>
        @unless ($incoming)
            <tr><td>{{ __('documents.fee') }}</td><td>{{ $money($item->fee, $item->currency) }}</td></tr>
            <tr><td>{{ __('documents.total_debited') }}</td><td><b>{{ $money($item->totalDebited(), $item->currency) }}</b></td></tr>
        @endunless
        @if ($item->note)<tr><td>{{ __('documents.note') }}</td><td>{{ $item->note }}</td></tr>@endif
    @else
        <tr><td>{{ __('documents.savings') }}</td><td>{{ $item->savingsAccount->name }} ({{ __('statuses.savings_type.'.$item->savingsAccount->type) }})</td></tr>
        <tr><td>{{ __('documents.momo_number') }}</td><td>{{ $item->msisdn }}</td></tr>
        @if ($item->balance_after !== null && $item->status === 'successful')
            <tr><td>{{ __('documents.balance_after') }}</td><td>{{ $money($item->balance_after, $item->currency) }}</td></tr>
        @endif
    @endif
    @if ($item->completed_at)<tr><td>{{ __('documents.completed_on') }}</td><td>{{ $item->completed_at->format('d/m/Y H:i') }}</td></tr>@endif
    <tr><td>{{ __('documents.payment_method') }}</td><td>MTN Mobile Money</td></tr>
</table>

<div class="foot">{{ __('documents.receipt_footer') }}</div>
</body></html>
