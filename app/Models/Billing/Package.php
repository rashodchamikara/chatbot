<?php
namespace App\Models\Billing;

use Illuminate\Database\Eloquent\Model;

class Package extends Model
{
    protected $table = 'billing_packages';
    protected $guarded = ['*'];
    
    protected function casts(): array { return ['is_private' => 'boolean']; }
}
