<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('billing_currencies', function (Blueprint $t) {
            $t->string('code', 3)->primary();
            $t->string('name');
            $t->unsignedTinyInteger('minor_units');
            $t->boolean('enabled')->default(true);
        });
        Schema::create('billing_packages', function (Blueprint $t) {
            $t->id(); $t->string('code', 80)->unique(); $t->string('name');
            $t->text('description')->nullable(); $t->string('status', 20)->default('draft');
            $t->boolean('is_private')->default(true); $t->timestamps();
        });
        Schema::create('billing_package_versions', function (Blueprint $t) {
            $t->id(); $t->foreignId('package_id')->constrained('billing_packages')->restrictOnDelete();
            $t->unsignedInteger('version'); $t->unsignedInteger('included_ai_replies');
            $t->boolean('overage_enabled')->default(false);
            $t->unsignedInteger('max_overage_replies')->nullable();
            $t->unsignedSmallInteger('cycle_months')->default(1);
            $t->timestamp('published_at')->nullable(); $t->timestamps();
            $t->unique(['package_id','version']);
        });
        Schema::create('billing_package_prices', function (Blueprint $t) {
            $t->id(); $t->foreignId('package_version_id')->constrained('billing_package_versions')->restrictOnDelete();
            $t->string('currency_code',3); $t->foreign('currency_code')->references('code')->on('billing_currencies')->restrictOnDelete();
            $t->unsignedBigInteger('base_fee_minor'); $t->decimal('overage_unit_price',20,8);
            $t->timestamps(); $t->unique(['package_version_id','currency_code']);
        });
        Schema::create('billing_features', function (Blueprint $t) {
            $t->string('key',100)->primary(); $t->string('name'); $t->string('kind',12);
        });
        Schema::create('billing_package_entitlements', function (Blueprint $t) {
            $t->id(); $t->foreignId('package_version_id')->constrained('billing_package_versions')->restrictOnDelete();
            $t->string('feature_key',100); $t->foreign('feature_key')->references('key')->on('billing_features')->restrictOnDelete();
            $t->boolean('enabled')->default(false); $t->unsignedBigInteger('resource_limit')->nullable();
            $t->unique(
                ['package_version_id', 'feature_key '],
                'billing_pkg_entitlements_version_feature_uq'
            );
        });
        Schema::create('billing_profiles', function (Blueprint $t) {
            $t->id(); $t->foreignId('tenant_id')->unique()->constrained('tenants')->restrictOnDelete();
            $t->string('legal_name'); $t->string('billing_email')->nullable(); $t->text('billing_address')->nullable();
            $t->string('country_code',2)->nullable(); $t->string('tax_number')->nullable(); $t->timestamps();
        });
        Schema::create('billing_subscriptions', function (Blueprint $t) {
            $t->id(); $t->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $t->foreignId('package_price_id')->constrained('billing_package_prices')->restrictOnDelete();
            $t->string('status',20); $t->timestamp('starts_at'); $t->timestamp('ends_at')->nullable(); $t->timestamps();
            $t->unique(['tenant_id','id']);
        });
        Schema::create('billing_current_subscriptions', function (Blueprint $t) {
            $t->foreignId('tenant_id')->primary()->constrained('tenants')->restrictOnDelete();
            $t->unsignedBigInteger('subscription_id')->unique();
            $t->foreign(['tenant_id','subscription_id'],'billing_current_owner_fk')->references(['tenant_id','id'])->on('billing_subscriptions')->restrictOnDelete();
        });
        Schema::create('billing_audit_logs', function (Blueprint $t) {
            $t->id(); $t->foreignId('tenant_id')->nullable()->constrained('tenants')->restrictOnDelete();
            $t->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->string('action',100); $t->json('details'); $t->timestamp('created_at');
            $t->index(['tenant_id','created_at']);
        });
    }
    public function down(): void
    {
        foreach (['billing_audit_logs','billing_current_subscriptions','billing_subscriptions','billing_profiles','billing_package_entitlements','billing_features','billing_package_prices','billing_package_versions','billing_packages','billing_currencies'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
