@php
    // The last word of APP_NAME is shown in orange.
    $words = explode(' ', trim(config('app.name')));
    $last = array_pop($words);
    $first = implode(' ', $words);
@endphp
<a class="brand" href="{{ $href }}"><i><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 11v8a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-8"/><path d="M4.5 4h15L22 9a2.5 2.5 0 0 1-5 0 2.5 2.5 0 0 1-5 0 2.5 2.5 0 0 1-5 0 2.5 2.5 0 0 1-5 0z"/><path d="M9.5 20v-5h5v5"/></svg></i><span>{{ $first }} <b>{{ $last }}</b></span></a>
