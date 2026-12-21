<?php
namespace App\Models\Billing;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    protected $table = 'billing_audit_logs';
    protected $guarded = ['*'];
    public $timestamps = false;
    protected function casts(): array { return ['details' => 'array', 'created_at' => 'immutable_datetime']; }
}
