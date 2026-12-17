<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\MenuChangeRequest;
use App\Models\User;
use App\Services\MenuService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Màn Duyệt thực đơn của Admin: một bảng chung, xem chi tiết, bộ lọc, xác nhận và từ chối (UC-3.5, UC-3.6, UC-3.8). */
class MenuApprovalScreenTest extends TestCase
{
    use RefreshDatabase;

    public function test_menu_submissions_and_change_requests_are_listed_in_one_table(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        $kitchen = User::factory()->create(['role' => 'kitchen_staff', 'full_name' => 'Bếp Hương']);
        $admin = User::factory()->create(['role' => 'admin']);
        $service = app(MenuService::class);
        $service->saveDraft($kitchen, ['menu_date' => '2026-12-21', 'dishes' => 'Cơm gà']);
        $service->submit('2026-12-21', $kitchen);
        $approved = Menu::create(['serve_date' => '2026-12-18', 'shift' => 'lunch', 'dishes' => 'Bún chả', 'status' => 'approved', 'submitted_at' => now()->subDay(), 'approved_at' => now()->subHours(20), 'approved_by' => $admin->id]);
        MenuChangeRequest::create(['menu_id' => $approved->id, 'requested_by' => $kitchen->id, 'original_dishes' => 'Bún chả', 'proposed_dishes' => 'Bún riêu', 'reason' => 'Hết thịt', 'status' => 'pending', 'expires_at' => now()->addHours(5)]);

        $this->actingAs($admin)->get(route('admin.menu-approvals'))->assertOk()
            ->assertSeeInOrder(['Thời điểm gửi', 'Loại yêu cầu', 'Ngày áp dụng'])
            ->assertSee('Gửi duyệt thực đơn')->assertSee('Đề xuất điều chỉnh')->assertSee('Cơm gà')->assertSee('Bún riêu')
            ->assertSee('Xem chi tiết')->assertSee('Lý do từ chối')->assertSee('Xác nhận từ chối')
            // Thực đơn đã duyệt không nằm trong danh sách chờ; "Bún chả" chỉ xuất hiện là Món hiện tại của đề xuất.
            ->assertDontSee('id="detail-menu-'.$approved->id.'"', false)
            ->assertSee('Món hiện tại');

        // Lọc trạng thái Đã duyệt: thấy thực đơn đã duyệt và thời gian phê duyệt thực tế trong chi tiết.
        $this->get(route('admin.menu-approvals', ['status' => 'approved', 'type' => 'menu']))->assertOk()
            ->assertSee('Bún chả')->assertDontSee('Cơm gà')->assertSee('Thời gian xử lý thực tế')->assertSee(now()->subHours(20)->format('H:i d/m/Y'));

        // Lọc hạn xử lý sắp hết (trong 24 giờ): chỉ đề xuất điều chỉnh.
        $this->get(route('admin.menu-approvals', ['deadline' => 'due_soon']))->assertOk()->assertSee('Bún riêu')->assertDontSee('Cơm gà');
        $this->get(route('admin.menu-approvals', ['from' => '2026-12-20', 'to' => '2026-12-19']))->assertSessionHasErrors('to');
    }

    public function test_empty_queue_shows_the_report_message(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('admin.menu-approvals'))
            ->assertOk()->assertSee('Không có thực đơn chờ phê duyệt.');
    }

    public function test_reject_requires_reason_and_stale_submission_is_not_processed(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        $kitchen = User::factory()->create(['role' => 'kitchen_staff']);
        $admin = User::factory()->create(['role' => 'admin']);
        $service = app(MenuService::class);
        $service->saveDraft($kitchen, ['menu_date' => '2026-12-21', 'dishes' => 'Cơm gà']);
        $menu = $service->submit('2026-12-21', $kitchen);
        $seen = $service->submissionVersion($menu);

        $this->actingAs($admin)->post(route('admin.menus.reject', '2026-12-21'), ['rejection_reason' => '   ', 'version' => $seen, '_form' => 'reject-menu-'.$menu->id])
            ->assertSessionHasErrors(['rejection_reason' => 'Vui lòng nhập lý do từ chối.']);

        // Bếp đã có lần gửi mới sau khi Admin mở xem: không ghi nhận quyết định cũ.
        $this->travelTo(Carbon::parse('2026-12-17 08:00:00'));
        $menu->update(['submitted_at' => now()]);
        $this->post(route('admin.menus.approve', '2026-12-21'), ['version' => $seen])
            ->assertSessionHasErrors(['status' => 'Thông tin thực đơn đã thay đổi. Vui lòng kiểm tra lại trước khi phê duyệt.']);
        $this->assertSame('pending', $menu->fresh()->status);

        $this->post(route('admin.menus.reject', '2026-12-21'), ['rejection_reason' => 'Thiếu rau', 'version' => $service->submissionVersion($menu->fresh())])
            ->assertSessionHas('success', 'Từ chối thực đơn thành công.');
        $this->assertSame('rejected', $menu->fresh()->status);
        $this->get(route('admin.menu-approvals', ['status' => 'rejected']))->assertOk()->assertSee('Admin từ chối')->assertSee('Thiếu rau');
    }

    public function test_batch_approval_reports_each_day(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00:00'));
        $kitchen = User::factory()->create(['role' => 'kitchen_staff']);
        $service = app(MenuService::class);
        foreach (['2026-12-21', '2026-12-22'] as $date) {
            $service->saveDraft($kitchen, ['menu_date' => $date, 'dishes' => 'Cơm '.$date]);
            $service->submit($date, $kitchen);
        }

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post(route('admin.menus.approve-batch'), ['dates' => ['2026-12-21', '2026-12-22']])
            ->assertSessionHas('success', fn (string $message) => str_contains($message, '21/12/2026: Đã duyệt') && str_contains($message, '22/12/2026: Đã duyệt'));
        $this->assertSame(2, Menu::where('status', 'approved')->count());
    }
}
