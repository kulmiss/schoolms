@extends('landing.page')

@section('title', 'Privacy policy')
@section('description', 'How SchoolMS keeps school, student and family data private and safe.')

@section('content')
<article class="prose-page">
    <h1>Privacy policy</h1>
    <p class="lead">Last updated {{ $updated }}. In short: your school owns its data. We keep it safe, we do not sell it, and we use it only to run SchoolMS for you.</p>

    <h2>Who we are</h2>
    <p>SchoolMS is run by {{ $company['name'] }}@if ($company['address'] !== ''), {{ $company['address'] }}@endif. For privacy questions write to @if ($company['email'] !== '')<a href="mailto:{{ $company['email'] }}">{{ $company['email'] }}</a>@else us through the help page @endif.</p>

    <h2>Who controls the data</h2>
    <p>Each school decides what it stores about its students, families and staff, and who can see it. The school is responsible for that data. SchoolMS processes it for the school, only to provide the service.</p>

    <h2>What we store</h2>
    <ul>
        <li>Account details: name, sign-in name, email or phone, and a protected (hashed) password.</li>
        <li>School records the school adds: students, families, staff, attendance, marks, fees, messages and files.</li>
        <li>Technical logs: sign-ins, errors and an activity log, to keep the service safe.</li>
    </ul>

    <h2>How we keep it safe</h2>
    <ul>
        <li>Every school’s data is kept apart. Automatic tests check this on every change.</li>
        <li>Documents, medical notes and photos are private files, never public links.</li>
        <li>Connections are encrypted (HTTPS). Backups are encrypted.</li>
        <li>People see only what their role allows. Important actions are written to an activity log.</li>
    </ul>

    <h2>Support access</h2>
    <p>SchoolMS support staff may access a school’s account only to give support, fix problems or keep the service safe. Each such access is recorded in a log.</p>

    <h2>Messages</h2>
    <p>The school decides which emails, SMS and app messages it sends. We send our own emails only about the account, billing and the service.</p>

    <h2>Sharing</h2>
    <p>We do not sell data or use it for advertising. We use trusted providers only to run the service (hosting, email, SMS, payments), and only for that purpose.</p>

    <h2>How long we keep data</h2>
    <p>While the school uses SchoolMS. When a school is closed, its data is deleted for good after the time agreed with the school; the school gets an email a week before.</p>

    <h2>Your rights</h2>
    <p>To see, correct or delete your data, ask your school first. You can also write to us.</p>

    <h2>Cookies</h2>
    <p>We use only the cookies needed to sign in and keep you safe. No advertising or tracking cookies.</p>

    <h2>Changes</h2>
    <p>If we change this policy, we update the date above and tell schools about big changes.</p>
</article>
@endsection
