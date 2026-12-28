<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('billing_entitlement_overrides', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $t->unsignedBigInteger('subscription_id');
            $t->foreign(['tenant_id','subscription_id'],'bill_override_owner_fk')->references(['tenant_id','id'])->on('billing_subscriptions')->restrictOnDelete();
            $t->string('feature_key',100);
            $t->foreign('feature_key','bill_override_feature_fk')->references('key')->on('billing_features')->restrictOnDelete();
            $t->boolean('enabled'); $t->unsignedBigInteger('resource_limit')->nullable();
            $t->string('reason',500); $t->timestamps();
            $t->unique(['subscription_id','feature_key'],'bill_override_sub_feature_uq');
        });
    }
    public function down(): void { Schema::dropIfExists('billing_entitlement_overrides'); }
};
