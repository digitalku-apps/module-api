<?php

use Illuminate\Support\Facades\Route;

Route::view('tokens', 'api::admin.tokens')->middleware('can:api.tokens.manage')->name('tokens');
