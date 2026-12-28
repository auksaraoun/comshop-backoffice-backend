<?php

use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BlueprintController;
use App\Http\Controllers\BrandController;
use App\Http\Controllers\FilterGroupController;
use App\Http\Controllers\ProductTypeController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'authenticate']);

Route::middleware(['auth:web'])->group(function () {
    Route::get('/auth', [AuthController::class, 'fetchAuth']);
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::resource('/admin-users', AdminUserController::class);
    Route::patch('/admin-users/{admin_user}/password', [AdminUserController::class, 'updatePassword']);

    Route::get('/product-types/all', [ProductTypeController::class, 'getDataAll']);
    Route::resource('/product-types', ProductTypeController::class);
    Route::resource('/brands', BrandController::class);

    Route::get('/blueprints', [BlueprintController::class, 'index']);
    Route::get('/blueprints/{blueprint_product_attr_group}', [BlueprintController::class, 'show'])
        ->whereNumber('blueprint_product_attr_group');
    Route::put('/blueprints/{blueprint_product_attr_group}', [BlueprintController::class, 'update'])
        ->whereNumber('blueprint_product_attr_group');

    Route::get('/filter-groups', [FilterGroupController::class, 'index']);
    Route::get('/filter-groups/{filter_group}', [FilterGroupController::class, 'show'])
        ->whereNumber('filter_group');
    Route::put('/filter-groups/{filter_group}', [FilterGroupController::class, 'update'])
        ->whereNumber('filter_group');
});
