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
