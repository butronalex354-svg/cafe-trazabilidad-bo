<?php

use Illuminate\Support\Facades\Route;

// Aqui solo vive la API: quien abra esta direccion va al sistema
Route::get('/', fn () => redirect()->away(rtrim(config('services.google.frontend_url'), '/')));
