<?php

use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\Route;
use Paymenter\Extensions\Gateways\CCPayment\CCPayment;

Route::post('/extensions/gateways/ccpayment/webhook', [CCPayment::class, 'webhook'])
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->name('extensions.gateways.ccpayment.webhook');
