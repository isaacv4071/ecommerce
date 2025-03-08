<?php

use Illuminate\Support\Facades\Route;
use Webkul\Epayco\Controllers\EpaycoController;

// Endpoint para obtener la configuración del checkout de ePayco
Route::get('checkout-config', [EpaycoController::class, 'getCheckoutConfig'])
    ->name('epayco.checkout.config');

// Endpoint que se invoca cuando el pago es completado exitosamente
Route::get('success', [EpaycoController::class, 'success'])
    ->name('epayco.success');

// Endpoint que se invoca cuando el pago ha sido rechazado (antes se llamaba cancel)
Route::get('rejected', [EpaycoController::class, 'rejected'])
    ->name('epayco.rejected');

// Endpoint de confirmación (callback/Notificación) de ePayco
Route::post('confirmation', [EpaycoController::class, 'confirmation'])
    ->name('epayco.confirmation');
