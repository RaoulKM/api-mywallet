<!doctype html>
<html lang="{{ app()->getLocale() }}"><head><meta charset="utf-8"><title>{{ __('documents.statement') }} MyWallet</title>
@include('documents._style')
@php
    [$badge, $money] = \App\Support\DocHelpers::fns();
    $cur = $items->first()['currency'] ?? ($savings->first()->currency ?? config('mywallet.currency'));
    $ok = $items->where('status', 'successful');
    $credits = $ok->where('direction', 'in')->sum('amount');
    $debits = $ok->where('direction', 'out')->sum(fn ($i) => $i['amount'] + $i['fee']);
    $f = \Carbon\Carbon::parse($from)->format('d/m/Y'); $t = \Carbon\Carbon::parse($to)->format('d/m/Y');
@endphp
</head><body>
@include('documents._footer', ['footText' => __('documents.statement_footer', ['date' => now()->format('d/m/Y H:i')])])
@include('documents._logos')

<div class="doc-head">
    <div class="kicker">{{ __('documents.statement') }}</div>
    <div class="doc-title">{{ $user->full_name }}</div>
    <div class="doc-sub">{{ $user->phone }} · {{ __('documents.statement_period', ['from' => $f, 'to' => $t]) }}</div>
</div>

<table class="tiles"><tr>
    <td class="tile dark" style="width:34%">
        <div class="tl">{{ __('documents.savings_total') }}</div>
        <div class="tv">{{ $money($savings->sum('balance'), $cur) }}</div>
        <div class="ts">{{ trans_choice('documents.n_savings', $savings->count(), ['n' => $savings->count()]) }}</div>
    </td>
    <td class="tile" style="width:22%">
        <div class="tl">{{ __('documents.operations') }}</div>
        <div class="tv">{{ $items->count() }}</div>
        <div class="ts">{{ $ok->count() }} {{ __('documents.successful_lc') }}</div>
    </td>
    <td class="tile" style="width:22%">
        <div class="tl">{{ __('documents.total_credits') }}</div>
        <div class="tv" style="color:#0B6B3F">+ {{ $money($credits, $cur) }}</div>
    </td>
    <td class="tile" style="width:22%">
        <div class="tl">{{ __('documents.total_debits') }}</div>
        <div class="tv">− {{ $money($debits, $cur) }}</div>
    </td>
</tr></table>

@if ($savings->isNotEmpty())
    <div class="sec">{{ __('documents.active_savings') }}</div>
    <table class="kv">
        @foreach ($savings as $s)
            <tr><td class="k">{{ $s->name }} <span class="muted">· {{ __('statuses.savings_type.'.$s->type) }}</span></td><td class="v"><b>{{ $money($s->balance, $s->currency) }}</b></td></tr>
        @endforeach
    </table>
@endif

<div class="sec">{{ __('documents.operations') }}</div>
<table class="grid">
    <thead><tr>
        <th style="width:15%">{{ __('documents.date') }}</th>
        <th>{{ __('documents.label') }}</th>
        <th style="width:15%">{{ __('documents.status') }}</th>
        <th class="num" style="width:16%">{{ __('documents.debit') }}</th>
        <th class="num" style="width:16%">{{ __('documents.credit') }}</th>
    </tr></thead>
    <tbody>
    @forelse ($items as $i)
        @php [$cls, $lbl] = $badge($i['status']); @endphp
        <tr class="{{ $loop->even ? 'z' : '' }}">
            <td>{{ $i['created_at']->format('d/m/Y') }}<br><span class="muted">{{ $i['created_at']->format('H:i') }}</span></td>
            <td>{{ $i['label'] }}<br><span class="muted">{{ $i['reference'] }}</span></td>
            <td><span class="badge {{ $cls }}">{{ $lbl }}</span></td>
            <td class="num out">{{ $i['direction'] === 'out' ? '− '.$money($i['amount'] + $i['fee'], $i['currency']) : '' }}</td>
            <td class="num in">{{ $i['direction'] === 'in' ? '+ '.$money($i['amount'], $i['currency']) : '' }}</td>
        </tr>
    @empty
        <tr><td colspan="5" class="muted" style="text-align:center; padding:18px">{{ __('documents.no_operations') }}</td></tr>
    @endforelse
    </tbody>
</table>
<div class="note">{{ __('documents.statement_note') }}</div>
</body></html>
