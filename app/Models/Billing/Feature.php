<?php
namespace App\Models\Billing;

use Illuminate\Database\Eloquent\Model;

class Feature extends Model
{
    protected $table = 'billing_features';
    protected $guarded = ['*'];
    public $timestamps = false; protected $primaryKey = 'key'; public $incrementing = false; protected $keyType = 'string';
    protected function casts(): array { return []; }
}
