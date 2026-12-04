<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReservationController;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::get('/', function () {
    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
        'laravelVersion' => Application::VERSION,
        'phpVersion' => PHP_VERSION,
    ]);
});

Route::get('/valid', [ReservationController::class, 'valid'])->name('valid');

Route::get('/dashboard', function () {
    return Inertia::render('Dashboard');
})->middleware(['auth', 'verified'])->name('dashboard');

Route::get('/directorio', function () {
    return Inertia::render('Directory');
})->middleware(['auth', 'verified'])->name('directory');

Route::get('/contabilidad', function () {
    return Inertia::render('Accounting');
})->middleware(['auth', 'verified'])->name('accounting');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

Route::get('/admin', function () {
    return Inertia::render('Admin');
})->middleware(['auth', 'verified', 'admin'])->name('admin');

Route::get('/admin/mcp-authorize', function (Request $request) {
    return Inertia::render('AdminMcpAuthorize', [
        'code' => (string) $request->query('code', ''),
    ]);
})->middleware(['auth', 'verified', 'admin'])->name('admin.mcp.authorize');

require __DIR__.'/auth.php';
