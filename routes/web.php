<?php

use App\Http\Controllers\StudyResourceDownloadController;
use App\Http\Controllers\StudyResourcePdfPreviewController;
use App\Http\Controllers\TelegramWebhookController;
use App\Http\Controllers\YoutubeConnectionController;
use App\Http\Middleware\RequireYoutubeOwner;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::post('/telegram/webhook', TelegramWebhookController::class)
    ->name('telegram.webhook');

Route::middleware(RequireYoutubeOwner::class)->prefix('youtube')->name('youtube.')->group(function () {
    Route::get('/connect', [YoutubeConnectionController::class, 'connect'])->name('connect');
    Route::get('/callback', [YoutubeConnectionController::class, 'callback'])->name('callback');
    Route::post('/disconnect', [YoutubeConnectionController::class, 'disconnect'])->name('disconnect');
});

Route::get('/study-library/{resource}/download', StudyResourceDownloadController::class)
    ->whereNumber('resource')
    ->name('study-library.download');

Route::get('/study-library/{resource}/pdf-preview', StudyResourcePdfPreviewController::class)
    ->whereNumber('resource')
    ->name('study-library.pdf-preview');
