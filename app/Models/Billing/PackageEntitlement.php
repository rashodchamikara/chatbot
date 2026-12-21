<?php
namespace App\Models\Billing;

use Illuminate\Database\Eloquent\Model;

class PackageEntitlement extends Model
{
    protected $table = 'billing_package_entitlements';
    protected $guarded = ['*'];
    public $timestamps = false;
    protected function casts(): array { return ['enabled' => 'boolean', 'resource_limit' => 'integer']; }
}
