{!! $note->title !!}

@foreach ($note->lines as $line)
{!! $line !!}
@endforeach
@if ($note->url)

{!! $note->button !!}: {!! $note->url !!}
@endif
