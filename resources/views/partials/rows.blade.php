@foreach ($logEntries as $entry)
    @include('loglens::partials.entry', ['entry' => $entry])
@endforeach
