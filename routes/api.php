<?php

use App\Http\Controllers\Api\MobileAppController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider or bootstrap/app.php.
|
*/

Route::get('/indicators', [MobileAppController::class, 'indicators']);
Route::get('/documents', [MobileAppController::class, 'documents']);
Route::get('/documents/{uuid}', [MobileAppController::class, 'show']);
Route::post('/search/voice', [MobileAppController::class, 'voiceSearch']);
Route::post('/documents/{uuid}/play', [MobileAppController::class, 'incrementPlay']);
Route::post('/documents/{uuid}/download', [MobileAppController::class, 'incrementDownload']);
