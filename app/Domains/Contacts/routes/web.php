<?php

use App\Domains\Contacts\Http\Controllers\CustomerPortal\Auth\LoginController;
use App\Domains\Contacts\Http\Controllers\CustomerPortal\Auth\LogoutController;
use Illuminate\Support\Facades\Route;

// Password guessing is held to the same pace as on the staff sign-in.
Route::post('/{company:slug}/customer/login', LoginController::class)->middleware('throttle:10,1,portal-login');
Route::post('/{company:slug}/customer/logout', LogoutController::class);
