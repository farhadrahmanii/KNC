<?php

use App\Http\Controllers\CustomerFingerprintController;
use App\Http\Controllers\FingerprintLoginController;
use App\Http\Controllers\SharwaliTarifa;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin/login');
Route::middleware('throttle:30,1')->prefix('fingerprint')->group(function () {
    Route::post('/challenge', [FingerprintLoginController::class, 'challenge'])->name('fingerprint.challenge');
    Route::get('/templates', [FingerprintLoginController::class, 'templates'])->name('fingerprint.templates');
    Route::post('/login', [FingerprintLoginController::class, 'login'])->name('fingerprint.login');
});
Route::middleware('auth')->group(function () {
    Route::get('/download-invoice/{id}', [SharwaliTarifa::class, 'downloadInvoice'])->name('download.invoice');
    Route::get('/download-Docs/{id}', [SharwaliTarifa::class, 'downloadsoldDocs'])->name('download.soldDocs');
    Route::get('/downloadWord/{id}', [SharwaliTarifa::class, 'downloadsoldWord'])->name('download.word');
});
Route::middleware(['auth', 'throttle:60,1'])->group(function () {
    Route::get('/fingerprint/customers/templates', [CustomerFingerprintController::class, 'templates'])->name('customer.fingerprint.templates');
    Route::post('/fingerprint/customers/search-result', [CustomerFingerprintController::class, 'searchResult'])->name('customer.fingerprint.search');
    Route::post('/fingerprint/customers/pending/{token}/fingers/{finger}', [CustomerFingerprintController::class, 'storePending'])->whereUuid('token')->name('customer.fingerprint.pending.store');
    Route::post('/fingerprint/customers/pending/{token}/fingers/{finger}/missing', [CustomerFingerprintController::class, 'missingPending'])->whereUuid('token')->name('customer.fingerprint.pending.missing');
    Route::post('/fingerprint/customers/{customer}/fingers/{finger}', [CustomerFingerprintController::class, 'store'])->name('customer.fingerprint.store');
    Route::post('/fingerprint/customers/{customer}/fingers/{finger}/missing', [CustomerFingerprintController::class, 'missing'])->name('customer.fingerprint.missing');
    Route::get('/customers/{customer}/fingerprints/{finger}/image', [CustomerFingerprintController::class, 'image'])->name('customer.fingerprint.image');
});
