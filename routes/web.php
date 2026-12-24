<?php

use Illuminate\Support\Facades\Route;

// Module routes are registered by each module's service provider (app/Modules/*/routes.php).

Route::view('/', 'home')->name('home');
