<?php
namespace App\Models\Billing;

use Illuminate\Database\Eloquent\Model;

class Currency extends Model
{
    protected $table = 'billing_currencies';
    protected $guarded = ['*'];
    public $timestamps = false; protected $primaryKey = 'code'; public $incrementing = false; protected $keyType = 'string';
    protected function casts(): array { return ['minor_units' => 'integer', 'enabled' => 'boolean']; }
}
