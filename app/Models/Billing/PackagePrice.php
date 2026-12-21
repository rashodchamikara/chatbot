<?php
namespace App\Models\Billing;

use Illuminate\Database\Eloquent\Model;

class PackagePrice extends Model
{
    protected $table = 'billing_package_prices';
    protected $guarded = ['*'];
    
    protected function casts(): array { return ['overage_unit_price' => 'decimal:8', 'base_fee_minor' => 'integer']; }
}
