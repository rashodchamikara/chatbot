<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('billing_usage_periods', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('tenant_id'); $t->unsignedBigInteger('subscription_id');
            $t->dateTime('period_start'); $t->dateTime('period_end'); $t->dateTime('metered_from');
            $t->string('currency_code',3); $t->unsignedTinyInteger('minor_units');
            $t->unsignedInteger('included_replies'); $t->boolean('overage_enabled');
            $t->unsignedBigInteger('max_overage_replies')->nullable(); $t->decimal('overage_unit_price',20,8);
            $t->unsignedBigInteger('confirmed')->default(0); $t->unsignedBigInteger('reserved')->default(0);
            $t->timestamps();
            $t->foreign(['tenant_id','subscription_id'],'bup_sub_owner_fk')->references(['tenant_id','id'])->on('billing_subscriptions')->restrictOnDelete();
            $t->unique(['subscription_id','period_start'],'bup_sub_start_uq');
            $t->index(['tenant_id','period_start'],'bup_tenant_start_idx');
        });
        Schema::create('billing_ai_reservations', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('tenant_id');
            $t->foreignId('period_id')->constrained('billing_usage_periods')->restrictOnDelete();
            $t->unsignedBigInteger('inbound_message_id'); $t->unsignedBigInteger('conversation_id');
            $t->unsignedBigInteger('channel_connection_id'); $t->string('channel_type',30);
            $t->unsignedBigInteger('ai_agent_id')->nullable(); $t->boolean('quota_enforced');
            $t->unsignedBigInteger('outbound_message_id')->nullable()->unique('bar_outbound_uq');
            $t->uuid('token')->unique('bar_token_uq'); $t->string('state',20); $t->dateTime('expires_at');
            $t->timestamps();
            $t->unique(['tenant_id','inbound_message_id'],'bar_inbound_uq');
            $t->index(['state','expires_at'],'bar_expiry_idx');
        });
        Schema::create('billing_ai_usage_events', function (Blueprint $t) {
            $t->id(); $t->foreignId('reservation_id')->constrained('billing_ai_reservations')->restrictOnDelete();
            $t->foreignId('period_id')->constrained('billing_usage_periods')->restrictOnDelete();
            $t->unsignedBigInteger('tenant_id'); $t->string('kind',16); $t->integer('quantity');
            $t->string('reason',255); $t->timestamp('created_at');
            $t->unique(['reservation_id','kind'],'baue_res_kind_uq');
            $t->index(['tenant_id','period_id'],'baue_tenant_period_idx');
        });
        Schema::create('billing_ai_attempts', function (Blueprint $t) {
            $t->id(); $t->foreignId('reservation_id')->constrained('billing_ai_reservations')->restrictOnDelete();
            $t->foreignId('period_id')->constrained('billing_usage_periods')->restrictOnDelete();
            $t->uuid('token')->unique('baa_token_uq'); $t->string('model',100)->nullable();
            $t->unsignedBigInteger('input_tokens')->nullable(); $t->unsignedBigInteger('output_tokens')->nullable();
            $t->unsignedBigInteger('cached_input_tokens')->nullable(); $t->timestamp('recorded_at')->nullable(); $t->timestamps();
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('billing_ai_attempts'); Schema::dropIfExists('billing_ai_usage_events');
        Schema::dropIfExists('billing_ai_reservations'); Schema::dropIfExists('billing_usage_periods');
    }
};
