<?php
namespace App\Services\Billing;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

final class BillingAuthorization
{
    public function assertManage(User $actor): void
    {
        if (!$actor->isSuperAdmin() || !$actor->isActive() || $actor->trashed()) {
            throw new AuthorizationException('Billing management is restricted to active super administrators.');
        }
    }
    public function assertView(User $actor, int $tenantId): void
    {
        if (!$actor->isActive() || $actor->trashed() || !($actor->isSuperAdmin() || ($actor->isTenantAdmin() && (int) $actor->tenant_id === $tenantId))) {
            throw new AuthorizationException('Billing access denied.');
        }
    }
}
