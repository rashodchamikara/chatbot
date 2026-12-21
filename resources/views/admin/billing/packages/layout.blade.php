<x-app-layout>
    <x-slot name="header"><div class="flex flex-wrap items-center justify-between gap-3"><div><p class="text-sm text-slate-500">System administration / Billing</p><h1 class="text-2xl font-semibold text-slate-900">{{ $heading }}</h1></div><a class="bp-link" href="{{ route('admin.system.billing.packages.index') }}">All packages</a></div></x-slot>
    @push('styles')
    <style>
    .bp{max-width:1200px;margin:auto;padding:24px 16px;color:#182b3d;font-size:14px}.bp-card{background:white;border:1px solid #dbe4eb;border-radius:14px;padding:20px;margin-bottom:20px}.bp h2{font-size:18px;font-weight:650;margin-bottom:12px}.bp p{margin-bottom:8px}.bp-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px}.bp label{display:block;font-weight:600;margin-bottom:5px}.bp input:not([type=checkbox]),.bp select,.bp textarea{width:100%;border:1px solid #bbcbd6;border-radius:8px;padding:9px;background:white;color:#182b3d}.bp select[multiple]{min-height:170px}.bp small{display:block;color:#526575;margin-top:4px}.bp table{width:100%;border-collapse:collapse;min-width:540px}.bp th,.bp td{padding:12px;text-align:left;border-bottom:1px solid #e2e8f0;vertical-align:top}.bp th{background:#f4f7fa;font-size:12px;text-transform:uppercase}.bp-scroll{overflow-x:auto}.bp-actions{display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin:12px 0}.bp-btn,.bp-link{display:inline-flex;align-items:center;justify-content:center;padding:9px 14px;border-radius:8px;font-weight:600;border:1px solid #b8c8d3;background:white;color:#24435a;text-decoration:none}.bp-btn-primary{background:#17637a;color:white;border-color:#17637a}.bp-danger{color:#a12424}.bp-status{display:inline-block;background:#edf3f6;border-radius:6px;padding:4px 8px;font-size:12px}.bp-notice{padding:14px;border:1px solid #9bc9b6;background:#eefaf5;border-radius:9px;margin-bottom:16px}.bp-error{border-color:#e5b5b5;background:#fff1f1}.bp-muted{color:#526575}.bp :focus-visible,.bp-link:focus-visible{outline:2px solid #17637a;outline-offset:3px}.bp td input{min-width:110px}.bp td select{min-width:105px}.bp form{margin:0}.bp-actions form{display:inline-flex}
    </style>
    @endpush
    <div class="bp">
        @if(session('success'))<div class="bp-notice" role="status">{{ session('success') }}</div>@endif
        @if($errors->any())<div class="bp-notice bp-error" role="alert"><strong>Review the following:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        @yield('billing-content')
    </div>
</x-app-layout>
