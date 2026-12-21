@extends('admin.billing.packages.layout', ['heading'=>'Package management'])
@section('billing-content')
<div class="bp-card">
    <p>Manage subscription pricing, AI allowances and resource entitlements. Publishing a revision does not modify existing subscriptions.</p>
    <div class="bp-actions"><a class="bp-btn bp-btn-primary" href="{{ route('admin.system.billing.packages.create') }}">Create package</a><a class="bp-btn" href="{{ route('admin.system.billing.packages.compare') }}">Compare revisions</a></div>
    <form method="GET" class="bp-grid"><div><label for="q">Search</label><input id="q" name="q" value="{{ request('q') }}" placeholder="Package name or code"></div><div><label for="status">Status</label><select id="status" name="status"><option value="">All statuses</option>@foreach(['draft','active','archived'] as $s)<option value="{{ $s }}" @selected(request('status')===$s)>{{ ucfirst($s) }}</option>@endforeach</select></div><div class="bp-actions"><button class="bp-btn">Filter</button><a href="{{ route('admin.system.billing.packages.index') }}">Clear</a></div></form>
</div>
<div class="bp-card bp-scroll"><table><thead><tr><th>Package</th><th>Status</th><th>Visibility</th><th>Latest revision</th><th>Published revision</th><th>Actions</th></tr></thead><tbody>
@forelse($packages as $p)<tr><td><strong>{{ $p->name }}</strong><small>{{ $p->code }}</small></td><td><span class="bp-status">{{ ucfirst($p->status) }}</span></td><td>{{ $p->is_private?'Private':'Public' }}</td><td>{{ $p->latest_version ?? '—' }}</td><td>{{ $p->published_version ?? '—' }}</td><td><a class="bp-btn" href="{{ route('admin.system.billing.packages.show',$p->id) }}">View</a></td></tr>
@empty<tr><td colspan="6">No packages found. Run the billing initialization command if not already completed.</td></tr>@endforelse
</tbody></table><div class="bp-actions">{{ $packages->links() }}</div></div>
@endsection
