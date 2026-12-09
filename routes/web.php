<?php

use App\Http\Controllers\AdminMealOverrideController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CheckinController;
use App\Http\Controllers\ComplaintController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GuestBookingController;
use App\Http\Controllers\MealController;
use App\Http\Controllers\MealHistoryController;
use App\Http\Controllers\MenuController;
use App\Http\Controllers\MenuNotificationController;
use App\Http\Controllers\MenuTemplateController;
use App\Http\Controllers\NoShowController;
use App\Http\Controllers\NoticeController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'home')->name('home');
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,15')->name('login.store');
Route::get('/password/reset', [PasswordResetController::class, 'show'])->name('password.request');
Route::post('/password/email', [PasswordResetController::class, 'send'])->middleware('throttle:5,15')->name('password.email');
Route::post('/password/reset', [PasswordResetController::class, 'reset'])->middleware('throttle:5,15')->name('password.update');
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'redirectByRole'])->name('dashboard');
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::get('/menu-notifications', [MenuNotificationController::class, 'index'])->name('menu-notifications.index');
    Route::post('/menu-notifications/read', [MenuNotificationController::class, 'markRead'])->name('menu-notifications.read');

    Route::middleware('role:employee')->prefix('employee')->name('employee.')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'employee'])->name('dashboard');
        Route::post('/meals', [MealController::class, 'store'])->middleware('permission:meals,create')->name('meals.store');
        Route::delete('/meals', [MealController::class, 'cancel'])->middleware('permission:meals,delete')->name('meals.cancel');
        Route::get('/meal-history', [MealHistoryController::class, 'index'])->middleware('permission:meals,view')->name('meals.history');
        Route::post('/guest-bookings', [GuestBookingController::class, 'store'])->middleware('permission:meals,create')->name('guest-bookings.store');
        Route::delete('/guest-bookings/{booking}', [GuestBookingController::class, 'cancel'])->middleware('permission:meals,delete')->name('guest-bookings.cancel');
        Route::post('/complaints', [ComplaintController::class, 'store'])->name('complaints.store');
        Route::post('/complaints/{complaint}/seen', [ComplaintController::class, 'markSeen'])->name('complaints.seen');
    });

    Route::middleware('role:kitchen_staff,admin')->prefix('kitchen')->name('kitchen.')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'kitchen'])->name('dashboard');
        Route::post('/menus', [MenuController::class, 'store'])->middleware('permission:menu,create')->name('menus.store');
        Route::post('/menus/{date}/submit', [MenuController::class, 'submit'])->middleware('permission:menu,edit')->name('menus.submit');
        Route::get('/menu-templates', [MenuTemplateController::class, 'index'])->middleware('permission:menu,view')->name('menu-templates.index');
        Route::post('/menu-templates', [MenuTemplateController::class, 'store'])->middleware('permission:menu,create')->name('menu-templates.store');
        Route::post('/menu-templates/{template}/meals', [MenuTemplateController::class, 'addMeal'])->middleware('permission:menu,edit')->name('menu-templates.meals.store');
        Route::post('/menu-templates/{template}/apply', [MenuTemplateController::class, 'apply'])->middleware('permission:menu,edit')->name('menu-templates.apply');
        Route::delete('/menu-templates/{template}', [MenuTemplateController::class, 'destroy'])->middleware('permission:menu,delete')->name('menu-templates.destroy');
        Route::post('/checkins', [CheckinController::class, 'store'])->middleware('permission:meals,edit')->name('checkins.store');
        Route::post('/checkins/{attendance}/undo', [CheckinController::class, 'undo'])->middleware('permission:meals,edit')->name('checkins.undo');
        Route::post('/no-shows', [NoShowController::class, 'store'])->middleware('permission:meals,edit')->name('no-shows.store');
    });

    Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'admin'])->name('dashboard');
        Route::get('/users', [AdminUserController::class, 'index'])->middleware('permission:users,view')->name('users.index');
        Route::post('/users', [AdminUserController::class, 'store'])->middleware('permission:users,create')->name('users.store');
        Route::post('/users/{user}/approve', [AdminUserController::class, 'approve'])->middleware('permission:users,edit')->name('users.approve');
        Route::post('/users/{user}/toggle-block', [AdminUserController::class, 'toggleBlock'])->middleware('permission:users,edit')->name('users.toggle-block');
        Route::post('/meals/override', [AdminMealOverrideController::class, 'store'])->name('meals.override');
        Route::post('/menus/{date}/approve', [MenuController::class, 'approve'])->middleware('permission:menu,edit')->name('menus.approve');
        Route::post('/menus/{date}/reject', [MenuController::class, 'reject'])->middleware('permission:menu,edit')->name('menus.reject');
        Route::post('/complaints/{complaint}', [ComplaintController::class, 'update'])->name('complaints.update');
        Route::get('/complaints', [ComplaintController::class, 'index'])->name('complaints.index');
        Route::post('/notices', [NoticeController::class, 'store'])->name('notices.store');
        Route::get('/notices', [NoticeController::class, 'index'])->name('notices.index');
        Route::put('/notices/{notice}', [NoticeController::class, 'update'])->name('notices.update');
        Route::delete('/notices/{notice}', [NoticeController::class, 'destroy'])->name('notices.destroy');
        Route::get('/reports', [ReportController::class, 'index'])->middleware('permission:reports,view')->name('reports.index');
        Route::get('/reports/export', [ReportController::class, 'export'])->middleware('permission:reports,export')->name('reports.export');
        Route::get('/permissions', [PermissionController::class, 'index'])->name('permissions.index');
        Route::put('/permissions', [PermissionController::class, 'update'])->name('permissions.update');
    });
});
