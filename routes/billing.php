<?php

use App\Http\Controllers\Admin\Billing\PackageController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth','verified','active.user','super.admin'])
    ->prefix('admin/system/billing/packages')->name('admin.system.billing.packages.')->group(function () {
        Route::get('/', [PackageController::class,'index'])->name('index');
        Route::get('/create', [PackageController::class,'create'])->name('create');
        Route::get('/compare', [PackageController::class,'compare'])->name('compare');
        Route::post('/', [PackageController::class,'store'])->name('store');
        Route::get('/{package}', [PackageController::class,'show'])->whereNumber('package')->name('show');
        Route::get('/{package}/edit', [PackageController::class,'edit'])->whereNumber('package')->name('edit');
        Route::get('/{package}/duplicate', [PackageController::class,'duplicate'])->whereNumber('package')->name('duplicate');
        Route::patch('/{package}', [PackageController::class,'update'])->whereNumber('package')->name('update');
        Route::post('/{package}/versions/{version}/publish', [PackageController::class,'publish'])->whereNumber(['package','version'])->name('publish');
        Route::post('/{package}/archive', [PackageController::class,'archive'])->whereNumber('package')->name('archive');
    });

Route::middleware(['auth','verified','active.user','super.admin'])
    ->prefix('admin/system/billing/subscriptions')->name('admin.system.billing.subscriptions.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\Billing\SubscriptionController::class,'index'])->name('index');
        Route::get('/{tenant}', [\App\Http\Controllers\Admin\Billing\SubscriptionController::class,'show'])->whereNumber('tenant')->name('show');
        Route::post('/{tenant}/assign', [\App\Http\Controllers\Admin\Billing\SubscriptionController::class,'assign'])->whereNumber('tenant')->name('assign');
        Route::post('/{tenant}/status', [\App\Http\Controllers\Admin\Billing\SubscriptionController::class,'status'])->whereNumber('tenant')->name('status');
        Route::post('/{tenant}/override', [\App\Http\Controllers\Admin\Billing\SubscriptionController::class,'override'])->whereNumber('tenant')->name('override');
    });
Route::middleware(['auth','verified','active.user'])->get('/admin/billing/subscription',[\App\Http\Controllers\Admin\Billing\SubscriptionController::class,'own'])->name('admin.billing.subscription.show');

Route::middleware(['auth','verified','active.user'])->group(function () {
    Route::get('/admin/ai-agents/create',[\App\Http\Controllers\Admin\AiAgentController::class,'create'])->name('admin.ai-agents.create');
    Route::post('/admin/ai-agents',[\App\Http\Controllers\Admin\AiAgentController::class,'store'])->name('admin.ai-agents.store');
});

Route::middleware(['auth','verified','active.user','super.admin'])
    ->get('/admin/system/billing/usage',[\App\Http\Controllers\Admin\Billing\UsageController::class,'index'])->name('admin.system.billing.usage.index');
Route::middleware(['auth','verified','active.user'])
    ->get('/admin/billing/usage',[\App\Http\Controllers\Admin\Billing\UsageController::class,'own'])->name('admin.billing.usage.index');
