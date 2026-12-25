<?php

use Illuminate\Support\Facades\Route;

/* Partie client : réservation immersive. */
Route::get('/', function () {
    return response()->file(public_path('gradin.html'));
});

/* Partie admin : même thème dark/or, gestion séparée. */
Route::get('/admin', function () {
    return response()->file(public_path('admin.html'));
});

Route::get('/admin/', function () {
    return response()->file(public_path('admin.html'));
});
