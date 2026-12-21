<?php
namespace App\Models\Billing;

use Illuminate\Database\Eloquent\Model;

class CurrentSubscription extends Model
{
    protected $table = 'billing_current_subscriptions';
    protected $guarded = ['*'];
    public $timestamps = false; protected $primaryKey = 'tenant_id'; public $incrementing = false;
    protected function casts(): array { return []; }
}
