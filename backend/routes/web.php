<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn () => response()->json([
    'name' => 'Relais Diaspora API',
    'version' => 'v1',
    'docs' => '/api/documentation',
]));
