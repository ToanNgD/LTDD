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

    public function test_creation_screen_filters_menus_by_date_and_status_and_sorts_by_cost(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        Menu::create(['serve_date' => '2026-12-21', 'shift' => 'lunch', 'dishes' => 'Cơm gà', 'status' => 'draft', 'estimated_cost' => 35000]);
        Menu::create(['serve_date' => '2026-12-22', 'shift' => 'lunch', 'dishes' => 'Cá kho', 'status' => 'draft', 'estimated_cost' => 25000]);
        Menu::create(['serve_date' => '2026-12-23', 'shift' => 'lunch', 'dishes' => 'Thịt kho', 'status' => 'approved']);
        Menu::create(['serve_date' => '2026-12-24', 'shift' => 'lunch', 'dishes' => 'Bún bò', 'status' => 'draft']);

        $response = $this->actingAs(User::factory()->create(['role' => 'kitchen_staff']))->get(route('kitchen.screens.show', [
            'screen' => 'menu', 'status' => 'draft', 'date_from' => '2026-12-21', 'date_to' => '2026-12-23', 'sort' => 'cost_asc',
        ]));

        $response->assertOk()->assertViewHas('menus', fn ($menus): bool => $menus->pluck('dishes')->all() === ['Cá kho', 'Cơm gà']);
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

        $this->actingAs($kitchen)->post(route('kitchen.menus.batch.store'), ['menus' => [
            ['menu_date' => '2026-12-21', 'dishes' => 'Cơm gà'],
            ['menu_date' => '2026-12-22', 'dishes' => 'Cá kho'],
        ], 'submit_now' => 1])->assertSessionHasNoErrors()->assertRedirect(route('kitchen.screens.show', 'recent-menus'));

        $this->assertDatabaseCount('menus', 2);
        $this->assertSame(2, Menu::where('status', 'pending')->count());
        $this->assertSame('2026-12-19 17:00:00', Menu::firstOrFail()->approval_deadline->format('Y-m-d H:i:s'));
    }

    public function test_duplicate_days_are_rejected_without_saving_any_rows(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        $this->actingAs(User::factory()->create(['role' => 'kitchen_staff']));

        $this->post(route('kitchen.menus.batch.store'), ['menus' => [
            ['menu_date' => '2026-12-21', 'dishes' => 'Cơm gà'],
            ['menu_date' => '2026-12-21', 'dishes' => 'Cá kho'],
        ]])->assertSessionHasErrors('menus.0.menu_date');

        $this->assertDatabaseCount('menus', 0);
    }

    public function test_closed_service_day_rolls_back_the_entire_batch(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        ServiceCalendar::create(['date' => '2026-12-22', 'is_open' => false]);

        $this->actingAs(User::factory()->create(['role' => 'kitchen_staff']))->post(route('kitchen.menus.batch.store'), ['menus' => [
            ['menu_date' => '2026-12-21', 'dishes' => 'Cơm gà'],
            ['menu_date' => '2026-12-22', 'dishes' => 'Cá kho'],
        ]])->assertSessionHasErrors('menus.1.menu_date');

        $this->assertDatabaseCount('menus', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_csv_is_previewed_before_persistence(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        $file = UploadedFile::fake()->createWithContent('menu.csv', "ngay,mon_an,ghi_chu,chi_phi\n2026-12-21,Cơm gà,Ít muối,30000\n2026-12-22,Cá kho,,35000\n");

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

        $this->post(route('kitchen.menus.submit', '2026-12-21'))->assertSessionHasErrors('dishes');

        $this->assertSame('draft', Menu::firstOrFail()->status);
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
}
