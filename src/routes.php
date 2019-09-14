<?php
use Yeknava\SimpleTicketing\Controller;

$path = config('simple-ticketing.route-path', '/tickets');

Route::middleware(config('simple-ticketing.create_middlewares', []))->group(function () use ($path) {
    Route::get($path.'/categories', Controller::class.'@categories');
    Route::get($path.'/priorities', Controller::class.'@priorities');
    Route::post($path, Controller::class.'@store');
});
Route::middleware(config('simple-ticketing.respond_middlewares', []))->group(function () use ($path) {
    Route::get($path, Controller::class.'@list');
    Route::post($path.'/:id/respond', Controller::class.'@respond');
});
