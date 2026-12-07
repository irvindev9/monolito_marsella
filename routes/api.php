<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ReservationController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\HouseController;
use App\Http\Controllers\ConfigController;
use App\Http\Controllers\RestrictionController;
use App\Http\Controllers\DirectoryController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\CleaningReportController;
use App\Http\Controllers\CleaningCriteriaController;
use App\Http\Controllers\AccountingController;
use App\Http\Controllers\McpAuthController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

Route::post('/mcp/auth/start', [McpAuthController::class, 'start'])->middleware('throttle:10,1');
Route::post('/mcp/auth/poll', [McpAuthController::class, 'poll'])->middleware('throttle:30,1');

Route::middleware(['auth:sanctum', 'verified'])->group(function () {
    Route::get('/reservations', [ReservationController::class, 'index'])->name('reservations.index');
    Route::post('/reservations', [ReservationController::class, 'store'])->name('reservations.store');
    Route::post('/reservations/waitlist', [ReservationController::class, 'joinWaitlist'])->name('reservations.waitlist');
    Route::get('/reservations/{id}', [ReservationController::class, 'show'])->name('reservations.show')->where('id', '[0-9]+');
    Route::delete('/reservations/{id}', [ReservationController::class, 'destroy'])->name('reservations.destroy');

    Route::get('/house', [HouseController::class, 'getHouse'])->name('house.getHouse');

    Route::get('/directory/public', [DirectoryController::class, 'index_public'])->name('directory.index_public');

    Route::get('/passwords/public/{reservationId}', [PasswordController::class, 'indexPublic'])->name('passwords.indexPublic');

    Route::get('/cleaning/dashboard', [CleaningReportController::class, 'dashboardData'])->name('cleaning.dashboard');
    Route::post('/cleaning/report', [CleaningReportController::class, 'store'])->name('cleaning.report.store');

    Route::get('/configs/payment', [ConfigController::class, 'paymentInfo'])->name('config.payment');

    Route::post('/push-subscriptions', [PushSubscriptionController::class, 'store'])->name('push-subscriptions.store');
    Route::post('/push-subscriptions/unsubscribe', [PushSubscriptionController::class, 'destroy'])->name('push-subscriptions.destroy');

    Route::get('/accounting/public', [AccountingController::class, 'publicIndex'])->name('accounting.public');
});

Route::middleware(['auth:sanctum', 'verified', 'admin:sanctum'])->group(function () {
    Route::get('/users', [UserController::class, 'index'])->name('users.index');
    Route::put('/users/{id}', [UserController::class, 'update'])->name('users.update');
    Route::delete('/users/{id}', [UserController::class, 'destroy'])->name('users.destroy');

    Route::get('/addresses', [HouseController::class, 'index'])->name('house.index');
    Route::get('/addresses/{id}', [HouseController::class, 'show'])->name('house.show');
    Route::post('/addresses', [HouseController::class, 'store'])->name('house.store');
    Route::delete('/addresses', [HouseController::class, 'destroy'])->name('house.destroy');

    Route::get('/streets', function () {
        return response()->json(\App\Models\Street::all());
    })->name('streets.index');

    Route::get('/configs', [ConfigController::class, 'index'])->name('config.index');
    Route::get('/configs/payment-logs', [ConfigController::class, 'paymentLogs'])->name('config.paymentLogs');
    Route::put('/configs', [ConfigController::class, 'update'])->name('config.update');

    Route::get('/reservations/approval-requests', [ReservationController::class, 'approvalRequestsList'])->name('reservations.approvalRequestsList');
    Route::put('/reservations/approval-requests', [ReservationController::class, 'approvalRequests'])->name('reservations.approvalRequests');
    Route::get('/reservations/approval-requests/count', [ReservationController::class, 'approvalRequestsCount'])->name('reservations.approvalRequestsCount');
    Route::post('/reservations/admin', [ReservationController::class, 'storeAdmin'])->name('reservations.storeAdmin');
    Route::delete('/reservations/admin/{id}', [ReservationController::class, 'remove'])->name('reservations.removeAdmin');
    Route::post('/reservations/cancel-expired', [ReservationController::class, 'cancelExpiredReservations'])->name('reservations.cancelExpiredReservations');


    Route::get('/events', [ReservationController::class, 'events'])->name('reservations.events');
    Route::put('/events/{id}', [ReservationController::class, 'update'])->name('reservations.update');

    Route::post('/restrictions/admin', [RestrictionController::class, 'store'])->name('restrictions.store');
    Route::get('/restrictions/admin', [RestrictionController::class, 'index'])->name('restrictions.index');
    Route::put('/restrictions/admin/{id}', [RestrictionController::class, 'update'])->name('restrictions.update');

    Route::post('/directory', [DirectoryController::class, 'store'])->name('directory.store');
    Route::get('/directory', [DirectoryController::class, 'index'])->name('directory.index');
    Route::put('/directory/{id}', [DirectoryController::class, 'update'])->name('directory.update');
    Route::delete('/directory/{id}', [DirectoryController::class, 'destroy'])->name('directory.destroy');

    Route::get('/passwords', [PasswordController::class, 'index'])->name('passwords.index');
    Route::post('/passwords', [PasswordController::class, 'store'])->name('passwords.store');
    Route::put('/passwords/{id}', [PasswordController::class, 'update'])->name('passwords.update');
    Route::delete('/passwords/{id}', [PasswordController::class, 'destroy'])->name('passwords.destroy');

    Route::get('/cleaning-criteria', [CleaningCriteriaController::class, 'index'])->name('cleaning-criteria.index');
    Route::post('/cleaning-criteria', [CleaningCriteriaController::class, 'store'])->name('cleaning-criteria.store');
    Route::put('/cleaning-criteria/{id}', [CleaningCriteriaController::class, 'update'])->name('cleaning-criteria.update');
    Route::delete('/cleaning-criteria/{id}', [CleaningCriteriaController::class, 'destroy'])->name('cleaning-criteria.destroy');

    Route::post('/mcp/auth/approve', [McpAuthController::class, 'approve'])->name('mcp.auth.approve');
    Route::get('/mcp/auth/me', [McpAuthController::class, 'me'])->name('mcp.auth.me');
    Route::get('/mcp/bundle', [McpAuthController::class, 'bundle'])->name('mcp.bundle');

    Route::get('/accounting/drafts-count', [AccountingController::class, 'draftsCount'])->name('accounting.draftsCount');
    Route::get('/accounting/categories', [AccountingController::class, 'categories'])->name('accounting.categories.index');
    Route::post('/accounting/categories', [AccountingController::class, 'storeCategory'])->name('accounting.categories.store');
    Route::get('/accounting/statements', [AccountingController::class, 'statements'])->name('accounting.statements.index');
    Route::post('/accounting/statements', [AccountingController::class, 'storeStatement'])->name('accounting.statements.store');
    Route::post('/accounting/statements/import', [AccountingController::class, 'importDraft'])->name('accounting.statements.import');
    Route::get('/accounting/statements/{period}', [AccountingController::class, 'showStatement'])->where('period', '\d{4}-\d{2}')->name('accounting.statements.show');
    Route::put('/accounting/statements/{id}', [AccountingController::class, 'updateStatement'])->whereNumber('id')->name('accounting.statements.update');
    Route::post('/accounting/statements/{statementId}/movements', [AccountingController::class, 'storeMovement'])->whereNumber('statementId')->name('accounting.movements.store');
    Route::put('/accounting/movements/{id}', [AccountingController::class, 'updateMovement'])->whereNumber('id')->name('accounting.movements.update');
    Route::delete('/accounting/movements/{id}', [AccountingController::class, 'destroyMovement'])->whereNumber('id')->name('accounting.movements.destroy');
});
