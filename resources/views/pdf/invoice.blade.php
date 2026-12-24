@extends('pdf.layout')
@section('body')
@if ($draft)<p><span class="stamp">Draft. Not an invoice yet</span></p>@endif
<table>
<tr>
<td style="padding-left:0;width:58%"><h1>{{ $seller['name'] }}</h1>
<p class="quiet">{{ $seller['address'] }}</p>
@if ($seller['gstin'])<p>GSTIN <strong>{{ $seller['gstin'] }}</strong></p>@endif
@if (! $seller['gstin'] && $seller['pan'])<p>PAN {{ $seller['pan'] }}</p>@endif
<p>State {{ $seller['state'] }} ({{ $seller['state_code'] }})</p>
@if ($seller['iec'])<p>IEC {{ $seller['iec'] }}</p>@endif</td>
<td class="right" style="padding-right:0"><h1>{{ $title }}</h1>
<p>No. <strong>{{ $number ?? 'given when final' }}</strong></p>
<p>Date <strong>{{ $dated }}</strong></p>
@if ($due)<p>Pay by <strong>{{ $due }}</strong></p>@endif
@if ($po)<p>Your order no. {{ $po }}</p>@endif
@if ($against)<p>Against invoice <strong>{{ $against['number'] }}</strong> of {{ $against['dated'] }}</p>@endif</td>
</tr>
</table>
<table style="margin-top:14px">
<tr>
<td style="padding-left:0;width:58%"><p class="quiet">Bill to</p><p><strong>{{ $buyer['name'] }}</strong></p><p>{{ $buyer['address'] }}</p>
@if ($buyer['state'])<p>State {{ $buyer['state'] }} ({{ $buyer['state_code'] }})</p>@else<p>{{ $country }}</p>@endif
@if ($buyer['gstin'])<p>GSTIN <strong>{{ $buyer['gstin'] }}</strong></p>@endif</td>
<td class="right" style="padding-right:0">@if ($seller['gstin'])<p class="quiet">Place of supply</p><p><strong>{{ $place_of_supply }}</strong></p>@endif
@if ($lut)<p class="quiet">LUT number</p><p><strong>{{ $lut }}</strong></p>@endif</td>
</tr>
</table>
<table class="lines" style="margin-top:14px">
<tr><th>Description</th>@if ($hasCodes)<th>SAC</th>@endif<th class="right">Qty</th><th class="right">Rate</th>@if ($hasTax)<th class="right">GST</th>@endif<th class="right">Amount</th></tr>
@foreach ($lines as $line)
<tr><td>{{ $line['description'] }}</td>@if ($hasCodes)<td>{{ $line['sac'] }}</td>@endif<td class="right nowrap">{{ $line['quantity'] }}</td><td class="right nowrap">{{ $line['rate'] }}</td>@if ($hasTax)<td class="right">{{ $line['gst'] }}</td>@endif<td class="right nowrap">{{ $line['net'] }}</td></tr>
@endforeach
</table>
<table style="margin-top:6px">
<tr><td style="width:52%;padding-left:0">
<p class="quiet">Amount in words</p><p><strong>{{ $words }}</strong></p>
@if ($inRupees)<p class="quiet" style="margin-top:6px">In rupees: {{ $inRupees['total'] }}, at ₹{{ $inRupees['rate'] }} for 1 unit</p>@endif
@if ($reason)<p style="margin-top:6px">Reason: {{ $reason }}</p>@endif
</td><td style="padding-right:0">
<table>
@foreach ($sums as [$name, $amount])<tr><td class="right" style="padding:3px 8px">{{ $name }}</td><td class="right nowrap" style="padding:3px 8px">{{ $amount }}</td></tr>@endforeach
<tr><td class="right" style="border-top:1px solid #13151c"><strong>Total</strong></td><td class="right nowrap" style="border-top:1px solid #13151c"><strong style="font-size:14px">{{ $total }}</strong></td></tr>
</table></td></tr>
</table>
@if ($wording)<p style="margin-top:10px"><strong>{{ $wording }}</strong></p>@endif
<table style="margin-top:18px">
<tr><td style="width:58%;padding-left:0">
@if ($bank !== [])<p class="quiet">Pay to</p>
@foreach (['bank_holder' => 'Name', 'bank_name' => 'Bank', 'bank_account' => 'Account', 'bank_ifsc' => 'IFSC', 'upi_id' => 'UPI', 'usd_holder' => 'Name', 'usd_bank' => 'Bank', 'usd_account' => 'Account', 'usd_swift' => 'SWIFT', 'usd_address' => 'Bank address'] as $key => $label)
@if (filled($bank[$key] ?? null))<p>{{ $label }}: <strong>{{ $bank[$key] }}</strong></p>@endif
@endforeach
@endif
@if ($notes)<p style="margin-top:8px">{{ $notes }}</p>@endif
</td><td class="right" style="padding-right:0"><p>For {{ $seller['name'] }}</p><p style="margin-top:44px">{{ $signatory ?: 'Authorised signatory' }}</p></td></tr>
</table>
@endsection
