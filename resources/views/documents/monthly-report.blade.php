<!doctype html>
<html lang="{{ app()->getLocale() }}"><head><meta charset="utf-8"><title>{{ __('documents.monthly_report') }}</title>
@include('documents._style')
@php
    [$badge, $money] = \App\Support\DocHelpers::fns(); $c = $r['currency'];
    $tr = $r['transfers']; $sv = $r['savings']; $rf = $r['refunds'];
    $rate = $tr['count'] > 0 ? round($tr['successful'] * 100 / $tr['count']) : null;
    $month = ucfirst($start->locale(app()->getLocale())->translatedFormat('F Y'));
@endphp
</head><body>
@include('documents._footer', ['footText' => __('documents.report_footer')])
@include('documents._logos')

<div class="doc-head">
    <div class="kicker">{{ __('documents.monthly_report') }}</div>
    <div class="doc-title">{{ $month }}</div>
    <div class="doc-sub">{{ __('documents.period_from_to', ['from' => $start->format('d/m/Y'), 'to' => $start->copy()->endOfMonth()->format('d/m/Y')]) }}</div>
</div>

<table class="tiles"><tr>
    <td class="tile dark" style="width:28%">
        <div class="tl">{{ __('documents.outstanding') }}</div>
        <div class="tv">{{ $money($sv['outstanding_balance_now'], $c) }}</div>
        <div class="ts">{{ __('documents.savings') }}</div>
    </td>
    <td class="tile" style="width:24%">
        <div class="tl">{{ __('documents.volume_successful') }}</div>
        <div class="tv">{{ $money($tr['volume'], $c) }}</div>
        <div class="ts">{{ __('documents.transfers') }}</div>
    </td>
    <td class="tile" style="width:24%">
        <div class="tl">{{ __('documents.fees_collected') }}</div>
        <div class="tv">{{ $money($tr['fees'], $c) }}</div>
    </td>
    <td class="tile" style="width:24%">
        <div class="tl">{{ __('documents.new_users') }}</div>
        <div class="tv">{{ $r['users']['new'] }}</div>
        <div class="ts">{{ __('documents.total_users') }} : {{ $r['users']['total_end_of_period'] }}</div>
    </td>
</tr></table>

<div class="sec">{{ __('documents.transfers') }}</div>
<table class="kv">
    <tr><td class="k">{{ __('documents.transfers_started') }}</td><td class="v">{{ $tr['count'] }}</td></tr>
    <tr><td class="k">{{ __('documents.successful') }}</td><td class="v"><b>{{ $tr['successful'] }}</b></td></tr>
    <tr><td class="k">{{ __('documents.failed_or_expired') }}</td><td class="v">{{ $tr['failed_or_expired'] }}</td></tr>
    <tr><td class="k">{{ __('documents.refunded') }}</td><td class="v">{{ $tr['refunded'] }}</td></tr>
    <tr><td class="k">{{ __('documents.success_rate') }}</td><td class="v">
        @if ($rate === null) — @else
            <table style="width:100%"><tr>
                <td style="border:0; padding:3px 8px 0 0"><div class="bar"><span style="width: {{ $rate }}%"></span></div></td>
                <td style="border:0; padding:0; width:40px; text-align:right"><b>{{ $rate }} %</b></td>
            </tr></table>
        @endif
    </td></tr>
    <tr class="total"><td>{{ __('documents.volume_successful') }}</td><td class="v">{{ $money($tr['volume'], $c) }}</td></tr>
</table>

<div class="sec">{{ __('documents.savings') }}</div>
<table class="grid">
    <thead><tr><th>{{ __('documents.indicator') }}</th><th class="num" style="width:18%">{{ __('documents.count') }}</th><th class="num" style="width:28%">{{ __('documents.amount') }}</th></tr></thead>
    <tbody>
        <tr><td>{{ __('documents.new_savings') }}</td><td class="num">{{ $sv['new_accounts'] }}</td><td class="num muted">—</td></tr>
        <tr class="z"><td>{{ __('documents.deposits_successful') }}</td><td class="num">{{ $sv['deposits_count'] }}</td><td class="num in">+ {{ $money($sv['deposits_volume'], $c) }}</td></tr>
        <tr><td>{{ __('documents.withdrawals_successful') }}</td><td class="num">{{ $sv['withdrawals_count'] }}</td><td class="num out">− {{ $money($sv['withdrawals_volume'], $c) }}</td></tr>
    </tbody>
</table>

<div class="sec">{{ __('documents.refunds') }}</div>
<table class="kv">
    <tr><td class="k">{{ __('documents.created') }}</td><td class="v">{{ $rf['count'] }}</td></tr>
    <tr><td class="k">{{ __('documents.successful') }}</td><td class="v">{{ $rf['successful'] }} · {{ $money($rf['volume'], $c) }}</td></tr>
    <tr><td class="k">{{ __('documents.failed_to_handle') }}</td><td class="v">@if ($rf['failed'] > 0)<span class="badge ko">{{ $rf['failed'] }}</span>@else 0 @endif</td></tr>
</table>
</body></html>
