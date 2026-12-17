<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\RolePermission;
use App\Models\ServiceCalendar;
use App\Models\User;
use App\Services\MenuService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class MenuBatchTest extends TestCase
{
    use RefreshDatabase;

    public function test_creation_screen_filters_menus_by_date_and_status(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        Menu::create(['serve_date' => '2026-12-21', 'shift' => 'lunch', 'dishes' => 'Cơm gà', 'status' => 'draft']);
        Menu::create(['serve_date' => '2026-12-22', 'shift' => 'lunch', 'dishes' => 'Cá kho', 'status' => 'draft']);
        Menu::create(['serve_date' => '2026-12-23', 'shift' => 'lunch', 'dishes' => 'Thịt kho', 'status' => 'approved']);
        Menu::create(['serve_date' => '2026-12-24', 'shift' => 'lunch', 'dishes' => 'Bún bò', 'status' => 'draft']);

        $response = $this->actingAs(User::factory()->create(['role' => 'kitchen_staff']))->get(route('kitchen.screens.show', [
            'screen' => 'menu', 'status' => 'draft', 'date_from' => '2026-12-21', 'date_to' => '2026-12-23', 'sort' => 'date_desc',
        ]));

        $response->assertOk()->assertViewHas('menus', fn ($menus): bool => $menus->pluck('dishes')->all() === ['Cá kho', 'Cơm gà'])
            ->assertDontSee('Chi phí dự kiến');
    }

    public function test_menu_list_paginates_beyond_the_previous_fourteen_menu_limit(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        for ($day = 1; $day <= 15; $day++) {
            Menu::create(['serve_date' => Carbon::parse('2027-01-01')->addDays($day - 1), 'shift' => 'lunch', 'dishes' => 'Món ngày '.$day, 'status' => 'draft']);
        }

        $response = $this->actingAs(User::factory()->create(['role' => 'kitchen_staff']))->get(route('kitchen.screens.show', [
            'screen' => 'menu', 'date_to' => '2027-01-15', 'sort' => 'date_asc', 'page' => 2,
        ]));

        $response->assertOk()->assertViewHas('menus', fn ($menus): bool => $menus->total() === 15 && $menus->pluck('dishes')->all() === ['Món ngày 11', 'Món ngày 12', 'Món ngày 13', 'Món ngày 14', 'Món ngày 15']);
    }

    public function test_menu_list_rejects_invalid_sort_status_and_reversed_dates(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'kitchen_staff']))
            ->get(route('kitchen.screens.show', ['screen' => 'menu', 'sort' => 'invalid', 'status' => 'invalid', 'date_from' => '2026-12-23', 'date_to' => '2026-12-21']))
            ->assertSessionHasErrors(['sort', 'status', 'date_to']);
    }

    public function test_multiple_days_are_saved_and_submitted_as_independent_menus(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 16:59:00'));
        $kitchen = User::factory()->create(['role' => 'kitchen_staff']);

        // "Lưu và gửi duyệt": lưu Nháp trước rồi mở hộp thoại xác nhận, chưa gửi Admin.
        $this->actingAs($kitchen)->post(route('kitchen.menus.batch.store'), ['menus' => [
            ['menu_date' => '2026-12-21', 'dishes' => 'Cơm gà'],
            ['menu_date' => '2026-12-22', 'dishes' => 'Cá kho'],
        ], 'submit_now' => 1])->assertSessionHasNoErrors()->assertRedirect(route('kitchen.screens.show', 'menu'))
            ->assertSessionHas('menu_confirm_dates', ['2026-12-21', '2026-12-22']);
        $this->assertSame(2, Menu::where('status', 'draft')->count());
        $this->assertDatabaseMissing('notifications', ['type' => 'menu_submitted']);
        $this->get(route('kitchen.screens.show', 'menu'))->assertOk()->assertSee('Xác nhận gửi duyệt thực đơn')
            ->assertViewHas('confirmMenus', fn ($menus) => $menus->count() === 2);

        // Xác nhận: gửi từng ngày độc lập.
        $this->post(route('kitchen.menus.submit-batch'), ['dates' => ['2026-12-21', '2026-12-22']])->assertRedirect(route('kitchen.screens.show', 'menu'));
        $this->assertDatabaseCount('menus', 2);
        $this->assertSame(2, Menu::where('status', 'pending')->count());
        $this->assertSame('2026-12-19 17:00:00', Menu::firstOrFail()->approval_deadline->format('Y-m-d H:i:s'));
    }

    public function test_duplicate_day_in_a_batch_is_skipped_and_the_first_row_is_saved(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        $this->actingAs(User::factory()->create(['role' => 'kitchen_staff']));

        $this->post(route('kitchen.menus.batch.store'), ['menus' => [
            ['menu_date' => '2026-12-21', 'dishes' => 'Cơm gà'],
            ['menu_date' => '2026-12-21', 'dishes' => 'Cá kho'],
        ]])->assertSessionHasNoErrors()->assertSessionHas('menu_results', fn (array $rows) => collect($rows)->contains(fn ($row) => ! $row['ok'] && str_contains($row['message'], 'bị lặp')));

        $this->assertDatabaseCount('menus', 1);
        $this->assertSame('Cơm gà', Menu::firstOrFail()->dishes);
    }

    public function test_invalid_days_are_skipped_and_valid_days_are_still_saved(): void
    {
        // S01: 1 ngày hợp lệ + 1 ngày nghỉ + 1 ngày đã có thực đơn + 1 ngày ngoài tuần được phép lập.
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        ServiceCalendar::create(['date' => '2026-12-22', 'is_open' => false]);
        Menu::create(['serve_date' => '2026-12-24', 'shift' => 'lunch', 'dishes' => 'Món cũ', 'status' => 'draft']);

        $this->actingAs(User::factory()->create(['role' => 'kitchen_staff']))->post(route('kitchen.menus.batch.store'), ['menus' => [
            ['menu_date' => '2026-12-21', 'dishes' => 'Cơm gà'],
            ['menu_date' => '2026-12-22', 'dishes' => 'Cá kho'],
            ['menu_date' => '2026-12-24', 'dishes' => 'Món mới'],
            ['menu_date' => '2026-12-29', 'dishes' => 'Tuần sau nữa'],
        ]])->assertSessionHasNoErrors()->assertSessionHas('menu_results', function (array $rows): bool {
            $messages = collect($rows)->pluck('message', 'date');

            return $messages['2026-12-21'] === 'Đã lưu ở trạng thái Nháp'
                && $messages['2026-12-22'] === MenuService::MSG_CLOSED_DAY
                && $messages['2026-12-24'] === MenuService::MSG_EXISTS
                && $messages['2026-12-29'] === MenuService::MSG_OUTSIDE_WEEK;
        });

        $this->assertDatabaseCount('menus', 2);
        $this->assertDatabaseHas('menus', ['serve_date' => '2026-12-21 00:00:00', 'status' => 'draft']);
        $this->assertSame('Món cũ', Menu::whereDate('serve_date', '2026-12-24')->value('dishes'));
    }

    public function test_batch_with_no_valid_day_saves_nothing_and_reports_each_row(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        $this->actingAs(User::factory()->create(['role' => 'kitchen_staff']))->post(route('kitchen.menus.batch.store'), ['menus' => [
            ['menu_date' => '2026-12-27', 'dishes' => 'Chủ nhật'],
            ['menu_date' => '', 'dishes' => 'Chưa chọn ngày'],
        ], 'submit_now' => 1])->assertSessionHasErrors(['menus.0.menu_date' => MenuService::MSG_CLOSED_DAY, 'menus.1.menu_date' => 'Vui lòng chọn ngày áp dụng.'])
            ->assertSessionMissing('menu_confirm_dates');

        $this->assertDatabaseCount('menus', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_menus_cannot_be_created_after_the_saturday_deadline_for_next_week(): void
    {
        $this->travelTo(Carbon::parse('2026-12-19 17:00:01'));
        $this->actingAs(User::factory()->create(['role' => 'kitchen_staff']))->post(route('kitchen.menus.batch.store'), ['menus' => [
            ['menu_date' => '2026-12-21', 'dishes' => 'Cơm gà'],
        ]])->assertSessionHasErrors(['menus.0.menu_date' => MenuService::MSG_CREATE_CLOSED]);
        $this->get(route('kitchen.screens.show', 'menu'))->assertOk()->assertSee(MenuService::MSG_CREATE_CLOSED);

        $this->assertDatabaseCount('menus', 0);
    }

    public function test_dishes_are_normalized_one_per_line(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        $this->actingAs(User::factory()->create(['role' => 'kitchen_staff']))->post(route('kitchen.menus.batch.store'), ['menus' => [
            ['menu_date' => '2026-12-21', 'dishes' => "Cơm trắng;  Cá kho \n\n  Canh cải  "],
        ]])->assertSessionHasNoErrors();

        $this->assertSame("Cơm trắng\nCá kho\nCanh cải", Menu::firstOrFail()->dishes);
    }

    public function test_csv_is_previewed_before_persistence(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        $file = UploadedFile::fake()->createWithContent('menu.csv', "ngay,mon_an,ghi_chu\n2026-12-21,Cơm gà,Ít muối\n2026-12-22,Cá kho,\n");

        $response = $this->actingAs(User::factory()->create(['role' => 'kitchen_staff']))->post(route('kitchen.menus.import.preview'), ['file' => $file]);

        $response->assertOk()->assertViewHas('batchRows', fn ($rows) => count($rows) === 2 && $rows[0]['dishes'] === 'Cơm gà');
        $this->assertDatabaseCount('menus', 0);
    }

    public function test_excel_template_can_be_uploaded_and_previewed(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        $this->actingAs(User::factory()->create(['role' => 'kitchen_staff']));
        $template = $this->get(route('kitchen.menus.import.template', ['format' => 'xlsx']))->assertOk()->streamedContent();

        $this->post(route('kitchen.menus.import.preview'), ['file' => UploadedFile::fake()->createWithContent('menu.xlsx', $template)])
            ->assertOk()->assertViewHas('batchRows', fn ($rows) => count($rows) === 6);

        $this->assertDatabaseCount('menus', 0);
    }

    public function test_employee_cannot_import_or_create_menus(): void
    {
        $this->actingAs(User::factory()->create())->post(route('kitchen.menus.batch.store'), ['menus' => []])->assertForbidden();
        $this->get(route('kitchen.menus.import.template'))->assertForbidden();
    }

    public function test_late_submission_is_flagged_and_saturday_deadline_expires_pending_menus_with_fallback(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10 09:00:00'));
        $kitchen = User::factory()->create(['role' => 'kitchen_staff']);
        $admin = User::factory()->create(['role' => 'admin']);
        $service = app(MenuService::class);
        $service->saveDraft($kitchen, ['menu_date' => '2026-12-15', 'dishes' => 'Bún chả']);
        $service->submit('2026-12-15', $kitchen);
        $service->approve('2026-12-15', $admin);

        $this->travelTo(Carbon::parse('2026-12-17 17:00:00'));
        $first = $service->saveDraft($kitchen, ['menu_date' => '2026-12-21', 'dishes' => 'Cơm gà']);
        $service->submit('2026-12-21', $kitchen);
        $this->assertFalse($first->fresh()->is_late_submit);
        $this->travelTo(Carbon::parse('2026-12-17 17:00:01'));
        $second = $service->saveDraft($kitchen, ['menu_date' => '2026-12-22', 'dishes' => 'Cá kho']);
        $service->submit('2026-12-22', $kitchen);
        $this->assertTrue($second->fresh()->is_late_submit);

        $this->travelTo(Carbon::parse('2026-12-19 17:00:01'));
        try {
            $service->approve('2026-12-22', $admin);
            $this->fail('Không được duyệt sau hạn chốt 17:00 thứ Bảy.');
        } catch (ValidationException) {
        }

        $this->assertSame('expired', $second->fresh()->status);
        $this->assertDatabaseHas('menu_publications', ['serve_date' => '2026-12-22 00:00:00', 'source_type' => 'fallback', 'dishes_snapshot' => 'Bún chả']);
        $this->assertDatabaseMissing('menu_publications', ['serve_date' => '2026-12-27 00:00:00']);
    }

    public function test_incomplete_draft_can_be_saved_but_not_submitted(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        $this->actingAs(User::factory()->create(['role' => 'kitchen_staff']));
        $this->post(route('kitchen.menus.batch.store'), ['menus' => [['menu_date' => '2026-12-21', 'dishes' => '']], 'submit_now' => 0])->assertSessionHasNoErrors();

        $this->post(route('kitchen.menus.submit-batch'), ['dates' => ['2026-12-21']])
            ->assertSessionHas('menu_results', fn (array $rows) => $rows[0]['ok'] === false && $rows[0]['message'] === MenuService::MSG_NO_DISHES);

        $this->assertSame('draft', Menu::firstOrFail()->status);
        $this->assertDatabaseMissing('notifications', ['type' => 'menu_submitted']);
    }

    public function test_upload_rejects_bad_headers_without_persisting_data(): void
    {
        $file = UploadedFile::fake()->createWithContent('menu.csv', "date,food\n2026-12-21,Cơm\n");

        $this->actingAs(User::factory()->create(['role' => 'kitchen_staff']))->post(route('kitchen.menus.import.preview'), ['file' => $file])->assertSessionHasErrors('file');

        $this->assertDatabaseCount('menus', 0);
    }

    public function test_existing_menu_is_not_overwritten_by_batch_import(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        $menu = Menu::create(['serve_date' => '2026-12-21', 'shift' => 'lunch', 'dishes' => 'Món cũ', 'status' => 'approved']);

        $this->actingAs(User::factory()->create(['role' => 'kitchen_staff']))->post(route('kitchen.menus.batch.store'), ['menus' => [['menu_date' => '2026-12-21', 'dishes' => 'Món mới']]])->assertSessionHasErrors('menus.0.menu_date');

        $this->assertSame('Món cũ', $menu->fresh()->dishes);
        $this->assertDatabaseCount('menus', 1);
    }

    public function test_create_permission_does_not_bypass_submit_permission(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        RolePermission::updateOrCreate(['role' => 'kitchen_staff', 'module' => 'menu'], ['can_create' => true, 'can_edit' => false]);

        $this->actingAs(User::factory()->create(['role' => 'kitchen_staff']))->post(route('kitchen.menus.batch.store'), ['menus' => [['menu_date' => '2026-12-21', 'dishes' => 'Cơm gà']], 'submit_now' => 1])->assertForbidden();

        $this->assertDatabaseCount('menus', 0);
    }

    public function test_old_csv_template_with_cost_column_is_still_accepted(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        $file = UploadedFile::fake()->createWithContent('menu.csv', "ngay,mon_an,ghi_chu,chi_phi\n2026-12-21,Cơm gà,Ít muối,30000\n");

        $this->actingAs(User::factory()->create(['role' => 'kitchen_staff']))->post(route('kitchen.menus.import.preview'), ['file' => $file])
            ->assertOk()->assertViewHas('batchRows', fn ($rows) => count($rows) === 1 && ! array_key_exists('estimated_cost', $rows[0]));
    }

    public function test_approved_or_pending_menu_edit_link_does_not_open_the_form(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        Menu::create(['serve_date' => '2026-12-21', 'shift' => 'lunch', 'dishes' => 'Cơm gà', 'status' => 'approved']);
        Menu::create(['serve_date' => '2026-12-22', 'shift' => 'lunch', 'dishes' => 'Cá kho', 'status' => 'pending', 'submitted_at' => now()]);
        $this->actingAs(User::factory()->create(['role' => 'kitchen_staff']));

        $this->get(route('kitchen.screens.show', ['screen' => 'menu', 'edit_date' => '2026-12-21']))
            ->assertRedirect(route('kitchen.screens.show', 'menu'))->assertSessionHas('warning', 'Thực đơn đã được phê duyệt, không thể chỉnh sửa trực tiếp.');
        $this->get(route('kitchen.screens.show', ['screen' => 'menu', 'edit_date' => '2026-12-22']))
            ->assertRedirect(route('kitchen.screens.show', 'menu'))->assertSessionHas('warning', 'Thực đơn đang chờ phê duyệt, không thể chỉnh sửa.');
        $this->put(route('kitchen.menus.update', '2026-12-21'), ['dishes' => 'Đổi món'])->assertSessionHasErrors('status');
    }

    public function test_rejected_menu_edit_form_shows_admin_reason_and_submit_opens_confirmation(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        Menu::create(['serve_date' => '2026-12-21', 'shift' => 'lunch', 'dishes' => 'Cơm gà', 'status' => 'rejected', 'reject_reason' => 'Thiếu rau', 'first_submitted_at' => now()->subHour(), 'submitted_at' => now()->subHour()]);
        $this->actingAs(User::factory()->create(['role' => 'kitchen_staff']));

        $this->get(route('kitchen.screens.show', ['screen' => 'menu', 'edit_date' => '2026-12-21']))->assertOk()
            ->assertSee('Lý do từ chối của Admin')->assertSee('Thiếu rau')->assertSee('Lưu nháp')->assertSee('Gửi duyệt');
        $this->put(route('kitchen.menus.update', '2026-12-21'), ['dishes' => "Cơm gà\nRau luộc", 'intent' => 'submit'])
            ->assertRedirect(route('kitchen.screens.show', 'menu'))->assertSessionHas('menu_confirm_dates', ['2026-12-21']);
        $this->assertSame('draft', Menu::firstOrFail()->status);
    }
}
