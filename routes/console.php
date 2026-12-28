<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

\Illuminate\Support\Facades\Schedule::command('messenger:recover')->everyTenMinutes()->withoutOverlapping();

Artisan::command('billing:reconcile-usage {--tenant=} {--reservation=} {--outcome=} {--reason=} {--apply}', function () {
    $meter=app(\App\Services\Billing\UsageMeter::class);
    if (!$this->option('reservation')) {
        if ($this->option('tenant') || $this->option('outcome') || $this->option('reason') || $this->option('apply')) {
            $this->error('Supply all manual reconciliation arguments, or none for the lease sweep.'); return 1;
        }
        $meter->sweep(); return 0;
    }
    $tenant=(int)$this->option('tenant'); $id=(int)$this->option('reservation');
    $outcome=(string)$this->option('outcome'); $reason=trim((string)$this->option('reason'));
    if ($tenant<1 || $id<1 || !in_array($outcome,['accepted','failed'],true) || strlen($reason)<10 || strlen($reason)>255 || !$this->option('apply')) {
        $this->error('Provide tenant, reservation, accepted|failed, evidence/reason (10–255 bytes), and --apply.'); return 1;
    }
    $meter->reconcile($tenant,$id,$outcome,$reason);
    $this->info('Usage reconciliation recorded.'); return 0;
})->purpose('Expire generation leases or reconcile a verified provider outcome');
\Illuminate\Support\Facades\Schedule::command('billing:reconcile-usage')->everyFiveMinutes()->withoutOverlapping();
