<?php

use Illuminate\Support\Facades\Route;
use Webkul\Epayco\Controllers\EpaycoController;

Route::post('/checkout/epayco/confirmation', [EpaycoController::class, 'confirmation'])->name('epayco.confirmation');

// Ruta para obtener la configuración del checkout sin necesidad de enviar datos desde el front
Route::get('/epayco/checkout/config', [EpaycoController::class, 'getCheckoutConfig'])->name('epayco.checkout.config');