<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tenant extends Model
{
    use HasFactory;

    public function save(array $options = [])
    {
        if ($this->exists || !config('billing.auto_assign_new_tenants')) return parent::save($options);
        return $this->getConnection()->transaction(function () use ($options) {
            $saved = parent::save($options);
            if ($saved) app(\App\Services\Billing\SubscriptionService::class)->initializeNewTenant((int)$this->id);
            return $saved;
        });
    }

    protected $fillable = [
        'name',
        'company_name',
        'plan',
        'status',
        'api_key',
    ];

   

    public function websites(): HasMany
    {
        return $this->hasMany(
            Website::class
        );
    }

    public function users(): HasMany
    {
        return $this->hasMany(
            User::class
        );
    }

    public function leads(): HasMany
    {
        return $this->hasMany(
            Lead::class
        );
    }

    

    public function aiAgents(): HasMany
    {
        return $this->hasMany(
            AiAgent::class
        );
    }

    public function channelConnections(): HasMany
    {
        return $this->hasMany(
            ChannelConnection::class
        );
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(
            Contact::class
        );
    }

    public function contactIdentities(): HasMany
    {
        return $this->hasMany(
            ContactIdentity::class
        );
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(
            Conversation::class
        );
    }
}
