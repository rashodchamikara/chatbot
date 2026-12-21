<?php
namespace App\Models\Billing;

use Illuminate\Database\Eloquent\Model;

class PackageVersion extends Model
{
    protected $table = 'billing_package_versions';
    protected $guarded = ['*'];
    
    protected function casts(): array { return ['published_at' => 'immutable_datetime', 'overage_enabled' => 'boolean', 'included_ai_replies' => 'integer']; }
}
