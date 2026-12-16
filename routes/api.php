<?php

use App\Http\Controllers\KampuskuController;
use Illuminate\Support\Facades\Route;

Route::get('/seyven/rooms', [KampuskuController::class, 'rooms']);
Route::get('/seyven/rooms/{room:id}', [KampuskuController::class, 'door'])->whereNumber('room');
