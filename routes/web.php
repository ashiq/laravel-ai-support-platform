<?php

use App\Http\Controllers\AccessController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'app')->name('login');
Route::post('/session', [AccessController::class, 'login'])->middleware('throttle:6,1');
Route::delete('/session', [AccessController::class, 'logout'])->middleware('auth');

use App\Http\Controllers\InboxController;

Route::middleware(['auth', 'throttle:90,1'])->controller(InboxController::class)->group(function () {
    Route::get('/inbox', 'index');
    Route::post('/tickets', 'create');
    Route::post('/articles', 'add');
    Route::get('/tickets/{id}/events', 'events')->whereNumber('id');
    Route::post('/tickets/{id}/{action}', 'change')->whereNumber('id')->whereIn('action', ['draft', 'approve', 'escalate'])->middleware('throttle:20,1');
});
