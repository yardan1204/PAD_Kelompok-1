<?php

use App\Http\Controllers\CampusBookingController;
use App\Http\Controllers\CampusCatalogController;
use App\Http\Controllers\CampusScanController;
use App\Http\Controllers\CampusSessionController;
use App\Http\Middleware\CampusSession;
use Illuminate\Support\Facades\Route;

Route::view('/campus/{path?}', 'campus')->where('path', '.*')->name('campus');

Route::prefix('campus-api')->group(function () {
    Route::post('login', [CampusSessionController::class, 'login'])->middleware('throttle:login');
    Route::middleware(CampusSession::class)->group(function () {
        Route::get('session', [CampusSessionController::class, 'session']);
        Route::post('logout', [CampusSessionController::class, 'logout']);
        Route::post('catalog', [CampusCatalogController::class, 'save']);
        Route::post('bookings', [CampusBookingController::class, 'mutate']);
        Route::post('documents', [CampusBookingController::class, 'upload']);
        Route::match(['get', 'delete'], 'documents/{id}', [CampusBookingController::class, 'document'])->whereUuid('id');
        Route::post('resolve-qr', [CampusScanController::class, 'resolve']);
        Route::post('scan', [CampusScanController::class, 'scan']);
        Route::post('participant-qr', [CampusScanController::class, 'participantQr']);
        Route::match(['get', 'post'], 'room-qr', [CampusScanController::class, 'roomQr']);
    });
});
