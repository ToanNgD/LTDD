<?php

use App\Http\Controllers\AccountActivityController;
use App\Http\Controllers\AdminMenuApprovalController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CheckinController;
use App\Http\Controllers\ComplaintController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\HeaderNotificationController;
use App\Http\Controllers\LocalRoleSwitchController;
use App\Http\Controllers\MealController;
use App\Http\Controllers\MealHistoryController;
use App\Http\Controllers\MealTransferController;
use App\Http\Controllers\MenuBatchController;
use App\Http\Controllers\MenuChangeRequestController;
use App\Http\Controllers\MenuController;
use App\Http\Controllers\NoticeController;
use App\Http\Controllers\NotificationInboxController;
use App\Http\Controllers\PasswordChangeController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ServiceCalendarController;
use App\Http\Controllers\SystemSettingController;
use App\Http\Middleware\EnsureActiveAccount;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\RememberInterfaceMode;
use Illuminate\Support\Facades\Route;

Route::view('/', 'home')->name('home');
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('login.store');

// UC-1.4, UC-1.5: Quên mật khẩu → xác minh OTP → đặt lại mật khẩu.
Route::get('/password/reset', [PasswordResetController::class, 'show'])->name('password.request');
Route::post('/password/email', [PasswordResetController::class, 'send'])->middleware('throttle:password-email')->name('password.email');
Route::post('/password/resend', [PasswordResetController::class, 'resend'])->middleware('throttle:password-email')->name('password.resend');
Route::post('/password/verify', [PasswordResetController::class, 'verify'])->middleware('throttle:password-reset')->name('password.verify');
Route::post('/password/reset', [PasswordResetController::class, 'reset'])->middleware('throttle:password-reset')->name('password.update');
Route::post('/password/cancel', [PasswordResetController::class, 'cancel'])->name('password.cancel');
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware(['auth', EnsureActiveAccount::class, EnsurePasswordChanged::class, RememberInterfaceMode::class])->group(function () {
    // UC-1.3: đổi mật khẩu (cũng dùng cho mật khẩu ban đầu).
    Route::get('/account/password', [PasswordChangeController::class, 'show'])->name('password.change.show');
    Route::post('/account/password/current', [PasswordChangeController::class, 'verifyCurrent'])->name('password.change.current');
    Route::post('/account/password/new', [PasswordChangeController::class, 'submitNew'])->name('password.change.new');
    Route::post('/account/password/resend', [PasswordChangeController::class, 'resend'])->name('password.change.resend');
    Route::post('/account/password/confirm', [PasswordChangeController::class, 'confirm'])->name('password.change.confirm');
    Route::post('/account/password/cancel', [PasswordChangeController::class, 'cancel'])->name('password.change.cancel');

    Route::post('/local-role-switch', [LocalRoleSwitchController::class, 'switch'])->name('local-role-switch.switch');
    Route::post('/local-role-switch/return', [LocalRoleSwitchController::class, 'returnToAdmin'])->name('local-role-switch.return');
    Route::get('/dashboard', [DashboardController::class, 'redirectByRole'])->name('dashboard');
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    // UC-2.6 / TKH18: nhật ký hoạt động của chính tài khoản.
    Route::get('/account/activity', [AccountActivityController::class, 'index'])->name('account.activity');
    Route::get('/notifications', [NotificationInboxController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read', [NotificationInboxController::class, 'markRead'])->name('notifications.read');
    Route::post('/notifications/open', [HeaderNotificationController::class, 'open'])->name('notifications.open');

    // TKH03: Bếp và Admin được cấp thêm quyền nghiệp vụ Nhân viên; quyền kiểm tra theo ma trận của vai trò Nhân viên.
    Route::middleware('role:employee,kitchen_staff,admin,admin_limited')->prefix('employee')->name('employee.')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'employee'])->name('dashboard');
        Route::get('/screens/{screen}', [DashboardController::class, 'employeeScreen'])
            ->where('screen', 'menu|registration|upcoming|notices|complaints|transfers')
            ->name('screens.show');
        Route::post('/meals', [MealController::class, 'store'])->middleware('permission:meals,create,employee')->name('meals.store');
        Route::delete('/meals', [MealController::class, 'cancel'])->middleware('permission:meals,delete,employee')->name('meals.cancel');
        Route::post('/meals/{meal}/change-date', [MealController::class, 'changeDate'])->middleware(['permission:meals,delete,employee', 'permission:meals,create,employee'])->name('meals.change-date');
        Route::post('/meals/{meal}/reissue-qr', [MealController::class, 'reissueQr'])->middleware('permission:meals,edit,employee')->name('meals.reissue-qr');
        Route::get('/meal-history', [MealHistoryController::class, 'index'])->middleware('permission:meals,view,employee')->name('meals.history');
        Route::get('/transfers', [MealTransferController::class, 'index'])->middleware('permission:meals,view,employee')->name('transfers.index');
        Route::post('/transfers', [MealTransferController::class, 'store'])->middleware('permission:meals,edit,employee')->name('transfers.store');
        Route::post('/transfers/preview', [MealTransferController::class, 'preview'])->middleware('permission:meals,edit,employee')->name('transfers.preview');
        Route::get('/transfers/preview', fn () => redirect()->route('employee.transfers.index'))->middleware('permission:meals,view,employee');
        Route::post('/transfers/{transfer}/accept', [MealTransferController::class, 'accept'])->middleware('permission:meals,create,employee')->name('transfers.accept');
        Route::post('/transfers/{transfer}/reject', [MealTransferController::class, 'reject'])->middleware('permission:meals,view,employee')->name('transfers.reject');
        Route::post('/transfers/{transfer}/cancel', [MealTransferController::class, 'cancel'])->middleware('permission:meals,edit,employee')->name('transfers.cancel');
        Route::post('/waitlist', [MealTransferController::class, 'joinWaitlist'])->middleware('permission:meals,create,employee')->name('waitlist.store');
        Route::delete('/waitlist/{waitlist}', [MealTransferController::class, 'leaveWaitlist'])->middleware('permission:meals,create,employee')->name('waitlist.destroy');
        Route::post('/complaints', [ComplaintController::class, 'store'])->middleware('permission:meals,view,employee')->name('complaints.store');
    });

    // Chức năng Bếp: chỉ tài khoản Bếp (Admin không check-in và không ghi đè No-show – CI02, NS05).
    Route::middleware('role:kitchen_staff')->prefix('kitchen')->name('kitchen.')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'kitchen'])->name('dashboard');
        Route::get('/screens/{screen}', [DashboardController::class, 'kitchenScreen'])
            ->where('screen', 'checkin|attendance|no-shows|menu|recent-menus')
            ->name('screens.show');
        Route::post('/menus', [MenuController::class, 'store'])->middleware('permission:menu,create')->name('menus.store');
        Route::post('/menus/batch', [MenuBatchController::class, 'store'])->middleware('permission:menu,create')->name('menus.batch.store');
        Route::post('/menus/import/preview', [MenuBatchController::class, 'preview'])->middleware('permission:menu,create')->name('menus.import.preview');
        Route::get('/menus/import/template', [MenuBatchController::class, 'template'])->middleware('permission:menu,view')->name('menus.import.template');
        Route::put('/menus/{date}', [MenuController::class, 'update'])->where('date', '\\d{4}-\\d{2}-\\d{2}')->middleware('permission:menu,edit')->name('menus.update');
        Route::post('/menus/submit-batch', [MenuController::class, 'submitBatch'])->middleware('permission:menu,edit')->name('menus.submit-batch');
        Route::post('/menus/{date}/submit', [MenuController::class, 'submit'])->middleware('permission:menu,edit')->name('menus.submit');
        Route::post('/menus/{menu}/change-requests', [MenuChangeRequestController::class, 'store'])->middleware('permission:menu,edit')->name('menus.change-requests.store');
        Route::post('/checkins/preview', [CheckinController::class, 'preview'])->middleware('permission:meals,edit')->name('checkins.preview');
        Route::post('/checkins', [CheckinController::class, 'store'])->middleware('permission:meals,edit')->name('checkins.store');
        Route::post('/checkins/{attendance}/override-no-show', [CheckinController::class, 'overrideNoShow'])->middleware('permission:meals,edit')->name('checkins.override-no-show');
        Route::get('/feedbacks', [ComplaintController::class, 'index'])->name('feedbacks.index');
        Route::post('/feedbacks/{complaint}', [ComplaintController::class, 'update'])->name('feedbacks.update');
        // TKE01–TKE03: Bếp xem báo cáo theo ngày/phòng ban và thống kê phản hồi.
        Route::get('/reports', [ReportController::class, 'index'])->middleware('permission:reports,view')->name('reports.index');
    });

    Route::middleware('role:admin,admin_limited')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'admin'])->name('dashboard');
        Route::get('/menu-approvals', [AdminMenuApprovalController::class, 'index'])
            ->middleware('permission:menu,view')
            ->name('menu-approvals');
        Route::get('/users', [AdminUserController::class, 'index'])->middleware('permission:users,view')->name('users.index');
        Route::post('/users', [AdminUserController::class, 'store'])->middleware('permission:users,create')->name('users.store');
        Route::post('/users/{user}/activate', [AdminUserController::class, 'activate'])->middleware('permission:users,edit')->name('users.activate');
        Route::post('/users/{user}/approve', [AdminUserController::class, 'activate'])->middleware('permission:users,edit')->name('users.approve');
        Route::put('/users/{user}', [AdminUserController::class, 'update'])->middleware('permission:users,edit')->name('users.update');
        Route::post('/users/{user}/toggle-block', [AdminUserController::class, 'toggleBlock'])->middleware('permission:users,edit')->name('users.toggle-block');
        Route::get('/departments', [DepartmentController::class, 'index'])->middleware('role:admin')->name('departments.index');
        Route::post('/departments', [DepartmentController::class, 'store'])->middleware('role:admin')->name('departments.store');
        Route::put('/departments/{department}', [DepartmentController::class, 'update'])->middleware('role:admin')->name('departments.update');
        Route::post('/menus/approve-batch', [MenuController::class, 'approveBatch'])->middleware('permission:menu,edit')->name('menus.approve-batch');
        Route::post('/menus/{date}/approve', [MenuController::class, 'approve'])->middleware('permission:menu,edit')->name('menus.approve');
        Route::post('/menus/{date}/reject', [MenuController::class, 'reject'])->middleware('permission:menu,edit')->name('menus.reject');
        Route::post('/menu-change-requests/{changeRequest}/review', [MenuChangeRequestController::class, 'review'])->middleware('role:admin')->name('menu-change-requests.review');
        Route::post('/complaints/{complaint}', [ComplaintController::class, 'update'])->middleware('role:admin')->name('complaints.update');
        Route::get('/complaints', [ComplaintController::class, 'index'])->middleware('role:admin')->name('complaints.index');
        Route::post('/notices', [NoticeController::class, 'store'])->middleware('role:admin')->name('notices.store');
        Route::get('/notices', [NoticeController::class, 'index'])->middleware('role:admin')->name('notices.index');
        Route::put('/notices/{notice}', [NoticeController::class, 'update'])->middleware('role:admin')->name('notices.update');
        Route::delete('/notices/{notice}', [NoticeController::class, 'destroy'])->middleware('role:admin')->name('notices.destroy');
        Route::get('/reports', [ReportController::class, 'index'])->middleware('permission:reports,view')->name('reports.index');
        Route::get('/reports/export', [ReportController::class, 'export'])->middleware('permission:reports,export')->name('reports.export');
        Route::get('/permissions', [PermissionController::class, 'index'])->middleware('role:admin')->name('permissions.index');
        Route::put('/permissions', [PermissionController::class, 'update'])->middleware('role:admin')->name('permissions.update');
        // UC-2.3, UC-2.4, HT05: cấu hình lịch phục vụ, tham số hệ thống và nhật ký nghiệp vụ.
        Route::get('/service-calendar', [ServiceCalendarController::class, 'index'])->middleware('role:admin')->name('service-calendar.index');
        Route::post('/service-calendar', [ServiceCalendarController::class, 'update'])->middleware('role:admin')->name('service-calendar.update');
        Route::get('/settings', [SystemSettingController::class, 'index'])->middleware('role:admin')->name('settings.index');
        Route::put('/settings', [SystemSettingController::class, 'update'])->middleware('role:admin')->name('settings.update');
        Route::get('/audit-logs', [AuditLogController::class, 'index'])->middleware('role:admin')->name('audit-logs.index');
    });
});
