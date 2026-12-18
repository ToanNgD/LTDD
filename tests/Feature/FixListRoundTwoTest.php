<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\MealCheckin;
use App\Models\MealRegistration;
use App\Models\Menu;
use App\Models\MenuChangeRequest;
use App\Models\Notification;
use App\Models\RolePermission;
use App\Models\ServiceCalendar;
use App\Models\User;
use App\Services\MealRegistrationService;
use App\Services\MenuService;
use App\Services\TimeSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Các lỗi nhóm kiểm thử ghi nhận ở tài liệu [PHP] FIX LỖI (lần 2). */
class FixListRoundTwoTest extends TestCase
{
    use RefreshDatabase;

    public function test_kitchen_and_admin_can_create_transfers_without_403(): void
    {
        $this->travelTo(Carbon::parse('2026-12-21 06:00:00'));
        foreach (['kitchen_staff', 'admin'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $meal = app(MealRegistrationService::class)->register($user, '2026-12-21');
            $this->travelTo(Carbon::parse('2026-12-21 09:00:00'));
            $this->actingAs($user)->post(route('employee.transfers.store'), ['meal_id' => $meal->id, 'type' => 'public'])
                ->assertSessionHasNoErrors()->assertSessionHas('success');
            $this->post(route('employee.waitlist.store'), ['serve_date' => '2026-12-22'])->assertStatus(302);
            $this->travelTo(Carbon::parse('2026-12-21 06:00:00'));
        }
    }

    public function test_change_request_is_accepted_when_only_line_breaks_differ(): void
    {
        // Lỗi 02: trình duyệt gửi xuống dòng CRLF; bản gốc lưu LF. Không được coi là "thực đơn đã được cập nhật".
        $this->travelTo(Carbon::parse('2026-12-28 09:00:00'));
        $kitchen = User::factory()->create(['role' => 'kitchen_staff']);
        $menu = Menu::create(['serve_date' => '2026-12-31', 'shift' => 'lunch', 'dishes' => "Cơm trắng\nGà rang\nRau luộc\nCanh cải", 'status' => 'approved']);
        $this->actingAs($kitchen);

        $this->post(route('kitchen.menus.change-requests.store', $menu), [
            'original_dishes' => "Cơm trắng\r\nGà rang\r\nRau luộc\r\nCanh cải",
            'proposed_dishes' => "Cơm trắng\r\nGà rang\r\nRau luộc\r\nCanh cải",
            'reason' => 'Thử giữ nguyên',
        ])->assertSessionHasErrors(['proposed_dishes' => 'Danh sách món ăn đề xuất chưa có thay đổi.']);

        $this->post(route('kitchen.menus.change-requests.store', $menu), [
            'original_dishes' => "Cơm trắng\r\nGà rang\r\nRau luộc\r\nCanh cải",
            'proposed_dishes' => "Cơm trắng\r\nGà kho\r\nRau luộc\r\nCanh cải",
            'reason' => 'Nhà cung cấp hết gà ta',
        ])->assertSessionHasNoErrors();
        $this->assertSame(1, MenuChangeRequest::where('status', 'pending')->count());
        $this->assertSame("Cơm trắng\nGà rang\nRau luộc\nCanh cải", $menu->fresh()->dishes);

        // Đề xuất trùng đang chờ bị chặn; bản gốc thật sự đổi vẫn được bảo vệ.
        $this->post(route('kitchen.menus.change-requests.store', $menu), [
            'original_dishes' => $menu->dishes, 'proposed_dishes' => 'Bún chả', 'reason' => 'Lần hai',
        ])->assertSessionHasErrors(['proposed_dishes' => 'Thực đơn đã có đề xuất điều chỉnh đang chờ phê duyệt.']);
        $other = Menu::create(['serve_date' => '2026-12-30', 'shift' => 'lunch', 'dishes' => "Cơm\nCá", 'status' => 'approved']);
        $this->post(route('kitchen.menus.change-requests.store', $other), [
            'original_dishes' => "Cơm\nThịt", 'proposed_dishes' => "Cơm\nTôm", 'reason' => 'Đổi món',
        ])->assertSessionHasErrors(['proposed_dishes' => 'Thực đơn đã được cập nhật. Vui lòng kiểm tra lại nội dung trước khi gửi đề xuất.']);

        // Admin duyệt: thay món, thông báo có ngày, món cũ và món mới.
        $employee = User::factory()->create();
        MealRegistration::create(['user_id' => $employee->id, 'serve_date' => '2026-12-31', 'shift' => 'lunch', 'status' => 'registered', 'source' => 'self']);
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post(route('admin.menu-change-requests.review', MenuChangeRequest::firstOrFail()), ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame("Cơm trắng\nGà kho\nRau luộc\nCanh cải", $menu->fresh()->dishes);
        $this->assertDatabaseHas('notifications', ['user_id' => $employee->id, 'type' => 'menu_changed']);
        $message = Notification::where('user_id', $employee->id)->where('type', 'menu_changed')->value('message');
        $this->assertStringContainsString("Món cũ:\nCơm trắng\nGà rang", $message);
        $this->assertStringContainsString("Món mới:\nCơm trắng\nGà kho", $message);
    }

    public function test_change_request_deadlines_count_working_days_from_the_service_calendar(): void
    {
        // Lỗi 03: tính lùi từ ngày áp dụng, bỏ Chủ nhật và ngày nghỉ cấu hình.
        $service = app(MenuService::class);
        $this->assertSame('2026-12-29 17:00', $service->changeRequestSubmitDeadline(Carbon::parse('2026-12-31'))->format('Y-m-d H:i'));
        $this->assertSame('2026-12-30 17:00', $service->changeRequestReviewDeadline(Carbon::parse('2026-12-31'))->format('Y-m-d H:i'));
        $this->assertSame('2026-12-25 17:00', $service->changeRequestSubmitDeadline(Carbon::parse('2026-12-28'))->format('Y-m-d H:i'));
        $this->assertSame('2026-12-26 17:00', $service->changeRequestReviewDeadline(Carbon::parse('2026-12-28'))->format('Y-m-d H:i'));

        ServiceCalendar::create(['date' => '2027-01-01', 'is_open' => false]);
        $this->assertSame('2026-12-30 17:00', $service->changeRequestSubmitDeadline(Carbon::parse('2027-01-02'))->format('Y-m-d H:i'));
        $this->assertSame('2026-12-31 17:00', $service->changeRequestReviewDeadline(Carbon::parse('2027-01-02'))->format('Y-m-d H:i'));

        ServiceCalendar::create(['date' => '2026-12-31', 'is_open' => false]);
        $this->assertSame('2026-12-29 17:00', $service->changeRequestSubmitDeadline(Carbon::parse('2027-01-02'))->format('Y-m-d H:i'));
        $this->assertSame('2026-12-30 17:00', $service->changeRequestReviewDeadline(Carbon::parse('2027-01-02'))->format('Y-m-d H:i'));
    }

    public function test_never_submitted_draft_can_be_saved_after_the_deadline_when_its_date_is_kept(): void
    {
        // Lỗi 01: nháp 24/12 chưa từng gửi, hạn chốt 19/12 17:00 đã qua.
        $this->travelTo(Carbon::parse('2026-12-21 09:00:00'));
        Menu::create(['serve_date' => '2026-12-24', 'shift' => 'lunch', 'dishes' => 'Cơm', 'status' => 'draft']);
        $this->actingAs(User::factory()->create(['role' => 'kitchen_staff']));

        $this->get(route('kitchen.screens.show', ['screen' => 'menu', 'edit_date' => '2026-12-24']))->assertOk()
            ->assertSee(MenuService::MSG_DAY_LOCKED);
        $this->put(route('kitchen.menus.update', '2026-12-24'), ['menu_date' => '2026-12-24', 'dishes' => '', 'kitchen_notes' => 'Chỉ sửa ghi chú'])
            ->assertSessionHasNoErrors()->assertSessionHas('success', 'Chỉnh sửa thực đơn thành công.');
        $this->assertSame('Chỉ sửa ghi chú', Menu::firstOrFail()->note);
        $this->assertSame('draft', Menu::firstOrFail()->status);

        $this->post(route('kitchen.menus.submit-batch'), ['dates' => ['2026-12-24']])
            ->assertSessionHas('menu_results', fn (array $rows) => $rows[0]['ok'] === false && $rows[0]['message'] === MenuService::MSG_DAY_LOCKED);

        // Đổi sang ngày ngoài tuần được phép thì bị chặn; sang ngày hợp lệ của tuần kế tiếp thì được.
        $this->put(route('kitchen.menus.update', '2026-12-24'), ['menu_date' => '2027-01-05', 'dishes' => 'Cơm'])
            ->assertSessionHasErrors(['menu_date' => MenuService::MSG_OUTSIDE_WEEK]);
        $this->put(route('kitchen.menus.update', '2026-12-24'), ['menu_date' => '2026-12-29', 'dishes' => 'Cơm'])->assertSessionHasNoErrors();
        $this->assertTrue(Menu::firstOrFail()->serve_date->isSameDay(Carbon::parse('2026-12-29')));
    }

    public function test_report_locked_count_excludes_days_not_yet_locked(): void
    {
        // 6.1: 3 suất của ngày đã chốt + 3 suất của ngày chưa chốt → số chốt 3, tạm tính 3.
        $this->travelTo(Carbon::parse('2026-12-21 09:00:00'));
        foreach (['2026-12-18', '2026-12-19', '2026-12-21', '2026-12-22', '2026-12-23', '2026-12-24'] as $date) {
            MealRegistration::create(['user_id' => User::factory()->create()->id, 'serve_date' => $date, 'shift' => 'lunch', 'status' => 'registered', 'source' => 'self']);
        }
        MealRegistration::whereDate('serve_date', '<', '2026-12-21')->update(['status' => 'checked_in']);

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('admin.reports.index', ['period' => 'custom', 'from' => '2026-12-18', 'to' => '2026-12-24']))
            ->assertOk()
            ->assertViewHas('totals', fn (array $totals) => $totals['locked_total'] === 3 && $totals['provisional'] === 3)
            ->assertViewHas('timelineRows');
    }

    public function test_job_title_must_be_chosen_from_the_list_and_legacy_values_are_kept(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $department = Department::create(['name' => 'Hành chính', 'code' => 'DEPT-HC']);
        $this->actingAs($admin);
        $payload = ['full_name' => 'Nhân viên A', 'department_id' => $department->id, 'personal_email' => 'nv.a@gmail.test'];

        $this->post(route('admin.users.store'), $payload)->assertSessionHasErrors(['job_title' => 'Vui lòng chọn vị trí công việc.']);
        $this->post(route('admin.users.store'), $payload + ['job_title' => 'Tự gõ'])->assertSessionHasErrors(['job_title' => 'Vị trí công việc không có trong danh sách.']);
        $this->post(route('admin.users.store'), $payload + ['job_title' => 'Hành chính - Kế toán'])->assertSessionHasNoErrors();

        $legacy = User::factory()->create(['job_title' => 'Trưởng ca cũ', 'department_id' => $department->id]);
        $this->put(route('admin.users.update', $legacy), ['full_name' => 'B', 'job_title' => 'Trưởng ca cũ', 'department_id' => $department->id, 'role' => 'employee'])->assertSessionHasNoErrors();
        $this->put(route('admin.users.update', $legacy), ['full_name' => 'B', 'job_title' => 'Không có', 'department_id' => $department->id, 'role' => 'employee'])->assertSessionHasErrors('job_title');
        $this->get(route('admin.users.index'))->assertOk()->assertSee('<select id="job_title" class="form-select" name="job_title" required>', false)->assertSee('Trưởng ca cũ (giá trị cũ)');
    }

    public function test_admin_role_is_always_full_access_on_the_permission_screen(): void
    {
        RolePermission::query()->where('role', 'admin')->update(['can_view' => false, 'can_create' => false, 'can_edit' => false, 'can_delete' => false, 'can_export' => false]);
        $newAdmin = User::factory()->create(['role' => 'admin']);

        $html = $this->actingAs($newAdmin)->get(route('admin.permissions.index'))->assertOk()
            ->assertSee('Quản trị viên (Admin + Nhân viên)')->assertSee('TOÀN QUYỀN')->assertSee('Admin giới hạn (admin phụ)')->getContent();
        $this->assertSame(25, substr_count($html, 'checked disabled'));
        $this->get(route('admin.reports.index'))->assertOk();

        // Lưu phân quyền không ghi đè quyền của vai trò admin.
        $this->put(route('admin.permissions.update'), ['permissions' => [
            ['role' => 'admin', 'module' => 'users', 'can_view' => 0, 'can_create' => 0, 'can_edit' => 0, 'can_delete' => 0, 'can_export' => 0],
            ['role' => 'employee', 'module' => 'notices', 'can_view' => 1, 'can_create' => 0, 'can_edit' => 0, 'can_delete' => 0, 'can_export' => 0],
        ]])->assertSessionHasNoErrors();
        $this->get(route('admin.users.index'))->assertOk();
    }

    public function test_employee_menu_guidance_follows_the_registration_window(): void
    {
        // 21/12 đã hết hạn, 28/12 đang mở, 05/01 chưa mở; không có thực đơn nào.
        $this->travelTo(Carbon::parse('2026-12-23 09:00:00'));
        $employee = User::factory()->create();
        $this->actingAs($employee);

        $this->get(route('employee.screens.show', ['screen' => 'menu', 'date' => '2026-12-21']))->assertOk()
            ->assertSee('Đã hết hạn đăng ký ngày này (hạn chót 08:00 ngày 21/12/2026), hiện không thể đăng ký.')
            ->assertDontSee('Bạn vẫn đăng ký suất bình thường');
        $this->get(route('employee.screens.show', ['screen' => 'menu', 'date' => '2026-12-28']))->assertOk()
            ->assertSee('Bạn vẫn có thể đăng ký suất ăn cho ngày này vì đăng ký không phụ thuộc thực đơn.');
        $this->get(route('employee.screens.show', ['screen' => 'menu', 'date' => '2027-01-05']))->assertOk()
            ->assertSee('Ngày này chưa mở đăng ký; bạn có thể đăng ký từ 00:00 ngày 29/12/2026.');

        // Tuần hiện tại: chọn sẵn hôm nay; ngày đã đăng ký được đánh dấu để làm mờ.
        app(MealRegistrationService::class)->register($employee, '2026-12-24');
        $this->get(route('employee.screens.show', 'menu'))->assertOk()
            ->assertSee('data-menu-tab="2026-12-23" role="tab" aria-selected="true"', false)
            ->assertSee('data-menu-tab="2026-12-21" role="tab" aria-selected="false"', false)
            ->assertSee('is-registered', false)->assertSee('title="Thứ Năm 24/12/2026 · Đã đăng ký"', false)
            ->assertSee('Suất ăn sắp tới của bạn')->assertSee('id="meal-qr-', false)->assertSee('id="meal-detail-', false);
    }

    public function test_employee_overview_switches_weeks_and_history_lists_meals_with_details(): void
    {
        $this->travelTo(Carbon::parse('2026-12-21 06:00:00'));
        $employee = User::factory()->create();
        $meal = app(MealRegistrationService::class)->register($employee, '2026-12-22');
        $this->travelTo(Carbon::parse('2026-12-29 09:00:00'));
        $this->actingAs($employee);

        $this->get(route('employee.dashboard'))->assertOk()->assertSee('Lịch suất ăn tuần này')->assertDontSee('id="overview-detail-'.$meal->id.'"', false);
        $this->get(route('employee.dashboard', ['week' => '2026-12-21']))->assertOk()
            ->assertSee('data-bs-target="#overview-detail-'.$meal->id.'"', false)->assertSee('id="overview-detail-'.$meal->id.'"', false);

        $this->get(route('employee.meals.history', ['status' => 'no_show']))->assertOk()
            ->assertSee('data-row-modal="#history-detail-'.$meal->id.'"', false)
            ->assertSee('Diễn biến của suất')->assertSee('Thứ Ba 22/12/2026');
        $this->get(route('employee.meals.history', ['status' => 'checked_in']))->assertOk()->assertSee('Không có suất ăn phù hợp với bộ lọc');
    }

    public function test_admin_overview_lists_only_pending_work_and_kitchen_attendance_shows_context(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        $kitchen = User::factory()->create(['role' => 'kitchen_staff']);
        Menu::create(['serve_date' => '2026-12-18', 'shift' => 'lunch', 'dishes' => 'Bún chả đã duyệt', 'status' => 'approved']);
        app(MenuService::class)->saveDraft($kitchen, ['menu_date' => '2026-12-21', 'dishes' => 'Cơm gà chờ duyệt']);
        app(MenuService::class)->submit('2026-12-21', $kitchen);

        $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('admin.dashboard'))->assertOk()
            ->assertSee('Việc cần xử lý')->assertSee('Cơm gà chờ duyệt')->assertDontSee('Bún chả đã duyệt')
            ->assertSee('admin-kpi-grid--one-row', false);

        $this->actingAs($kitchen)->get(route('kitchen.screens.show', 'attendance'))->assertOk()
            ->assertSee('Ca trưa · phát suất')->assertSee('Tải lại dữ liệu')->assertSee('Không có suất No-show trong ngày.');
        $this->get(route('kitchen.dashboard'))->assertOk()->assertSee('Mở rộng')->assertSee('day-stats-grid', false);
    }

    public function test_csv_saved_by_vietnamese_excel_with_day_month_year_dates_is_read_correctly(): void
    {
        // S10: mở tệp mẫu bằng Excel tiếng Việt rồi lưu lại, cột ngày thành dd/mm/yyyy.
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        $file = UploadedFile::fake()->createWithContent('menu.csv', "ngay;mon_an;ghi_chu\n21/12/2026;Cơm gà;\n2/1/2027;Cá kho;\n31/02/2026;Lỗi ngày;\n");

        $this->actingAs(User::factory()->create(['role' => 'kitchen_staff']))->post(route('kitchen.menus.import.preview'), ['file' => $file])
            ->assertOk()->assertViewHas('batchRows', fn (array $rows) => array_column($rows, 'menu_date') === ['2026-12-21', '2027-01-02', '31/02/2026']);
        $this->assertDatabaseCount('menus', 0);
    }

    public function test_repeated_sync_expires_a_change_request_once_and_keeps_the_official_menu(): void
    {
        // V02: đề xuất còn chờ sau hạn xét (30/12 17:00 cho ngày 31/12) chuyển Hết hạn duyệt, báo Bếp một lần.
        $this->travelTo(Carbon::parse('2026-12-28 09:00:00'));
        $kitchen = User::factory()->create(['role' => 'kitchen_staff']);
        $menu = Menu::create(['serve_date' => '2026-12-31', 'shift' => 'lunch', 'dishes' => "Cơm\nGà rang", 'status' => 'approved']);
        app(MenuService::class)->requestChange($menu, $kitchen, ['proposed_dishes' => "Cơm\nGà kho", 'reason' => 'Hết gà ta', 'original_dishes' => $menu->dishes]);

        $this->travelTo(Carbon::parse('2026-12-30 17:00:01'));
        app(TimeSyncService::class)->syncTimeBasedStatuses();
        app(TimeSyncService::class)->syncTimeBasedStatuses();

        $this->assertSame('expired', MenuChangeRequest::firstOrFail()->status);
        $this->assertSame("Cơm\nGà rang", $menu->fresh()->dishes);
        $this->assertSame(1, Notification::where('user_id', $kitchen->id)->where('type', 'menu_change_expired')->count());
    }

    public function test_history_page_offers_feedback_for_meals_still_in_the_window(): void
    {
        // Nút Phản hồi trong Chi tiết suất ăn ở trang Lịch sử: bấm được khi suất còn hạn, kèm form gửi phản hồi.
        $this->travelTo(Carbon::parse('2026-12-18 13:00:00'));
        $employee = User::factory()->create();
        $eligible = MealRegistration::create(['user_id' => $employee->id, 'serve_date' => '2026-12-17', 'shift' => 'lunch', 'status' => 'checked_in', 'source' => 'self']);
        MealCheckin::create(['meal_registration_id' => $eligible->id, 'method' => 'qr', 'checked_at' => '2026-12-17 11:45:00']);
        $expired = MealRegistration::create(['user_id' => $employee->id, 'serve_date' => '2026-12-15', 'shift' => 'lunch', 'status' => 'checked_in', 'source' => 'self']);
        MealCheckin::create(['meal_registration_id' => $expired->id, 'method' => 'qr', 'checked_at' => '2026-12-15 11:45:00']);

        $this->actingAs($employee)->get(route('employee.meals.history'))->assertOk()
            ->assertSee('data-feedback-meal-id="'.$eligible->id.'"', false)
            ->assertDontSee('data-feedback-meal-id="'.$expired->id.'"', false)
            ->assertSee('id="employee-complaint-modal"', false);
        $this->assertFileExists(base_path('.env.example'));
    }
}
