<?php
use Yeknava\SimpleTicketing\Controller;

$path = config('simple-ticketing.route-path', '/tickets');

Route::middleware(config('simple-ticketing.create_middlewares', []))->group(function () use ($path) {
    Route::get($path.'/categories', Controller::class.'@categories');
    Route::get($path.'/priorities', Controller::class.'@priorities');
    Route::post($path, Controller::class.'@store');
    Route::post($path.'/{id}/user-reply', Controller::class.'@userReply');
});
Route::middleware(config('simple-ticketing.admin_middlewares', []))->group(function () use ($path) {
    Route::get($path, Controller::class.'@list');
    Route::get($path.'/{id}', Controller::class.'@show');
    Route::put($path.'/{id}/respond', Controller::class.'@respond');
    Route::post($path.'/{id}/admin-reply', Controller::class.'@adminReply');
});
