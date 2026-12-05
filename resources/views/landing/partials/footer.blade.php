@php
    $whatsapp = (string) config('schoolms.support.whatsapp');
    $supportEmail = (string) config('schoolms.support.email');
@endphp
<footer class="border-t border-slate-200 py-10 text-sm text-slate-600 dark:border-white/10 dark:text-slate-400">
    <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-4 px-5">
        <p>© {{ now()->year }} SchoolMS</p>
        <nav aria-label="Footer" class="flex flex-wrap gap-x-5 gap-y-2">
            <a href="/help" class="hover:text-indigo-600">Help</a>
            <a href="/privacy" class="hover:text-indigo-600">Privacy</a>
            <a href="/terms" class="hover:text-indigo-600">Terms</a>
            @if ($supportEmail !== '')<a href="mailto:{{ $supportEmail }}" class="hover:text-indigo-600">{{ $supportEmail }}</a>@endif
            @if ($whatsapp !== '')<a href="https://wa.me/{{ $whatsapp }}" rel="noopener" class="hover:text-indigo-600">WhatsApp</a>@endif
            <a href="/sign-in" class="hover:text-indigo-600">Sign in</a>
        </nav>
    </div>
</footer>

@if ($whatsapp !== '')
    <a href="https://wa.me/{{ $whatsapp }}" rel="noopener" class="fixed right-4 bottom-4 z-40 grid size-14 place-items-center rounded-full bg-[#25d366] text-white shadow-lg hover:scale-105" aria-label="Chat with SchoolMS on WhatsApp">
        <svg class="size-7" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2zm0 18.2a8.2 8.2 0 0 1-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8-.2-.1-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.3-.4.2-.4.7-1.3.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.2 5.2 5.2 0 0 0 1.1 2.7 11.9 11.9 0 0 0 4.6 4c1.7.7 2.3.8 3.2.7.5-.1 1.5-.6 1.7-1.2.2-.6.2-1.1.2-1.2-.1-.1-.3-.2-.5-.3z"/></svg>
    </a>
@endif
