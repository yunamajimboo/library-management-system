<?php

use App\Http\Controllers\AlertController;
use App\Http\Controllers\AuditController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BookController;
use App\Http\Controllers\BookCopyController;
use App\Http\Controllers\BorrowingController;
use App\Http\Controllers\CodeController;
use App\Http\Controllers\Config\LookupController;
use App\Http\Controllers\Config\MembershipTypeController;
use App\Http\Controllers\Config\RoleController;
use App\Http\Controllers\Config\SettingController;
use App\Http\Controllers\Config\UserController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FineController;
use App\Http\Controllers\ImportExportController;
use App\Http\Controllers\MemberController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReservationController;
use App\Http\Controllers\ReturnController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/account/password', [AuthController::class, 'editPassword'])->name('password.edit');
    Route::put('/account/password', [AuthController::class, 'updatePassword'])->name('password.update');

    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    // Inventory
    Route::middleware('can:books.view')->group(function () {
        Route::get('/books/export', [ImportExportController::class, 'export'])->middleware('can:books.import')->name('books.export');
        Route::get('/books/import', [ImportExportController::class, 'showImport'])->middleware('can:books.import')->name('books.import');
        Route::post('/books/import', [ImportExportController::class, 'import'])->middleware('can:books.import');
        Route::get('/books/import/template', [ImportExportController::class, 'template'])->middleware('can:books.import')->name('books.import.template');
        Route::get('/books/create', [BookController::class, 'create'])->middleware('can:books.manage')->name('books.create');
        Route::post('/books', [BookController::class, 'store'])->middleware('can:books.manage')->name('books.store');
        Route::get('/books', [BookController::class, 'index'])->name('books.index');
        Route::get('/books/{book}', [BookController::class, 'show'])->name('books.show');
        Route::get('/books/{book}/edit', [BookController::class, 'edit'])->middleware('can:books.manage')->name('books.edit');
        Route::put('/books/{book}', [BookController::class, 'update'])->middleware('can:books.manage')->name('books.update');
        Route::post('/books/{book}/toggle', [BookController::class, 'toggle'])->middleware('can:books.manage')->name('books.toggle');
        Route::get('/books/{book}/labels', [BookCopyController::class, 'labels'])->name('books.labels');
        Route::post('/books/{book}/copies', [BookCopyController::class, 'store'])->middleware('can:copies.adjust')->name('copies.store');
        Route::get('/copies', [BookCopyController::class, 'index'])->name('copies.index');
        Route::get('/copies/{copy}', [BookCopyController::class, 'show'])->name('copies.show');
        Route::put('/copies/{copy}', [BookCopyController::class, 'update'])->middleware('can:copies.adjust')->name('copies.update');
        Route::post('/copies/{copy}/status', [BookCopyController::class, 'status'])->middleware('can:copies.adjust')->name('copies.status');
        Route::get('/codes/barcode/{code}.svg', [CodeController::class, 'barcode'])->name('codes.barcode');
        Route::get('/codes/qr/{code}.svg', [CodeController::class, 'qr'])->name('codes.qr');
    });

    // Members
    Route::middleware('can:members.view')->group(function () {
        Route::get('/members/create', [MemberController::class, 'create'])->middleware('can:members.create')->name('members.create');
        Route::post('/members', [MemberController::class, 'store'])->middleware('can:members.create')->name('members.store');
        Route::get('/members/export', [MemberController::class, 'export'])->name('members.export');
        Route::get('/members', [MemberController::class, 'index'])->name('members.index');
        Route::get('/members/{member}', [MemberController::class, 'show'])->name('members.show');
        Route::get('/members/{member}/card', [MemberController::class, 'card'])->name('members.card');
        Route::get('/members/{member}/edit', [MemberController::class, 'edit'])->middleware('can:members.create')->name('members.edit');
        Route::put('/members/{member}', [MemberController::class, 'update'])->middleware('can:members.create')->name('members.update');
        Route::post('/members/{member}/renew', [MemberController::class, 'renew'])->middleware('can:members.manage')->name('members.renew');
        Route::post('/members/{member}/status', [MemberController::class, 'status'])->middleware('can:members.manage')->name('members.status');
    });

    // Circulation
    Route::middleware('can:circulation.checkout')->group(function () {
        Route::get('/checkout', [BorrowingController::class, 'create'])->name('checkout');
        Route::post('/checkout', [BorrowingController::class, 'store']);
        Route::get('/lookup/member', [BorrowingController::class, 'lookupMember'])->name('lookup.member');
        Route::get('/lookup/copy', [BorrowingController::class, 'lookupCopy'])->name('lookup.copy');
    });
    Route::middleware('can:circulation.return')->group(function () {
        Route::get('/return', [ReturnController::class, 'create'])->name('return');
        Route::post('/return', [ReturnController::class, 'store']);
        Route::get('/lookup/loan', [ReturnController::class, 'lookupLoan'])->name('lookup.loan');
    });
    Route::post('/loans/{detail}/renew', [BorrowingController::class, 'renew'])->middleware('can:circulation.renew')->name('loans.renew');
    Route::middleware('can:circulation.view')->group(function () {
        Route::get('/borrowings', [BorrowingController::class, 'index'])->name('borrowings.index');
        Route::get('/borrowings/{borrowing}', [BorrowingController::class, 'show'])->name('borrowings.show');
        Route::get('/borrowings/{borrowing}/receipt', [BorrowingController::class, 'receipt'])->name('borrowings.receipt');
        Route::get('/loans', [BorrowingController::class, 'loans'])->name('loans.index');
        Route::get('/returns', [ReturnController::class, 'index'])->name('returns.index');
        Route::get('/returns/{return}', [ReturnController::class, 'show'])->name('returns.show');
        Route::get('/returns/{return}/receipt', [ReturnController::class, 'receipt'])->name('returns.receipt');
    });
    Route::post('/borrowings/{borrowing}/cancel', [BorrowingController::class, 'cancel'])->middleware('can:circulation.cancel')->name('borrowings.cancel');

    // Reservations
    Route::middleware('can:reservations.view')->group(function () {
        Route::get('/reservations', [ReservationController::class, 'index'])->name('reservations.index');
        Route::get('/reservations/create', [ReservationController::class, 'create'])->middleware('can:reservations.manage')->name('reservations.create');
        Route::post('/reservations', [ReservationController::class, 'store'])->middleware('can:reservations.manage')->name('reservations.store');
        Route::post('/reservations/{reservation}/cancel', [ReservationController::class, 'cancel'])->middleware('can:reservations.manage')->name('reservations.cancel');
    });

    // Fines and payments
    Route::middleware('can:fines.view')->group(function () {
        Route::get('/fines', [FineController::class, 'index'])->name('fines.index');
        Route::get('/fines/member/{member}', [FineController::class, 'member'])->name('fines.member');
        Route::post('/fines/member/{member}/pay', [FineController::class, 'pay'])->middleware('can:fines.collect')->name('fines.pay');
        Route::post('/fines/member/{member}/charge', [FineController::class, 'charge'])->middleware('can:fines.adjust')->name('fines.charge');
        Route::post('/fines/{fine}/waive', [FineController::class, 'waive'])->middleware('can:fines.adjust')->name('fines.waive');
        Route::post('/fines/{fine}/cancel', [FineController::class, 'cancel'])->middleware('can:fines.adjust')->name('fines.cancel');
        Route::get('/payments', [FineController::class, 'payments'])->name('payments.index');
        Route::get('/payments/{payment}/receipt', [FineController::class, 'receipt'])->name('payments.receipt');
        Route::post('/payments/{payment}/reverse', [FineController::class, 'reverse'])->middleware('can:fines.adjust')->name('payments.reverse');
    });

    // Reports
    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/{report}', [ReportController::class, 'show'])->name('reports.show');

    // Alerts and audit
    Route::middleware('can:alerts.view')->group(function () {
        Route::get('/alerts', [AlertController::class, 'index'])->name('alerts.index');
        Route::post('/alerts/read-all', [AlertController::class, 'readAll'])->name('alerts.readAll');
        Route::post('/alerts/run', [AlertController::class, 'run'])->name('alerts.run');
        Route::post('/alerts/{alert}/read', [AlertController::class, 'read'])->name('alerts.read');
    });
    Route::middleware('can:audit.view')->group(function () {
        Route::get('/audit', [AuditController::class, 'index'])->name('audit.index');
        Route::get('/audit/{log}', [AuditController::class, 'show'])->name('audit.show');
    });

    // Configuration
    Route::prefix('config')->name('config.')->group(function () {
        Route::middleware('can:config.manage')->group(function () {
            Route::get('/settings', [SettingController::class, 'edit'])->name('settings');
            Route::put('/settings', [SettingController::class, 'update']);
            Route::resource('membership-types', MembershipTypeController::class)->except(['show', 'destroy'])->parameters(['membership-types' => 'type']);
            Route::get('/{lookup}', [LookupController::class, 'index'])->whereIn('lookup', ['categories', 'shelves', 'authors', 'publishers'])->name('lookups');
            Route::post('/{lookup}', [LookupController::class, 'store'])->whereIn('lookup', ['categories', 'shelves', 'authors', 'publishers'])->name('lookups.store');
            Route::put('/{lookup}/{id}', [LookupController::class, 'update'])->whereIn('lookup', ['categories', 'shelves', 'authors', 'publishers'])->name('lookups.update');
        });
        Route::middleware('can:users.manage')->group(function () {
            Route::resource('users', UserController::class)->except(['show', 'destroy']);
            Route::resource('roles', RoleController::class)->except(['show', 'destroy']);
        });
    });
});
