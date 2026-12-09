@extends('landing.page')

@section('title', $article['title'])
@section('description', $article['summary'])

@section('content')
<nav aria-label="Breadcrumb" class="mb-6 text-sm text-slate-500 dark:text-slate-400">
    <a href="/help" class="hover:text-indigo-600">Help centre</a> <span aria-hidden="true">/</span> {{ $topic }}
</nav>
<article class="prose-page">
    <h1>{{ $article['title'] }}</h1>
    <p class="lead">{{ $article['summary'] }}</p>
    @if ($article['video'] !== null)
        <div class="my-6 aspect-video overflow-hidden rounded-xl border border-slate-200 dark:border-white/10">
            <iframe class="size-full" src="https://www.youtube-nocookie.com/embed/{{ $article['video'] }}" title="Video: {{ $article['title'] }}" loading="lazy" allow="encrypted-media; picture-in-picture" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>
        </div>
    @endif
    {!! $article['html'] !!}
</article>

@if ($related !== [])
    <aside class="mt-12 border-t border-slate-200 pt-8 dark:border-white/10">
        <h2 class="font-bold">More about {{ mb_strtolower($topic) }}</h2>
        <ul class="mt-3 space-y-2">
            @foreach ($related as $other)
                <li><a href="/help/{{ $other['slug'] }}" class="font-medium text-indigo-700 hover:underline dark:text-indigo-300">{{ $other['title'] }}</a></li>
            @endforeach
        </ul>
    </aside>
@endif

<p class="mt-12 rounded-xl bg-indigo-50 p-4 text-sm dark:bg-white/5">Still stuck? @if (config('schoolms.support.whatsapp') !== '')<a class="font-semibold text-indigo-700 underline dark:text-indigo-300" href="https://wa.me/{{ config('schoolms.support.whatsapp') }}" rel="noopener">Ask us on WhatsApp</a>@elseif (config('schoolms.support.email') !== '')Write to <a class="font-semibold text-indigo-700 underline dark:text-indigo-300" href="mailto:{{ config('schoolms.support.email') }}">{{ config('schoolms.support.email') }}</a>@else Ask your school's office.@endif</p>
@endsection
