<?php

use App\Http\Controllers\Api\AdminAuthController;
use App\Http\Controllers\Api\AdminDashboardController;
use App\Http\Controllers\Api\ClientAuthController;
use App\Http\Controllers\Api\MatchController;
use App\Http\Controllers\Api\PriceController;
use App\Http\Controllers\Api\ReservationController;
use App\Http\Controllers\Api\TicketController;
use App\Http\Middleware\AuthenticateAdmin;
use App\Http\Middleware\AuthenticateClient;
use App\Http\Middleware\RoleMiddleware;
use Illuminate\Support\Facades\Route;

/*
 * API GRADIN.
 * Lecture publique des matchs / prix / places prises.
 * Écriture client (réservation, PDF) et admin (CRUD) derrière Bearer token.
 */

/* Auth client : inscription et connexion. */
Route::post('/auth/register', [ClientAuthController::class, 'register']);
Route::post('/auth/login', [ClientAuthController::class, 'login']);

/* Auth admin. */
Route::post('/admin/login', [AdminAuthController::class, 'login']);

/* Catalogue public (nécessaire pour le plan des sièges). */
Route::get('/prices', [PriceController::class, 'index']);
Route::get('/matches', [MatchController::class, 'index']);
Route::get('/matches/{match}/reservations', [ReservationController::class, 'forMatch']);

/* Espace client connecté. */
Route::middleware(AuthenticateClient::class)->group(function () {
    Route::get('/auth/me', [ClientAuthController::class, 'me']);
    Route::post('/auth/logout', [ClientAuthController::class, 'logout']);
    Route::get('/my/reservations', [ReservationController::class, 'mine']);
    Route::post('/matches/{match}/reservations', [ReservationController::class, 'store']);
    Route::post('/tickets/preview', [TicketController::class, 'preview']);
    Route::get('/tickets/{id}/image', [TicketController::class, 'image']);
    Route::get('/tickets/{id}/pdf', [TicketController::class, 'pdf']);
});

/* Console analytics : réservée au rôle admin. */
Route::middleware(RoleMiddleware::class.':admin')->group(function () {
    Route::get('/admin/dashboard', [AdminDashboardController::class, 'index']);
    Route::get('/admin/dashboard/timeline', [AdminDashboardController::class, 'timeline']);
});

/* Espace admin connecté. */
Route::middleware(AuthenticateAdmin::class)->group(function () {
    Route::get('/admin/me', [AdminAuthController::class, 'me']);
    Route::post('/admin/logout', [AdminAuthController::class, 'logout']);
    Route::put('/prices', [PriceController::class, 'update']);
    Route::post('/matches', [MatchController::class, 'store']);
    Route::put('/matches/{match}', [MatchController::class, 'update']);
    Route::delete('/matches/{match}', [MatchController::class, 'destroy']);
    Route::get('/reservations', [ReservationController::class, 'index']);
});
