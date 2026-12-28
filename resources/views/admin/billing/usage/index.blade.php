@extends('admin.billing.subscriptions.layout',['heading'=>$global?'AI usage by tenant':'My AI usage'])
@section('subscription-content')
<div class="bs-card">
    <h2>AI reply metering</h2>
    <p class="bs-muted">Confirmed replies count once when accepted for dispatch. Human replies do not count. Reserved replies await completion or verification. Amounts are estimates only, not invoices. All timestamps UTC.</p>
    @if($global)
        <form method="GET" class="bs-row">
            <div><label for="tenant_id">Tenant ID (optional)</label><input id="tenant_id" name="tenant_id" type="number" min="1" value="{{ $tenant }}"></div>
            <button class="bs-btn">Filter</button><a href="{{ route('admin.system.billing.usage.index') }}">Clear</a>
        </form>
    @endif
    <p class="bs-muted mt-3">Metering: {{ config('billing.metering_enabled')?'On':'Off' }} · AI quota enforcement: {{ config('billing.usage_limits_enabled')?'On':'Off' }}</p>
</div>
@forelse($periods as $p)
    @php
        $extra=max(0,(int)$p->confirmed-(int)$p->included_replies);
        $amount=\Brick\Math\BigDecimal::of((string)$p->overage_unit_price)->multipliedBy($p->overage_enabled ? $extra : 0)->toScale((int)$p->minor_units,\Brick\Math\RoundingMode::HALF_UP);
        $a=$attempts->get($p->id);
    @endphp
    <section class="bs-card">
        <h2>{{ $p->tenant_name }} · {{ $p->package_name }}</h2>
        <p class="bs-muted">Tenant #{{ $p->tenant_id }} · Subscription #{{ $p->subscription_id }} ({{ $p->subscription_status }})</p>
        <p>{{ $p->period_start }} – {{ $p->period_end }} (exclusive)</p>
        <small>Metered from {{ $p->metered_from }}</small>
        <div class="bs-grid mt-4">
            <div><small>Confirmed AI replies</small><strong>{{ number_format($p->confirmed) }}</strong></div>
            <div><small>Included allowance</small><strong>{{ number_format($p->included_replies) }}</strong></div>
            <div><small>Reserved / unresolved</small><strong>{{ number_format($p->reserved) }}</strong></div>
            <div><small>Additional replies</small><strong>{{ number_format($extra) }}</strong></div>
            <div><small>Estimated additional fee (before tax)</small><strong>{{ $p->currency_code }} {{ $amount }}</strong></div>
        </div>
        @if(!$p->overage_enabled && $extra>0)<p class="bs-warn">Allowance exceeded while limits were disabled; no payable overage is established.</p>@endif
        <div class="bs-row">
            @foreach($channels->get($p->id,collect()) as $channel)
            <span>{{ ucfirst($channel->channel_type) }}: <strong>{{ $channel->replies }}</strong></span>
            @endforeach
        </div>
        @if($global && $a)
            <p class="bs-muted mt-3">Generation reservations: {{ $a->attempts }} · Token telemetry available: {{ $a->measured }} · Input: {{ $a->input_tokens ?? 'Unavailable' }} · Output: {{ $a->output_tokens ?? 'Unavailable' }}</p>
        @endif
    </section>
@empty
    <div class="bs-card">No metered usage for this selection yet.</div>
@endforelse
{{ $periods->links() }}
@if($global)
<div class="bs-card">
    <h2>Dispatches awaiting verification</h2>
    <p class="bs-muted">For the displayed periods, up to 100 recent sending or uncertain records. Verify provider evidence before using the reconciliation command.</p>
    <div class="bs-table"><table><thead><tr><th>Reservation</th><th>Tenant</th><th>Channel</th><th>Message ID</th><th>State</th><th>Updated</th></tr></thead><tbody>
    @forelse($issues as $issue)
        <tr><td>{{ $issue->id }}</td><td>{{ $issue->tenant_id }}</td><td>{{ $issue->channel_type }}</td><td>{{ $issue->outbound_message_id }}</td><td>{{ $issue->state }}</td><td>{{ $issue->updated_at }}</td></tr>
    @empty <tr><td colspan="6">No unresolved dispatches for these periods.</td></tr> @endforelse
    </tbody></table></div>
</div>
@endif
@endsection
