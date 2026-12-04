<?php

use Illuminate\Support\Facades\Route;
use Yeknava\SimpleTicketing\Http\TicketController;

Route::prefix(config('simple-ticketing.route_base_path'))
    ->name('simple-tickets.')
    ->middleware(config('simple-ticketing.middleware'))
    ->group(function (): void {
        $auth = config('simple-ticketing.auth_middleware');
        $allowsGuests = config('simple-ticketing.allow_guest_submissions');

        Route::get('catalog', [TicketController::class, 'catalog'])->name('catalog');
        Route::post('/', [TicketController::class, 'store'])->middleware($allowsGuests ? [] : $auth)->name('store');

        if (!config('simple-ticketing.store_in_database')) {
            return;
        }

        Route::middleware($auth)->group(function (): void {
            Route::get('/', [TicketController::class, 'index'])->name('index');
            Route::get('{ticket}', [TicketController::class, 'show'])->whereUlid('ticket')->name('show');
            Route::get('{ticket}/messages', [TicketController::class, 'messages'])->whereUlid('ticket')->name('messages');
            Route::post('{ticket}/messages', [TicketController::class, 'reply'])->whereUlid('ticket')->name('reply');

            Route::prefix('staff')->name('staff.')->group(function (): void {
                Route::get('/', [TicketController::class, 'index'])->name('index');
                Route::get('{ticket}', [TicketController::class, 'show'])->whereUlid('ticket')->name('show');
                Route::get('{ticket}/messages', [TicketController::class, 'messages'])->whereUlid('ticket')->name('messages');
                Route::post('{ticket}/messages', [TicketController::class, 'reply'])->whereUlid('ticket')->name('reply');
                Route::patch('{ticket}/status', [TicketController::class, 'updateStatus'])->whereUlid('ticket')->name('status');
            });
        });
    });
