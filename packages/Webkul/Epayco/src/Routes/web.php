<?php

use Illuminate\Support\Facades\Route;
use Webkul\Epayco\Controllers\EpaycoController;

Route::group(['middleware' => ['web'], 'prefix' => 'epayco'], function () {
    Route::get('checkout-config', [EpaycoController::class, 'getCheckoutConfig'])
        ->name('epayco.checkout.config');

    Route::get('success', [EpaycoController::class, 'success'])
        ->name('epayco.success');

    Route::get('rejected', [EpaycoController::class, 'rejected'])
        ->name('epayco.rejected');

    Route::post('confirmation', [EpaycoController::class, 'confirmation'])
        ->name('epayco.confirmation')
        ->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
});
