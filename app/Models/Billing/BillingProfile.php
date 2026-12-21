<?php
namespace App\Models\Billing;

use Illuminate\Database\Eloquent\Model;

class BillingProfile extends Model
{
    protected $table = 'billing_profiles';
    protected $guarded = ['*'];
    
    protected function casts(): array { return []; }
}
