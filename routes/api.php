<?php

use App\Http\Controllers\AudienceController;
use App\Http\Controllers\ClientConfigController;
use App\Http\Controllers\ConsentController;
use App\Http\Controllers\LeadController;
use App\Http\Controllers\LegalController;
use App\Http\Controllers\ManufacturersController;
use App\Http\Controllers\TecdocController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// La sincronización de marcas con TecDoc ya no es una ruta pública: se ejecuta con
// `php artisan fabricantes:sincronizar` para que nadie gaste la cuota de la cuenta.

Route::get('/manufacturers/{type?}', function ($type = null) {
    return app(ManufacturersController::class)->getManufacturers($type);
});

Route::post('/tecdoc/{client}', TecdocController::class)->middleware('throttle:tecdoc');

Route::get('/config/{client}', ClientConfigController::class);

Route::get('/legal/{client}/{policy}', LegalController::class);

Route::get('/audiences/{client}/{page}', AudienceController::class);

Route::post('/consents/{client}', [ConsentController::class, 'store'])->middleware('throttle:consents');

Route::post('/leads/{client}', [LeadController::class, 'store'])->middleware('throttle:leads');
