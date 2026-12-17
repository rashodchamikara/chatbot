<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="csrf-token" content="{{ csrf_token() }}"><title>ChatNivo.ai · Account</title>
@vite(['resources/css/app.css', 'resources/js/app.js'])
<link rel="stylesheet" href="{{ asset('branding/chatnivo.css') }}?v=1"><link rel="icon" type="image/webp" href="{{ asset('branding/chatnivo.webp') }}"></head>
<body class="cn-auth"><a class="cn-auth-skip" href="#auth-main">Skip to form</a>
<div class="cn-auth-grid"><aside class="cn-auth-story"><a class="cn-logo-plate" href="{{ url('/') }}"><img src="{{ asset('branding/chatnivo.webp') }}" alt="ChatNivo.ai homepage"></a><div><span class="cn-kicker">OMNICHANNEL AI WORKSPACE</span><h1>Every conversation.<br>One intelligent workspace.</h1><p>Connect your customer channels, train AI assistants and bring your team into the conversation when it matters.</p><div class="cn-story-tags"><span>Unified inbox</span><span>AI assistants</span><span>Human handover</span></div></div><small>ChatNivo.ai · Customer engagement</small></aside>
<main id="auth-main" class="cn-auth-main"><div class="cn-auth-card"><a class="cn-auth-home" href="{{ url('/') }}">← Back to homepage</a><div class="cn-auth-mobile-logo"><img src="{{ asset('branding/chatnivo.webp') }}" alt="ChatNivo.ai"></div>{{ $slot }}</div><footer>© {{ date('Y') }} ChatNivo.ai</footer></main></div>
<script src="{{ asset('branding/chatnivo.js') }}?v=1" defer></script></body></html>