<x-app-layout>
    <x-slot name="header"><div class="flex flex-wrap items-center justify-between gap-3"><div><p class="text-sm text-slate-500">Billing &amp; subscriptions</p><h1 class="text-2xl font-semibold text-slate-900">{{ $heading }}</h1></div>@if(auth()->user()->isSuperAdmin())<a href="{{ route('admin.system.billing.subscriptions.index') }}">All subscriptions</a>@endif</div></x-slot>
    <style>
        .bs{max-width:1200px;margin:auto;padding:24px 16px;font-size:14px;color:#193047}.bs-card{padding:20px;border:1px solid #dbe4eb;border-radius:14px;background:#fff;margin-bottom:16px}.bs h2{font-size:18px;font-weight:650;margin-bottom:12px}.bs-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px}.bs label{font-weight:600;display:block;margin-bottom:5px}.bs input,.bs select,.bs textarea{width:100%;border:1px solid #bccbd7;border-radius:8px;padding:9px;color:#193047;background:white}.bs-btn{display:inline-block;border-radius:8px;background:#17637a;color:white;padding:9px 14px;text-decoration:none;font-weight:600}.bs-muted{color:#53687b}.bs-table{overflow-x:auto}.bs table{border-collapse:collapse;width:100%;min-width:520px}.bs th,.bs td{text-align:left;border-bottom:1px solid #e2e8f0;padding:10px;vertical-align:top}.bs th{background:#f4f7fa;font-size:12px}.bs-notice{background:#eefaf5;border:1px solid #b0d6c2;padding:12px;border-radius:8px;margin-bottom:16px}.bs-error{background:#fff1f1;border-color:#e5b5b5}.bs-warn{color:#a34b13;font-weight:600}.bs small{display:block;color:#53687b;margin-top:4px}.bs .bs-row{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-top:12px}.bs :focus-visible{outline:2px solid #17637a;outline-offset:2px}
    </style>
    <div class="bs">
        @if(session('success'))<div class="bs-notice" role="status">{{ session('success') }}</div>@endif
        @if($errors->any())<div class="bs-notice bs-error" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
        @yield('subscription-content')
    </div>
</x-app-layout>
