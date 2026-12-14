<?php

use App\Modules\Users\Http\Controllers\AddressController;
use App\Modules\Users\Http\Controllers\AdminUserController;
use App\Modules\Users\Http\Controllers\AuthController;
use App\Modules\Users\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

// Users team - Users & Auth

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register']);
    Route::get('/forgot-password', [AuthController::class, 'showForgotPasswordForm'])->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'sendResetLink'])->name('password.email');
    Route::get('/reset-password/{token}', [AuthController::class, 'showResetPasswordForm'])->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->name('password.update');
});

Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

// Address Book routes
Route::middleware('auth')->group(function () {
    Route::get('/email/verify', [AuthController::class, 'showEmailVerificationNotice'])
        ->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [AuthController::class, 'verifyEmail'])
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');
    Route::post('/email/verification-notification', [AuthController::class, 'resendEmailVerification'])
        ->middleware('throttle:6,1')
        ->name('verification.send');

    Route::get('/account', [ProfileController::class, 'edit'])->name('account.edit');
    Route::put('/account', [ProfileController::class, 'update'])->name('account.update');
    Route::put('/account/password', [ProfileController::class, 'updatePassword'])->name('account.password');

    Route::get('/account/addresses', [AddressController::class, 'index'])->name('addresses.index');
    Route::get('/account/addresses/create', [AddressController::class, 'create'])->name('addresses.create');
    Route::post('/account/addresses', [AddressController::class, 'store'])->name('addresses.store');
    Route::get('/account/addresses/{address}/edit', [AddressController::class, 'edit'])->name('addresses.edit');
    Route::put('/account/addresses/{address}', [AddressController::class, 'update'])->name('addresses.update');
    Route::delete('/account/addresses/{address}', [AddressController::class, 'destroy'])->name('addresses.destroy');
    Route::patch('/account/addresses/{address}/default', [AddressController::class, 'setDefault'])->name('addresses.default');
});

Route::middleware(['auth', 'admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
        Route::patch('/users/{user}/role', [AdminUserController::class, 'updateRole'])->name('users.update-role');
    });
