<?php
namespace App\Models\Billing;

use Illuminate\Database\Eloquent\Model;

class Subscription extends Model
{
    protected $table = 'billing_subscriptions';
    protected $guarded = ['*'];
    
    protected function casts(): array { return ['starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime']; }
}
