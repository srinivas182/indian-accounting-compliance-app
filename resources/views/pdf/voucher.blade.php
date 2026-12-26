@extends('pdf.layout')
@section('body')
<div class="box">
<table>
<tr>
<td style="padding-left:0"><h1>{{ $shows['company'] }}</h1>@if ($shows['address'])<p class="quiet">{{ $shows['address'] }}</p>@endif @if ($shows['gstin'])<p class="quiet">GSTIN {{ $shows['gstin'] }}</p>@endif</td>
<td class="right nowrap" style="padding-right:0"><h2>Payment voucher</h2><p>No. <strong>{{ $number }}</strong></p><p>Paid on <strong>{{ $dated }}</strong></p><p>Voucher made on <strong>{{ $madeOn }}</strong></p></td>
</tr>
</table>
@if ($ended)<p><span class="stamp">{{ $ended }}</span></p>@endif
<p style="margin-top:14px" class="big">{{ $shows['amount'] }}</p>
<p>{{ $shows['in_words'] }}</p>
<table class="lines" style="margin-top:14px">
@foreach (['Paid to' => 'paid_to', 'For' => 'for', 'Details' => 'purpose', 'Paid by' => 'paid_by', 'Way of payment' => 'paid_how', 'Payment reference' => 'reference', 'Why there is no bill' => 'why_no_bill', 'Approved by' => 'approved_by', 'Approved on' => 'approved_on'] as $label => $key)
@if (filled($shows[$key] ?? null))
<tr><td class="quiet" style="width:32%">{{ $label }}</td><td><strong>{{ $shows[$key] }}</strong></td></tr>
@endif
@endforeach
</table>
<table style="margin-top:52px">
<tr><td style="width:45%;border-top:1px solid #13151c">Received by</td><td></td><td style="width:35%;border-top:1px solid #13151c">For {{ $shows['company'] }}</td></tr>
</table>
</div>
<p class="quiet" style="margin-top:10px">Made on a computer by {{ config('app.name') }}.</p>
@endsection
