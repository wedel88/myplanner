<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json([
        'name' => 'MyPlanner API',
        'status' => 'online',
    ]);
});
