<!doctype html>
<html lang="{{ app()->getLocale() }}"><head><meta charset="utf-8"><title>{{ __('documents.monthly_report') }}</title>
@include('documents._style')
@php [$badge, $money] = \App\Support\DocHelpers::fns(); $c = $r['currency']; @endphp
</head><body>
<div class="band">
    <div class="brand">My<span>Wallet</span> · {{ __('documents.monthly_report') }}</div>
    <div class="sub">{{ ucfirst($start->locale(app()->getLocale())->translatedFormat('F Y')) }} · {{ __('documents.generated_on', ['date' => now()->format('d/m/Y H:i')]) }}</div>
</div>

<h2>{{ __('documents.users') }}</h2>
<table class="kv">
    <tr><td>{{ __('documents.new_users') }}</td><td><b>{{ $r['users']['new'] }}</b></td></tr>
    <tr><td>{{ __('documents.total_users') }}</td><td>{{ $r['users']['total_end_of_period'] }}</td></tr>
</table>

<h2>{{ __('documents.transfers') }}</h2>
<table class="kv">
    <tr><td>{{ __('documents.transfers_started') }}</td><td>{{ $r['transfers']['count'] }}</td></tr>
    <tr><td>{{ __('documents.successful') }}</td><td><b>{{ $r['transfers']['successful'] }}</b></td></tr>
    <tr><td>{{ __('documents.failed_or_expired') }}</td><td>{{ $r['transfers']['failed_or_expired'] }}</td></tr>
    <tr><td>{{ __('documents.refunded') }}</td><td>{{ $r['transfers']['refunded'] }}</td></tr>
    <tr><td>{{ __('documents.volume_successful') }}</td><td><b>{{ $money($r['transfers']['volume'], $c) }}</b></td></tr>
    <tr><td>{{ __('documents.fees_collected') }}</td><td>{{ $money($r['transfers']['fees'], $c) }}</td></tr>
</table>

<h2>{{ __('documents.savings') }}</h2>
<table class="kv">
    <tr><td>{{ __('documents.new_savings') }}</td><td>{{ $r['savings']['new_accounts'] }}</td></tr>
    <tr><td>{{ __('documents.deposits_successful') }}</td><td>{{ $r['savings']['deposits_count'] }} · {{ $money($r['savings']['deposits_volume'], $c) }}</td></tr>
    <tr><td>{{ __('documents.withdrawals_successful') }}</td><td>{{ $r['savings']['withdrawals_count'] }} · {{ $money($r['savings']['withdrawals_volume'], $c) }}</td></tr>
    <tr><td>{{ __('documents.outstanding') }}</td><td><b>{{ $money($r['savings']['outstanding_balance_now'], $c) }}</b></td></tr>
</table>

<h2>{{ __('documents.refunds') }}</h2>
<table class="kv">
    <tr><td>{{ __('documents.created') }}</td><td>{{ $r['refunds']['count'] }}</td></tr>
    <tr><td>{{ __('documents.successful') }}</td><td>{{ $r['refunds']['successful'] }} · {{ $money($r['refunds']['volume'], $c) }}</td></tr>
    <tr><td>{{ __('documents.failed_to_handle') }}</td><td>{{ $r['refunds']['failed'] }}</td></tr>
</table>
<div class="foot">{{ __('documents.report_footer') }}</div>
</body></html>
