<?php

use Illuminate\Support\Facades\Route;
use Webkul\Epayco\Controllers\EpaycoController;

Route::post('/checkout/epayco/confirmation', [EpaycoController::class, 'confirmation'])->name('epayco.confirmation');
