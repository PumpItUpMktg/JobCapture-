<?php

use App\Http\Controllers\JobCapture\CaptureController;
use App\Http\Controllers\JobCapture\CapturePageController;
use App\Http\Controllers\JobCapture\JobyWebhookController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin');

// The tech app: an install-to-home-screen PWA (shell, manifest, service worker). Public + static — it
// authenticates client-side with a device token and talks to the JSON API below.
Route::get('capture', [CapturePageController::class, 'app'])->name('capture.app');
Route::get('capture/manifest.webmanifest', [CapturePageController::class, 'manifest'])->name('capture.manifest');
Route::get('capture/sw.js', [CapturePageController::class, 'serviceWorker'])->name('capture.sw');

// The capture API. Auth endpoints are open (a magic-link device id + one-time code); the job endpoints run
// behind the device-token middleware, which binds the tenant from the token. Photos post base64 from the
// phone's offline queue.
Route::prefix('capture/api')->group(function (): void {
    Route::middleware('throttle:capture-sign-in')->group(function (): void {
        Route::post('auth/request-code', [CaptureController::class, 'requestCode']);
        Route::post('auth/redeem', [CaptureController::class, 'redeem']);
    });

    Route::middleware(['tech.device', 'throttle:capture-api'])->group(function (): void {
        Route::get('jobs', [CaptureController::class, 'index']);
        Route::get('options', [CaptureController::class, 'options']);
        Route::post('jobs', [CaptureController::class, 'store']);
    });
});

// Joby's signed webhook deliveries for one tenant (HMAC checked against the subscription secret; fails closed).
Route::post('integrations/joby/{site}', JobyWebhookController::class)->name('integrations.joby');
