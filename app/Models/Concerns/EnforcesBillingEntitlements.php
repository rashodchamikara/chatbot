<?php
namespace App\Models\Concerns;

use App\Services\Billing\EntitlementService;
use App\Services\Billing\SubscriptionService;
use Illuminate\Validation\ValidationException;

/** Guard Eloquent saves, including create, firstOrCreate, updateOrCreate, restore and background provisioning. */
trait EnforcesBillingEntitlements
{
    public function save(array $options = [])
    {
        $table=$this->getTable();
        $tenantId=(int)$this->getAttribute('tenant_id');
        $oldTenant=(int)$this->getRawOriginal('tenant_id');
        $new=!$this->exists;
        $restoring=$this->exists && $this->isDirty('deleted_at') && $this->getAttribute('deleted_at')===null;
        $moving=$this->exists && $this->isDirty('tenant_id');
        $role=$this->getAttribute('role');
        if ($table==='users' && config('billing.auto_assign_new_tenants') && $role!== 'super_admin' && ($new || $moving || $this->isDirty('role')) && !$tenantId) {
            throw ValidationException::withMessages(['tenant_id'=>'Tenant administrators and agents require a tenant.']);
        }
        $service=app(EntitlementService::class);
        if (!$service->enforcing()) return parent::save($options);
        $allocate=$new||$restoring||$moving;
        $requirements=[];
        switch ($table) {
            case 'ai_agents':
                if ($allocate) $requirements=['ai_agents'=>1];
                break;
            case 'websites':
                if ($allocate) $requirements=['websites'=>1,'channel.website'=>null];
                break;
            case 'channel_connections':
                $type=EntitlementService::channelKey((string)$this->getAttribute('type'));
                $status=$this->getAttribute('status')??'pending';
                if ($status!=='disconnected' && ($allocate||$this->isDirty('type')||$this->getRawOriginal('status')==='disconnected')) {
                    $requirements=['channel.'.$type=>null,'channels.total'=>1,'channels.'.$type=>1];
                } elseif ($status!=='disconnected' && ($this->isDirty('credentials')||$this->isDirty('external_sender_id')||$this->isDirty('external_account_id')||($this->isDirty('status')&&in_array($status,['active','pending'],true)))) {
                    // A reconnect or identity change cannot bypass a disabled feature or a zero quota.
                    $requirements=['channel.'.$type=>null,'channels.total'=>1,'channels.'.$type=>1];
                }
                break;
            case 'users':
                if ($role==='super_admin') return parent::save($options);
                if ($allocate || $this->isDirty('role')) {
                    $requirements=['users'=>1];
                    if ($role==='agent') $requirements['human_agents']=1;
                }
                break;
            case 'knowledge_pages':
                if ($allocate) $requirements=['knowledge.documents'=>1];
                break;
            case 'knowledge_sources':
                if ($allocate || $this->isDirty('size_bytes')) $requirements=['knowledge.documents'=>1,'knowledge.storage_bytes'=>max(0,(int)$this->getAttribute('size_bytes'))];
                break;
        }
        // Website writes may trigger the provisioner; acquire the same tenant lock before its website-row lock.
        if (!$requirements && $table!=='websites') return parent::save($options);
        if (!$tenantId) throw ValidationException::withMessages(['tenant_id'=>'A tenant is required for this resource.']);
        return $this->getConnection()->transaction(function () use ($service,$tenantId,$oldTenant,$table,$requirements,$options,$new,$role,$moving) {
            $ids=array_unique(array_filter([$tenantId,$moving?$oldTenant:null])); sort($ids,SORT_NUMERIC);
            foreach ($ids as $id) app(SubscriptionService::class)->lockTenant($id);
            if ($requirements) $service->assertAllocation($tenantId,$requirements,$new?null:(int)$this->getKey(),$table,$new&&$table==='users'&&$role==='tenant_admin');
            return parent::save($options);
        });
    }
}
