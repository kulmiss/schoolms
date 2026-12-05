@extends('landing.page')

@section('title', 'Help centre')
@section('description', 'Short guides for school owners, office staff, teachers, parents and students.')

@section('content')
<h1 class="text-3xl font-extrabold tracking-tight sm:text-4xl">Help centre</h1>
<p class="mt-3 text-lg text-slate-600 dark:text-slate-400">Short guides for owners, office staff, teachers, parents and students.</p>

<label class="mt-8 block">
    <span class="sr-only">Search the help</span>
    <input type="search" data-help-search placeholder="Search the help…" class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 dark:border-white/15 dark:bg-white/5">
</label>
<p data-help-empty hidden class="mt-6 text-slate-600 dark:text-slate-400">Nothing found. Try other words, or ask us.</p>

@foreach ($topics as $key => $label)
    @if (! empty($byTopic[$key]))
        <section class="mt-10" data-help-topic>
            <h2 class="text-xl font-bold">{{ $label }}</h2>
            <ul class="mt-4 grid gap-3">
                @foreach ($byTopic[$key] as $article)
                    <li data-help-item data-text="{{ mb_strtolower($article['title'].' '.$article['summary']) }}">
                        <a href="/help/{{ $article['slug'] }}" class="card block hover:border-indigo-400">
                            <span class="block font-semibold">{{ $article['title'] }}</span>
                            <span class="mt-1 block text-sm text-slate-600 dark:text-slate-400">{{ $article['summary'] }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
@endforeach
@endsection
