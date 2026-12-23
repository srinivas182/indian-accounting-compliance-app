@extends('mail.layout')
@section('body')
<p style="margin:0">Your sign-in code is</p>
<p style="font-size:34px;font-weight:bold;letter-spacing:6px;margin:8px 0">{{ $code }}</p>
<p style="margin:0">It works for 5 minutes, one time. We will never call you to ask for it.</p>
<p style="margin:16px 0 0;color:#5a6072">Did not ask for this? You can ignore this email. Nobody can sign in without the code.</p>
@endsection
