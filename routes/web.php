<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DealController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\FollowUpController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\UserController;
use App\Models\User;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'create'])->name('login');
    Route::post('login', [LoginController::class, 'store']);
    Route::get('forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('forgot-password', [PasswordResetController::class, 'email'])->middleware('throttle:5,1')->name('password.email');
    Route::get('reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:5,1')->name('password.update');
});

Route::middleware('auth')->group(function () {
    Route::post('logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('password', [PasswordController::class, 'edit'])->name('password.change');
    Route::put('password', [PasswordController::class, 'update'])->middleware('throttle:10,1');

    Route::redirect('/', '/dashboard');
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::get('clients/export', [ExportController::class, 'clients'])->middleware('throttle:10,1')->name('clients.export');
    Route::post('clients/reassign', [ClientController::class, 'reassign'])->name('clients.reassign');
    Route::post('clients/{client}/restore', [ClientController::class, 'restore'])->whereNumber('client')->name('clients.restore');
    Route::resource('clients', ClientController::class);
    Route::post('clients/{client}/activities', [ActivityController::class, 'store'])->name('activities.store');
    Route::resource('activities', ActivityController::class)->only(['edit', 'update', 'destroy']);

    Route::get('pipeline', [DealController::class, 'board'])->name('deals.board');
    Route::get('deals/export', [ExportController::class, 'deals'])->middleware('throttle:10,1')->name('deals.export');
    Route::get('follow-ups', [FollowUpController::class, 'index'])->name('follow-ups');
    Route::post('deals/{deal}/complete-action', [FollowUpController::class, 'complete'])->name('deals.complete-action');
    Route::get('clients/{client}/deals/create', [DealController::class, 'create'])->name('deals.create');
    Route::post('clients/{client}/deals', [DealController::class, 'store'])->name('deals.store');
    Route::post('deals/{deal}/move', [DealController::class, 'move'])->name('deals.move');
    Route::post('deals/{deal}/restore', [DealController::class, 'restore'])->whereNumber('deal')->name('deals.restore');
    Route::resource('deals', DealController::class)->only(['show', 'edit', 'update', 'destroy']);

    Route::controller(ImportController::class)->prefix('imports')->name('imports.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('throttle:20,1')->name('store');
        Route::get('template', 'template')->name('template');
        Route::get('{import}', 'show')->name('show');
        Route::get('{import}/columns', 'columns')->name('columns');
        Route::post('{import}/columns', 'match')->name('match');
        Route::get('{import}/preview', 'preview')->name('preview');
        Route::post('{import}/start', 'start')->name('start');
        Route::post('{import}/batch', 'batch')->name('batch');
        Route::get('{import}/failed-rows', 'failedRows')->name('failed-rows');
        Route::post('{import}/undo', 'undo')->name('undo');
    });

    Route::middleware('can:manage,'.User::class)->group(function () {
        Route::resource('users', UserController::class)->except(['show', 'destroy']);
        Route::post('users/{user}/deactivate', [UserController::class, 'deactivate'])->name('users.deactivate');
        Route::post('users/{user}/activate', [UserController::class, 'activate'])->name('users.activate');
        Route::get('users/{user}/reassign', [UserController::class, 'reassignForm'])->name('users.reassign');
        Route::post('users/{user}/reassign', [UserController::class, 'reassign']);
    });
});
