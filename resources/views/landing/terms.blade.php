@extends('landing.page')

@section('title', 'Terms of use')
@section('description', 'The simple rules for using SchoolMS.')

@section('content')
<article class="prose-page">
    <h1>Terms of use</h1>
    <p class="lead">Last updated {{ $updated }}. These are the simple rules for using SchoolMS, run by {{ $company['name'] }}.</p>

    <h2>Your account</h2>
    <p>The person who signs up a school is its owner. The owner is responsible for who gets an account and what they can see. Keep passwords safe and tell us at once if you think an account is misused.</p>

    <h2>Your data</h2>
    <p>Your school owns its data. You may download your reports at any time. You must have the right to store the data you add, including permission from families where your law asks for it. See the <a href="/privacy">privacy policy</a>.</p>

    <h2>Fair use</h2>
    <p>Do not use SchoolMS to break the law, to send spam, to harm others or to attack the service.</p>

    <h2>Plans and payment</h2>
    <p>The Free plan has no time limit. Paid plans are billed in US dollars for the period you choose. If a payment is late, the school may move to the Free plan or to read-only use until it is paid. Prices may change; changes start at your next period.</p>

    <h2>Support access</h2>
    <p>SchoolMS support staff may access your account only to give support, fix problems or keep the service safe. Each access is recorded.</p>

    <h2>Service</h2>
    <p>We work hard to keep SchoolMS available and safe, with daily backups. Sometimes we need short maintenance; we tell you before when we can. We are not responsible for losses caused by things outside our control.</p>

    <h2>Closing a school</h2>
    <p>You can ask to close your school at any time. Its data is deleted for good after the time agreed with you; you get an email a week before.</p>

    <h2>Changes</h2>
    <p>If we change these terms, we update the date above and tell schools about big changes.</p>

    <h2>Contact</h2>
    <p>@if ($company['email'] !== '')Write to <a href="mailto:{{ $company['email'] }}">{{ $company['email'] }}</a>.@else Use the help page to contact us.@endif</p>
</article>
@endsection
