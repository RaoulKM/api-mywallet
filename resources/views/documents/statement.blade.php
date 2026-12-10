<!doctype html>
<html lang="{{ app()->getLocale() }}"><head><meta charset="utf-8"><title>{{ __('documents.statement') }} MyWallet</title>
@include('documents._style')
@php [$badge, $money] = \App\Support\DocHelpers::fns(); @endphp
</head><body>
<div class="band">
    <div class="brand">My<span>Wallet</span></div>
    <div class="sub">{{ __('documents.statement_period', ['from' => \Carbon\Carbon::parse($from)->format('d/m/Y'), 'to' => \Carbon\Carbon::parse($to)->format('d/m/Y')]) }}</div>
</div>

<table class="kv" style="margin-top:12px">
    <tr><td>{{ __('documents.holder') }}</td><td><b>{{ $user->full_name }}</b></td></tr>
    <tr><td>{{ __('documents.phone') }}</td><td>{{ $user->phone }}</td></tr>
    <tr><td>{{ __('documents.active_savings') }}</td><td>
        @forelse ($savings as $s){{ $s->name }} : {{ $money($s->balance, $s->currency) }}@if (! $loop->last)<br>@endif
        @empty — @endforelse
    </td></tr>
</table>

<h2>{{ __('documents.operations') }} ({{ $items->count() }})</h2>
<table>
    <thead><tr><th>{{ __('documents.date') }}</th><th>{{ __('documents.reference') }}</th><th>{{ __('documents.label') }}</th><th>{{ __('documents.status') }}</th><th class="right">{{ __('documents.debit') }}</th><th class="right">{{ __('documents.credit') }}</th></tr></thead>
    <tbody>
    @forelse ($items as $i)
        @php [$cls, $lbl] = $badge($i['status']); @endphp
        <tr>
            <td>{{ $i['created_at']->format('d/m/Y H:i') }}</td>
            <td class="muted">{{ $i['reference'] }}</td>
            <td>{{ $i['label'] }}</td>
            <td><span class="badge {{ $cls }}">{{ $lbl }}</span></td>
            <td class="right">{{ $i['direction'] === 'out' ? $money($i['amount'] + $i['fee'], $i['currency']) : '' }}</td>
            <td class="right">{{ $i['direction'] === 'in' ? $money($i['amount'], $i['currency']) : '' }}</td>
        </tr>
    @empty
        <tr><td colspan="6" class="muted">{{ __('documents.no_operations') }}</td></tr>
    @endforelse
    </tbody>
</table>
<div class="foot">{{ __('documents.statement_footer', ['date' => now()->format('d/m/Y H:i')]) }}</div>
</body></html>
