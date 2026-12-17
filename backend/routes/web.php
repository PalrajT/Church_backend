<?php

use App\Http\Controllers\Public\ChildPdfController;
use App\Http\Controllers\Public\RegistrationController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json([
        'status' => 'active',
        'message' => config('app.name').' API',
    ]);
});

Route::match(['get', 'post'], '/register/{child}', [RegistrationController::class, 'show'])
    ->name('register.form')
    ->middleware(['signed', 'throttle:public-api']);

Route::match(['put', 'post'], '/register/{child}/update', [RegistrationController::class, 'update'])
    ->name('register.update')
    ->middleware(['signed', 'throttle:public-api']);

Route::match(['get', 'post'], '/register/{child}/pdf', [ChildPdfController::class, 'generatePdf'])
    ->name('register.pdf')
    ->middleware(['signed', 'throttle:public-api']);

Route::match(['get', 'post'], '/register/pdf', [ChildPdfController::class, 'generatePdf'])
    ->middleware(['signed', 'throttle:public-api']);
