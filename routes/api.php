<?php

use App\Http\Controllers\GpsTrackerController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});


Route::post('/gps/receive', [GpsTrackerController::class, 'receiveData']);
Route::get('/gps/locations/{deviceId}', [GpsTrackerController::class, 'getLocations']);
Route::get('/gps/devices', [GpsTrackerController::class, 'getDevices']);

