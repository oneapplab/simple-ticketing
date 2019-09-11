<?php

$path = config('st-route-path', '/tickets');
Route::get($path, \Yeknava\SimpleTicketing\Controller::class.'@query');
