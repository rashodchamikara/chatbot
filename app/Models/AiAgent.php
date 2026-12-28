<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AiAgent extends Model
{
    use \App\Models\Concerns\EnforcesBillingEntitlements;

    protected $fillable = [
        'tenant_id',
        'name',
        'status',
        'is_default',
        'instructions',
        'default_language',
        'model_settings',
        'handover_settings',
        'business_hours',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'model_settings' => 'array',
            'handover_settings' => 'array',
            'business_hours' => 'array',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function channelConnections(): HasMany
    {
        return $this->hasMany(ChannelConnection::class);
    }

    public function websites(): HasMany
    {
        return $this->hasMany(Website::class);
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    public function knowledgePages(): HasMany
    {
        return $this->hasMany(KnowledgePage::class);
    }

    public function knowledgeSources(): HasMany
    {
        return $this->hasMany(KnowledgeSource::class);
    }

    public function knowledgeChunks(): HasMany
    {
        return $this->hasMany(KnowledgeChunk::class);
    }
}
