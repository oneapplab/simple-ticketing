<?php

$path = config('simple-ticketing.route-path', '/tickets');
Route::get($path, \Yeknava\SimpleTicketing\Controller::class.'@query');
