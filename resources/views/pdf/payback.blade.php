@extends('pdf.layout')
@section('body')
<table>
<tr>
<td style="padding-left:0"><h1>{{ $company->name }}</h1>@if ($company->address)<p class="quiet">{{ $company->address }}</p>@endif</td>
<td class="right nowrap" style="padding-right:0"><h2>Pay-back slip</h2><p>No. <strong>{{ $payback->number }}</strong></p><p>Date <strong>{{ $payback->dated->format('j F Y') }}</strong></p></td>
</tr>
</table>
@if ($payback->cancelled_at)<p><span class="stamp">Cancelled</span></p>@endif
<p style="margin-top:14px">Paid to <strong>{{ $person }}</strong></p>
<p class="big">{{ App\Support\Money\Rupees::format($payback->paid_paise) }}</p>
<p>{{ $words }}</p>
<p class="quiet">{{ collect([$how, $payback->reference])->filter()->join(', ') }}</p>
<table class="lines" style="margin-top:16px">
<tr><th>Date</th><th>Paid to</th><th>For</th><th class="right">Amount</th></tr>
@foreach ($items as $item)
<tr><td class="nowrap">{{ $item['date'] }}</td><td>{{ $item['to'] }}</td><td>{{ $item['for'] }}</td><td class="right nowrap">{{ $item['amount'] }}</td></tr>
@endforeach
<tr><td colspan="3" class="right"><strong>Expenses settled</strong></td><td class="right nowrap"><strong>{{ App\Support\Money\Rupees::format($payback->total_paise) }}</strong></td></tr>
@if ($payback->from_advance_paise !== 0)
<tr><td colspan="3" class="right">{{ $payback->from_advance_paise > 0 ? 'Less: cash already given' : 'Add: spent more than the cash given' }}</td><td class="right nowrap">{{ App\Support\Money\Rupees::format(abs($payback->from_advance_paise)) }}</td></tr>
@endif
<tr><td colspan="3" class="right"><strong>Paid now</strong></td><td class="right nowrap"><strong>{{ App\Support\Money\Rupees::format($payback->paid_paise) }}</strong></td></tr>
</table>
<p class="quiet" style="margin-top:12px">These expenses are already in the company's records. This slip is not a second expense.</p>
@endsection
