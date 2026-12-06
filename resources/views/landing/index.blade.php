@php
    /** US cents → "$25" or "$262.20". */
    $usd = fn (?int $cents): string => $cents === null ? '' : '$'.($cents % 100 === 0 ? number_format(intdiv($cents, 100)) : number_format($cents / 100, 2));
    $limit = fn (?int $n): string => $n === null ? 'Unlimited' : number_format($n);
    /** A plan is free in a region when it has no price there (or a price of 0). */
    $free = fn (array $plan): bool => in_array($plan['prices'][$region]['monthly'], [null, 0], true);
@endphp
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>SchoolMS — School management for KG, primary, secondary and tuition centres</title>
    <meta name="description" content="Attendance, marks, report cards, fees, a parent portal and payroll in one simple app. Works on any phone, even offline. Start free.">
    <link rel="canonical" href="{{ url('/') }}">
    <meta property="og:type" content="website">
    <meta property="og:title" content="SchoolMS — run your school from one place">
    <meta property="og:description" content="Attendance, marks, report cards, fees and a parent portal. Works on any phone, even offline.">
    <meta property="og:url" content="{{ url('/') }}">
    <meta property="og:image" content="{{ url('/landing/dashboard-1600.webp') }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="theme-color" content="#4f46e5" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#0b0f19" media="(prefers-color-scheme: dark)">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">
    <link rel="preload" as="image" href="/landing/dashboard-800.webp" imagesrcset="/landing/dashboard-560.webp 560w, /landing/dashboard-800.webp 800w, /landing/dashboard-1600.webp 1600w" imagesizes="(min-width: 1024px) 640px, 92vw" fetchpriority="high">
    @vite(['resources/css/landing.css', 'resources/js/landing.ts'])
    <script type="application/ld+json">{!! json_encode([
        '@context' => 'https://schema.org',
        '@type' => 'SoftwareApplication',
        'name' => 'SchoolMS',
        'applicationCategory' => 'EducationalApplication',
        'operatingSystem' => 'Web, Android, iOS (installable web app)',
        'offers' => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'USD'],
    ], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
</head>
<body data-landing class="bg-slate-50 text-slate-900 antialiased dark:bg-[#0b0f19] dark:text-slate-100">
@include('landing.partials.header')

<main id="main" class="overflow-x-clip">
    {{-- Hero --}}
    <section class="relative overflow-hidden">
        <div class="hero-glow" aria-hidden="true"></div>
        <div class="relative mx-auto grid max-w-6xl items-center gap-12 px-5 pt-14 pb-20 lg:grid-cols-[1.05fr_1fr] lg:pt-20">
            <div>
                <p class="mb-4 inline-flex items-center gap-2 rounded-full border border-indigo-200 bg-white px-3 py-1 text-sm font-medium text-indigo-700 dark:border-indigo-400/30 dark:bg-white/5 dark:text-indigo-200">
                    <span class="size-2 rounded-full bg-emerald-500" aria-hidden="true"></span> Free for small schools
                </p>
                <h1 class="text-4xl font-extrabold tracking-tight text-balance sm:text-5xl lg:text-6xl">
                    Run your school <span class="text-indigo-600 dark:text-indigo-300">from one place.</span>
                </h1>
                <p class="mt-5 max-w-xl text-lg text-slate-600 dark:text-slate-300">
                    Attendance, marks, report cards, fees, a parent portal and payroll — for KG, primary, secondary and tuition centres. Works on any phone, even offline.
                </p>
                <div class="mt-8 flex flex-wrap gap-3">
                    <a href="/sign-up" class="rounded-xl bg-indigo-600 px-5 py-3 font-semibold text-white shadow-lg shadow-indigo-600/25 hover:bg-indigo-700">Start free</a>
                    @if ($demoUrl !== '')<a href="#demo" class="rounded-xl border border-slate-300 bg-white px-5 py-3 font-semibold hover:border-indigo-400 dark:border-white/15 dark:bg-white/5">Try the live demo</a>@endif
                </div>
                <p class="mt-4 text-sm text-slate-500 dark:text-slate-400">No card needed. Set up in 10 minutes.</p>
            </div>
            <div class="relative pb-10 lg:pb-0">
                <figure class="laptop">
                    <picture>
                        <source media="(prefers-color-scheme: dark)" srcset="/landing/dashboard-dark-560.webp 560w, /landing/dashboard-dark-800.webp 800w, /landing/dashboard-dark-1600.webp 1600w" sizes="(min-width: 1024px) 640px, 92vw">
                        <img src="/landing/dashboard-800.webp" srcset="/landing/dashboard-560.webp 560w, /landing/dashboard-800.webp 800w, /landing/dashboard-1600.webp 1600w" sizes="(min-width: 1024px) 640px, 92vw" width="800" height="500" alt="The owner's dashboard: students, attendance and fees at a glance" fetchpriority="high" decoding="async">
                    </picture>
                </figure>
                <figure class="phone absolute right-0 -bottom-2 w-[30%] min-w-28 sm:right-4 lg:-right-6 lg:-bottom-10">
                    <img src="/landing/attendance-390.webp" srcset="/landing/attendance-260.webp 260w, /landing/attendance-390.webp 390w, /landing/attendance-780.webp 780w" sizes="160px" width="390" height="844" alt="Taking attendance on a phone" loading="lazy" decoding="async">
                </figure>
            </div>
        </div>
    </section>

    @if ($trust !== null)
        <section aria-label="SchoolMS in numbers" class="border-y border-slate-200 bg-white py-6 dark:border-white/10 dark:bg-white/5">
            <div class="mx-auto flex max-w-6xl flex-wrap justify-center gap-x-12 gap-y-2 px-5 text-center">
                <p><span class="text-2xl font-bold">{{ number_format($trust['schools']) }}</span> <span class="text-slate-500 dark:text-slate-400">schools</span></p>
                <p><span class="text-2xl font-bold">{{ number_format($trust['people']) }}</span> <span class="text-slate-500 dark:text-slate-400">people use SchoolMS</span></p>
            </div>
        </section>
    @endif

    {{-- Modules --}}
    <section id="features" class="mx-auto max-w-6xl scroll-mt-20 px-5 py-20">
        <div class="reveal max-w-2xl">
            <h2 class="text-3xl font-bold tracking-tight sm:text-4xl">Everything a school needs</h2>
            <p class="mt-3 text-lg text-slate-600 dark:text-slate-300">Turn each part on or off. Start small and add more when you are ready.</p>
        </div>
        <ul class="mt-10 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
            @foreach ([
                ['Students & families', 'Records, siblings, documents, ID cards', 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 7a4 4 0 1 0 0 0.01M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75'],
                ['Attendance', 'By class or lesson, QR gate, staff check-in', 'M9 11l3 3L22 4M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11'],
                ['Timetable', 'Auto-build, clash checks, cover lessons', 'M8 2v4M16 2v4M3 10h18M5 4h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z'],
                ['Exams & report cards', 'Fast marks entry, grading, PDFs', 'M22 10L12 5 2 10l10 5 10-5zM6 12v5c3 3 9 3 12 0v-5'],
                ['Fees & receipts', 'Discounts, late fees, refunds, cash closing', 'M2 7h20v10H2zM12 12h.01M6 12h.01M18 12h.01'],
                ['Parent portal', 'Today, fees, results, diary, messages', 'M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2zM9 22V12h6v10'],
                ['Messages & notices', 'App, email, SMS, push', 'M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z'],
                ['Homework & quizzes', 'Online quizzes that mark themselves', 'M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z'],
                ['Payroll & leave', 'Payslips, allowances, leave requests', 'M12 1v22M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6'],
                ['Lesson plans & diary', 'Plans with approval, class diary', 'M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2zM22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z'],
                ['Dashboards & reports', 'Charts per role, Excel and PDF', 'M3 3v18h18M7 16l4-4 4 4 5-6'],
                ['Behaviour & surveys', 'Points, notes, quick surveys', 'M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20zM8 14s1.5 2 4 2 4-2 4-2M9 9h.01M15 9h.01'],
            ] as [$title, $text, $path])
                <li class="reveal card">
                    <svg class="size-6 text-indigo-600 dark:text-indigo-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $path }}"/></svg>
                    <h3 class="mt-3 font-semibold">{{ $title }}</h3>
                    <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">{{ $text }}</p>
                </li>
            @endforeach
        </ul>
    </section>

    {{-- Roles --}}
    <section id="roles" class="scroll-mt-20 bg-white py-20 dark:bg-white/[0.03]">
        <div class="mx-auto max-w-6xl px-5">
            <h2 class="reveal text-3xl font-bold tracking-tight sm:text-4xl">Made for everyone at school</h2>
            <div class="mt-8" data-tabs>
                <div role="tablist" aria-label="Roles" class="flex flex-wrap gap-2">
                    @foreach (['owner' => 'Owners', 'teacher' => 'Teachers', 'parent' => 'Parents', 'student' => 'Students'] as $key => $label)
                        <button type="button" role="tab" id="tab-{{ $key }}" aria-controls="panel-{{ $key }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}" tabindex="{{ $loop->first ? '0' : '-1' }}" class="tab">{{ $label }}</button>
                    @endforeach
                </div>
                @foreach ([
                    'owner' => ['See the whole school today: who came, who paid, which class needs help. Fraud alerts and a private activity log keep everyone honest.', ['Dashboards with live charts', 'Money in, money owed, cash closing', 'Insights: low attendance, falling marks', 'Plan & billing in one page'], 'money', false],
                    'teacher' => ['Take attendance in seconds, type marks like in Excel, and see your lessons for today in one tap.', ['Attendance by class or by lesson', 'Marks entry with keyboard and paste', 'Lesson plans and class diary', 'Homework and quizzes'], 'marks', false],
                    'parent' => ['One page per child: today, fees, results, homework and messages from the school — on any phone.', ['Fees and receipts', 'Report cards and results', 'Messages and notices', 'Simple view for every phone'], 'portal', true],
                    'student' => ['Lessons, homework, quizzes and results in one place. Quizzes mark themselves.', ['Today’s lessons', 'Homework and online quizzes', 'Attendance and results', 'Class diary'], 'student', true],
                ] as $key => [$text, $points, $shot, $isPhone])
                    <div role="tabpanel" id="panel-{{ $key }}" aria-labelledby="tab-{{ $key }}" class="mt-8 grid items-center gap-10 lg:grid-cols-2" @if (! $loop->first) hidden @endif>
                        <div>
                            <p class="text-lg text-slate-600 dark:text-slate-300">{{ $text }}</p>
                            <ul class="mt-6 space-y-3">
                                @foreach ($points as $point)
                                    <li class="flex gap-3"><svg class="mt-0.5 size-5 shrink-0 text-emerald-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M20 6L9 17l-5-5"/></svg>{{ $point }}</li>
                                @endforeach
                            </ul>
                        </div>
                        @if ($isPhone)
                            <figure class="phone mx-auto w-56"><img src="/landing/{{ $shot }}-390.webp" srcset="/landing/{{ $shot }}-260.webp 260w, /landing/{{ $shot }}-390.webp 390w, /landing/{{ $shot }}-780.webp 780w" sizes="224px" width="390" height="844" alt="SchoolMS on a phone, as {{ $key === 'parent' ? 'a parent' : 'a student' }} sees it" loading="lazy" decoding="async"></figure>
                        @else
                            <figure class="laptop"><img src="/landing/{{ $shot }}-800.webp" srcset="/landing/{{ $shot }}-560.webp 560w, /landing/{{ $shot }}-800.webp 800w, /landing/{{ $shot }}-1600.webp 1600w" sizes="(min-width: 1024px) 560px, 92vw" width="800" height="500" alt="SchoolMS as {{ $key === 'owner' ? 'an owner' : 'a teacher' }} sees it" loading="lazy" decoding="async"></figure>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- Key features --}}
    <section class="mx-auto max-w-6xl px-5 py-20">
        <h2 class="reveal text-3xl font-bold tracking-tight sm:text-4xl">Built for real schools</h2>
        <div class="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ([
                ['QR attendance', 'Students show their ID card at the gate. Parents get a message when a child is absent.'],
                ['Excel-like marks', 'Type, use the arrow keys or paste a whole column. Grades are worked out for you.'],
                ['Report cards', 'Beautiful PDF report cards with comments, ranks and your school’s logo.'],
                ['Fees & receipts', 'Invoices, part payments, discounts, late fees, refunds and a numbered receipt for every payment.'],
                ['Parent portal', 'Families see what matters, in a simple view that works on cheap phones.'],
                ['Works offline', 'Take attendance and marks with no internet. They are sent when the phone is back online.'],
                ['Phone-friendly', 'Install it like an app. No app store, no updates to wait for.'],
                ['Your calendar', 'Ethiopian or Gregorian calendar, your time zone, your currency and your school year.'],
                ['Ready for your language', 'Every screen is built for translation, right-to-left languages included.'],
            ] as [$title, $text])
                <div class="reveal card"><h3 class="font-semibold">{{ $title }}</h3><p class="mt-2 text-slate-600 dark:text-slate-400">{{ $text }}</p></div>
            @endforeach
        </div>
    </section>

    {{-- Insights --}}
    <section class="bg-indigo-600 py-20 text-white dark:bg-indigo-950">
        <div class="mx-auto grid max-w-6xl items-center gap-10 px-5 lg:grid-cols-2">
            <div class="reveal">
                <h2 class="text-3xl font-bold tracking-tight sm:text-4xl">Know what is happening, before it is a problem</h2>
                <p class="mt-4 text-lg text-indigo-100">Charts for every role, and short insights: students who miss school, marks that fall, fees that are late. Ready-made reports download as Excel or PDF.</p>
            </div>
            <figure class="laptop reveal"><img src="/landing/money-800.webp" srcset="/landing/money-560.webp 560w, /landing/money-800.webp 800w, /landing/money-1600.webp 1600w" sizes="(min-width: 1024px) 560px, 92vw" width="800" height="500" alt="Fees received per month and by class" loading="lazy" decoding="async"></figure>
        </div>
    </section>

    {{-- Security --}}
    <section class="mx-auto max-w-6xl px-5 py-20">
        <div class="reveal max-w-2xl">
            <h2 class="text-3xl font-bold tracking-tight sm:text-4xl">Safe for children’s data</h2>
            <p class="mt-3 text-lg text-slate-600 dark:text-slate-300">Every school’s data is kept apart, checked by automatic tests on every change.</p>
        </div>
        <ul class="mt-8 grid gap-3 sm:grid-cols-2">
            @foreach ([
                'Each school sees only its own data',
                'Documents and medical notes are private — never a public link',
                '2-step sign-in for staff, a short PIN for young students',
                'Roles and field rights: each person sees only what they need',
                'A tamper-proof activity log and a recycle bin',
                'Encrypted daily backups',
            ] as $point)
                <li class="reveal flex gap-3 rounded-xl border border-slate-200 bg-white p-4 dark:border-white/10 dark:bg-white/5"><svg class="mt-0.5 size-5 shrink-0 text-indigo-600 dark:text-indigo-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>{{ $point }}</li>
            @endforeach
        </ul>
    </section>

    {{-- Pricing --}}
    <section id="pricing" class="scroll-mt-20 bg-white py-20 dark:bg-white/[0.03]" data-pricing data-region="{{ $region }}">
        <div class="mx-auto max-w-6xl px-5">
            <div class="reveal text-center">
                <h2 class="text-3xl font-bold tracking-tight sm:text-4xl">Simple prices</h2>
                <p class="mt-3 text-lg text-slate-600 dark:text-slate-300">Start free. Pay per month, per term or per year. Prices in US dollars, fair for each part of the world.</p>
            </div>
            <div class="mt-8 flex flex-wrap items-center justify-center gap-4">
                <div role="radiogroup" aria-label="How often you pay" class="inline-flex rounded-xl bg-slate-100 p-1 dark:bg-white/10">
                    @foreach (['monthly' => 'Monthly', 'term' => 'Per term', 'yearly' => 'Yearly'] as $period => $label)
                        <button type="button" role="radio" aria-checked="{{ $period === 'monthly' ? 'true' : 'false' }}" data-period="{{ $period }}" class="period">{{ $label }}@if ($period === 'term') <span class="text-xs text-emerald-700 dark:text-emerald-300">−5%</span>@elseif ($period === 'yearly') <span class="text-xs text-emerald-700 dark:text-emerald-300">2 months free</span>@endif</button>
                    @endforeach
                </div>
                <label class="flex items-center gap-2 text-sm">Your region
                    <select data-region-select class="rounded-lg border border-slate-300 bg-white px-2 py-1.5 dark:border-white/15 dark:bg-slate-900">
                        <option value="A" @selected($region === 'A')>Higher income countries</option>
                        <option value="B" @selected($region === 'B')>Middle income countries</option>
                        <option value="C" @selected($region === 'C')>Other countries</option>
                    </select>
                </label>
            </div>
            <div class="mt-10 grid gap-5 lg:grid-cols-3">
                @foreach ($plans as $plan)
                    <article class="reveal flex flex-col rounded-2xl border p-6 {{ $plan['key'] === 'pro' ? 'border-indigo-500 shadow-xl shadow-indigo-600/10 ring-1 ring-indigo-500' : 'border-slate-200 dark:border-white/10' }}" data-plan="{{ json_encode(['prices' => $plan['prices'], 'packs' => $plan['packs']]) }}">
                        <h3 class="text-xl font-bold">{{ $plan['name'] }} @if ($plan['key'] === 'pro')<span class="ms-2 rounded-full bg-indigo-100 px-2 py-0.5 text-xs font-semibold text-indigo-700 dark:bg-indigo-400/20 dark:text-indigo-200">Recommended</span>@endif</h3>
                        <p class="mt-4"><span class="text-4xl font-extrabold" data-price>{{ $free($plan) ? '$0' : $usd($plan['prices'][$region]['monthly']) }}</span> <span class="text-slate-500 dark:text-slate-400" data-per>{{ $free($plan) ? 'free forever' : '/ month' }}</span></p>
                        <ul class="mt-6 space-y-2 text-sm">
                            <li>{{ $limit($plan['students']) }} students</li>
                            <li>{{ $limit($plan['branches']) }} {{ $plan['branches'] === 1 ? 'branch' : 'branches' }}</li>
                            <li>{{ $limit($plan['staff']) }} staff accounts</li>
                            @if ($plan['storage_gb'] !== null)<li>{{ $plan['storage_gb'] }} GB for files</li>@endif
                            @if ($plan['packs'][$region]['monthly'] !== null)<li data-pack>+500 students for <span data-pack-price>{{ $usd($plan['packs'][$region]['monthly']) }}</span> <span data-pack-per>/ month</span></li>@endif
                        </ul>
                        <a href="/sign-up" class="mt-auto block rounded-xl px-4 py-2.5 text-center font-semibold {{ $plan['key'] === 'pro' ? 'bg-indigo-600 text-white hover:bg-indigo-700' : 'border border-slate-300 hover:border-indigo-400 dark:border-white/15' }} mt-8">{{ $free($plan) ? 'Start free' : 'Start free, upgrade later' }}</a>
                    </article>
                @endforeach
            </div>
        </div>
    </section>

    {{-- 3 steps --}}
    <section class="mx-auto max-w-6xl px-5 py-20">
        <h2 class="reveal text-3xl font-bold tracking-tight sm:text-4xl">Up and running today</h2>
        <ol class="mt-10 grid gap-5 md:grid-cols-3">
            @foreach ([
                ['Sign up', 'Your school’s name, country and calendar. It takes a minute.'],
                ['Add your school', 'Classes, subjects and fees with the setup guide — or import students from Excel.'],
                ['Invite people', 'Teachers, parents and students sign in on their phones. Done.'],
            ] as $i => [$title, $text])
                <li class="reveal card"><span class="grid size-9 place-items-center rounded-full bg-indigo-600 font-bold text-white">{{ $i + 1 }}</span><h3 class="mt-4 font-semibold">{{ $title }}</h3><p class="mt-1 text-slate-600 dark:text-slate-400">{{ $text }}</p></li>
            @endforeach
        </ol>
    </section>

    @if ($demoUrl !== '')
        {{-- Live demo --}}
        <section id="demo" class="scroll-mt-20 bg-white py-20 dark:bg-white/[0.03]">
            <div class="mx-auto max-w-6xl px-5">
                <h2 class="reveal text-3xl font-bold tracking-tight sm:text-4xl">Try the live demo</h2>
                <p class="mt-3 max-w-2xl text-lg text-slate-600 dark:text-slate-300">A full demo school with a year of data. Sign in as anyone below, with the password <code class="rounded bg-slate-100 px-1.5 py-0.5 font-mono dark:bg-white/10">{{ $demoPassword }}</code>. It is reset every night and never sends real messages.</p>
                <ul class="mt-8 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ([
                        ['Owner', 'demo.owner'], ['Principal', 'demo.principal'], ['Accountant', 'demo.accountant'],
                        ['Teacher', 'demo.teacher1'], ['Parent', 'demo.parent'], ['Student', 'demo.student'],
                    ] as [$role, $login])
                        <li><a class="card flex items-center justify-between hover:border-indigo-400" href="{{ $demoUrl }}/sign-in?login={{ $login }}"><span><span class="block font-semibold">{{ $role }}</span><span class="font-mono text-sm text-slate-500 dark:text-slate-400">{{ $login }}</span></span><span aria-hidden="true">→</span></a></li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif

    {{-- FAQ --}}
    <section id="faq" class="mx-auto max-w-3xl scroll-mt-20 px-5 py-20">
        <h2 class="text-3xl font-bold tracking-tight sm:text-4xl">Questions</h2>
        <div class="mt-8 divide-y divide-slate-200 dark:divide-white/10">
            @foreach ([
                ['Is it really free?', 'Yes. The Free plan has no time limit. Pay only when your school grows past it or you want more features.'],
                ['Do parents need to install anything?', 'No. SchoolMS opens in the phone’s browser. They can add it to the home screen like an app.'],
                ['What if the internet is slow or off?', 'Teachers can take attendance and type marks offline. Everything is sent when the phone is back online.'],
                ['Can I bring my students from Excel?', 'Yes. Import students, parents and staff from an Excel or CSV file, with a check before anything is saved.'],
                ['Who can see our data?', 'Only your school, each person only what their role allows. SchoolMS support staff may access accounts only to give support and keep the service safe.'],
                ['How do we pay?', 'We send an invoice in US dollars. You pay by bank, mobile money or card, and we send a receipt.'],
                ['Can we leave?', 'Yes. Download your reports any time. When you close your school, its data is deleted for good after the time you choose.'],
            ] as [$q, $a])
                <details class="group py-4">
                    <summary class="flex cursor-pointer list-none items-center justify-between gap-4 font-semibold">{{ $q }}<span class="text-slate-400 transition group-open:rotate-45" aria-hidden="true">+</span></summary>
                    <p class="mt-3 text-slate-600 dark:text-slate-400">{{ $a }}</p>
                </details>
            @endforeach
        </div>
    </section>

    {{-- Final call to action --}}
    <section class="px-5 pb-20">
        <div class="reveal mx-auto max-w-6xl rounded-3xl bg-gradient-to-br from-indigo-600 to-violet-700 px-6 py-14 text-center text-white">
            <h2 class="text-3xl font-bold tracking-tight sm:text-4xl">Give your school one simple place</h2>
            <p class="mx-auto mt-3 max-w-xl text-lg text-indigo-100">Start free today. No card, no contract.</p>
            <div class="mt-8 flex flex-wrap justify-center gap-3">
                <a href="/sign-up" class="rounded-xl bg-white px-5 py-3 font-semibold text-indigo-700 hover:bg-indigo-50">Start free</a>
                @if ($whatsapp !== '')<a href="https://wa.me/{{ $whatsapp }}" rel="noopener" class="rounded-xl border border-white/40 px-5 py-3 font-semibold hover:bg-white/10">Ask us on WhatsApp</a>@endif
            </div>
        </div>
    </section>
</main>

@include('landing.partials.footer')
</body>
</html>
