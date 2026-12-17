<?php

use App\Http\Controllers\TelegramWebhookController;
use App\Http\Controllers\YoutubeConnectionController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::post('/telegram/webhook', TelegramWebhookController::class)
    ->name('telegram.webhook');

Route::middleware(\App\Http\Middleware\RequireYoutubeOwner::class)->prefix('youtube')->name('youtube.')->group(function () {
    Route::get('/connect', [YoutubeConnectionController::class, 'connect'])->name('connect');
    Route::get('/callback', [YoutubeConnectionController::class, 'callback'])->name('callback');
    Route::post('/disconnect', [YoutubeConnectionController::class, 'disconnect'])->name('disconnect');
});

Route::get('/study-library/{resource}/download', \App\Http\Controllers\StudyResourceDownloadController::class)
    ->whereNumber('resource')
    ->name('study-library.download');
