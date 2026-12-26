@extends('mail.layout')
@section('body')
<p style="font-size:20px;font-weight:bold;margin:0 0 8px">{{ $note->title }}</p>
@foreach ($note->lines as $line)
<p style="margin:0 0 8px">{{ $line }}</p>
@endforeach
@if ($note->url)
<p style="margin:20px 0 0"><a href="{{ $note->url }}" style="display:inline-block;background:#4131d6;color:#fff;text-decoration:none;font-weight:bold;padding:12px 20px;border-radius:10px">{{ $note->button }}</a></p>
@endif
@endsection
