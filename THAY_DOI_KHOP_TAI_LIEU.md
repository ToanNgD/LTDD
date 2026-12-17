# Thay đổi mã nguồn để khớp tài liệu báo cáo (Nhóm 13)

Bản sửa này áp dụng trên commit `3a5a322` ("up up") của `pmhieu27/BTL_PHP_CPC1`. Mục tiêu: sửa các điểm lệch lớn giữa mã nguồn và tài liệu (nhóm A) và bổ sung các chức năng tài liệu có mà mã nguồn chưa có (nhóm B).

## 1. Cách cập nhật

```powershell
composer install
php artisan migrate          # chạy migration mới 2026_12_17_100000_align_code_with_report_requirements
npm install
npm run build                # bắt buộc build lại vì resources/js/qr.js đã đổi (check-in 2 bước)
php vendor/bin/phpunit       # 88 test, tất cả đạt
```

Migration mới chỉ **thêm** bảng/cột, không xóa dữ liệu nghiệp vụ. Riêng bảng `password_reset_codes` (mã OTP cũ, dữ liệu tạm) được thay bằng `otp_challenges` đúng như Bảng 101 của tài liệu.

Tài khoản cũ đăng nhập bằng **email doanh nghiệp** (cột `users.email`). Đăng nhập bằng mã nhân viên không còn được hỗ trợ (TKH01). Muốn dùng Quên mật khẩu, tài khoản phải có **email cá nhân** (`users.personal_email`): Admin cập nhật trong màn hình Quản lý tài khoản → Chi tiết / cập nhật.

## 2. Nhóm A – các điểm lệch lớn đã sửa

| # | Nội dung tài liệu | Đã sửa trong mã |
|---|---|---|
| A1 | TKH03: Bếp và Admin có thêm quyền nghiệp vụ Nhân viên | Nhóm route `employee.*` mở cho `employee, kitchen_staff, admin, admin_limited`; `EnsurePermission` nhận tham số thứ 3 `employee` để kiểm tra theo ma trận quyền của vai trò Nhân viên; menu bên trái của Bếp/Admin có nhóm "Nghiệp vụ nhân viên". |
| A2 | DK07, TKH16: ngày không phục vụ không cho đăng ký; mặc định nghỉ Chủ nhật | `ServiceCalendarService`: ngày chưa cấu hình dùng mặc định (tham số `closed_weekdays`, mặc định 7 = Chủ nhật). Đăng ký, lập thực đơn, danh sách chờ đều kiểm tra lịch. Có màn hình cấu hình lịch (B1). |
| A3 | PH01–PH05 | Hạn gửi 48 giờ từ lúc check-in (kể cả ghi đè); tự chuyển Admin khi đủ 2 ngày làm việc; cờ quá hạn khi quá 3 ngày làm việc (Thứ Hai – Thứ Bảy, nghỉ Chủ nhật; ví dụ gửi 13:00 thứ Sáu → chuyển Admin 13:00 thứ Hai, quá hạn sau 13:00 thứ Ba); `reply()` đồng bộ thời gian trước khi kiểm tra; Bếp xem được phản hồi Chờ Admin ở chế độ chỉ xem; phân loại không bắt buộc; đổi "khiếu nại" thành "phản hồi"; "Phản hồi của tôi" hiển thị toàn bộ (phân trang). |
| A4 | Tài liệu không có hoàn tác check-in | Xóa route, controller và service `undo`, xóa nút trên giao diện. |
| A5 | NS03–NS05 | Chỉ Bếp được ghi đè (Admin bị từ chối); bắt buộc chọn loại ghi đè (`delivered_unrecorded` = đã giao khay nhưng thiếu ghi nhận, `late_arrival` = còn khay, giao ngay cho người đến muộn); lưu `meal_checkins.override_type`; gửi thông báo cho nhân viên. |
| A6 | CI02–CI04 | Chỉ Bếp được check-in; quy trình 2 bước: tra cứu → đối chiếu họ tên, mã NV, phòng ban, ảnh → "Xác nhận phát suất" (trường `confirmed` bắt buộc); check-in thủ công tìm theo mã hoặc họ tên; mã cũ báo đúng lý do (đã dùng lúc…, bị thay thế, đã nhượng, đã hủy, No-show, quá hạn, chưa đến ngày) nhờ bảng `meal_qr_tokens`. |
| A7 | NH01: suất nhận từ nhượng không được nhượng lại | Chặn trong `MealTransferService` và ẩn khỏi danh sách nhượng. |
| A8 | NH04: rút khỏi danh sách chờ rồi được tham gia lại | Chỉ chặn khi còn mục chờ **đang mở**. |
| A9 | TD02–TD05, TD09 | Hạn mềm 17:00 thứ Năm (gắn cờ trễ), hạn chốt cứng 17:00 thứ Bảy: khóa lập mới, gửi và duyệt lần đầu; bản Chờ duyệt chuyển Hết hạn duyệt (không khôi phục lại); tự áp dụng thực đơn dự phòng cùng thứ của tuần trước (tìm lùi tối đa 8 tuần), lưu nguồn, báo một lần; không có nguồn thì hiển thị "Chưa có thực đơn"; bản bị từ chối chỉ sửa nội dung trước hạn chốt, giữ ngày; bản nháp chưa từng gửi được đổi ngày áp dụng. |
| A10 | TKE01–TKE07 | Tạm tính trước 08:00 / Số chốt sau 08:00 = đang chờ + đã nhận + No-show + hủy sau chốt (tính theo `cancelled_at`); thống kê riêng nhượng suất và lượt ghi đè; hiển thị thời điểm cập nhật; Bếp xem báo cáo (`kitchen.reports.index`); thêm thống kê phản hồi (TKE03) và báo cáo thực đơn (TKE04, chỉ Admin). |
| A11 | TKH04, UC-2.5 | Tạo tài khoản 2 bước: nhập họ tên, phòng ban, email cá nhân, số điện thoại → lưu **Chờ phân quyền**, sinh mã NV và email doanh nghiệp `mã NV@đuôi email` → chọn vai trò (Nhân viên / Bếp + Nhân viên / Admin + Nhân viên) → kích hoạt, mật khẩu ban đầu 6 ký tự hiệu lực 24 giờ, gửi email tới email cá nhân; gửi email lỗi thì tài khoản vẫn Hoạt động và ghi nhật ký; ghi nhật ký tạo/kích hoạt. |
| A12 | TKH10–TKH14, UC-1.3–UC-1.5 | OTP 6 số, hiệu lực 2 phút, dùng 1 lần; tối đa 5 lần gửi/15 phút, cách nhau ≥ 60 giây; sai 3 lần liên tiếp → vô hiệu mã, khóa xác minh 15 phút; gửi lại không xóa số lần sai; mã hết hạn/bị thay thế không tính là sai. Quên mật khẩu cần email doanh nghiệp + email cá nhân, phản hồi chung; xác minh xong có quyền đặt lại 1 lần trong 3 phút. Quy tắc mật khẩu ≥ 8 ký tự gồm hoa, thường, số, ký tự đặc biệt. Đổi mật khẩu: sai mật khẩu hiện tại 3 lần → khóa 15 phút và đăng xuất; OTP gửi email cá nhân; thu hồi các phiên khác; email cảnh báo; nhật ký. Mật khẩu ban đầu: trong 24 giờ chỉ được đổi mật khẩu hoặc đăng xuất (`EnsurePasswordChanged`), quá hạn phải dùng Quên mật khẩu. |

## 3. Nhóm B – chức năng bổ sung

| # | Chức năng | Màn hình / route |
|---|---|---|
| B1 | UC-2.3 Cấu hình lịch phục vụ (ngày, khoảng ngày, theo thứ; đóng ngày đã có suất bắt buộc lý do, hủy suất không phạt, đóng nhượng/chờ, thông báo) | Admin → Lịch phục vụ (`admin.service-calendar.*`) |
| B2 | UC-2.4 Cài đặt tham số (theo nhóm, kiểm tra ràng buộc giữa các mốc, xác nhận cũ → mới, khôi phục mặc định, ngày hiệu lực, lịch sử) | Admin → Tham số hệ thống (`admin.settings.*`), bảng `system_setting_changes` |
| B3 | UC-2.6 / TKH18 nhật ký hoạt động cá nhân; HT05 nhật ký hệ thống cho Admin (lọc thời gian, loại hoạt động, kết quả; xem chi tiết trước/sau, thiết bị, IP) | `account.activity`, `admin.audit-logs.index` |
| B4 | UC-2.7 cập nhật thông tin nhân sự và phân quyền; luôn còn ít nhất 1 Admin hoạt động; không khóa Admin cuối cùng | Quản lý tài khoản → Chi tiết / cập nhật |
| B5 | TKH09 cập nhật, tra cứu phòng ban; lọc danh sách tài khoản theo phòng ban | Admin → Phòng ban (`admin.departments.*`) |
| B6 | UC-2.8 người dùng sửa họ tên, số điện thoại, ảnh; các trường do Admin quản lý chỉ đọc; ghi nhật ký | Hồ sơ |
| B7 | UC-3.7 / UC-3.8 đề xuất điều chỉnh thực đơn đã duyệt (hạn gửi 17:00 ngày làm việc thứ hai trước ngày áp dụng, hạn xử lý 17:00 ngày làm việc liền trước; một đề xuất chờ/thực đơn; duyệt thì thay món, báo Bếp và nhân viên đã đăng ký món cũ/mới) | Bếp: nút "Đề xuất điều chỉnh"; Admin: mục Đề xuất điều chỉnh trong Duyệt thực đơn |
| B8 | TD05 nhắc hạn trước 24 giờ, cảnh báo trễ sau 17:00 thứ Năm, báo ngày còn thiếu | Thông báo chuông |
| B9 | TD03 duyệt nhiều ngày một lần, báo kết quả từng ngày | Duyệt thực đơn → "Duyệt các ngày đã chọn" |
| B10 | TD08 nhãn Đã duyệt / Dự phòng / Không phục vụ / Chưa có thực đơn; không hiển thị bản nháp | Thực đơn & đăng ký (đọc từ `menu_publications`) |
| B11 | CI01 / UC-4.3 A2 cấp lại mã QR khi mất/lộ mã; lịch suất ăn theo tháng | Suất ăn sắp tới, Lịch sử suất ăn |
| B12 | UC-5.6 xem tình trạng nhượng công khai (số suất chờ nhượng, số người chờ, thời hạn, trạng thái và vị trí chờ của mình) | Nhượng suất & chờ |
| B13 | DK05 đổi ngày = hủy suất cũ rồi đăng ký ngày mới, báo kết quả từng thao tác, không tự khôi phục | Nút "Đổi ngày" |

## 4. Giao diện menu bên trái

Các trang cùng một đối tượng nghiệp vụ được gộp thành một mục ở menu bên trái; trong trang có thanh tab ở đầu để chuyển qua lại. Đường dẫn, quyền truy cập và xử lý của từng trang giữ nguyên; tab chỉ hiện với người được phép mở trang đó (ví dụ Admin giới hạn không thấy tab Phòng ban, Phân quyền), và phiên đang dùng mật khẩu ban đầu không có tab nào.

| Mục mới trên menu | Gộp từ các mục cũ | Cách gộp |
|---|---|---|
| Thực đơn (Bếp) | Tạo thực đơn, Thực đơn gần đây | Một trang: nút Lập thực đơn, Nhập từ tệp ở trên, danh sách thực đơn ở dưới. Đường dẫn cũ `/kitchen/screens/recent-menus` tự chuyển về trang này, giữ nguyên bộ lọc. |
| Check-in & danh sách (Bếp) | Check-in suất ăn, Danh sách suất ăn | Hai tab: Check-in suất ăn, Danh sách suất ăn |
| Suất ăn của tôi (mọi vai trò) | Thực đơn & đăng ký, Nhượng suất & chờ, Lịch sử suất ăn | Ba tab |
| Tài khoản của tôi (mọi vai trò) | Hồ sơ cá nhân, Đổi mật khẩu, Nhật ký hoạt động, Hộp thông báo | Bốn tab |
| Tài khoản & quyền (Admin) | Quản lý tài khoản, Phòng ban, Phân quyền | Ba tab (Admin giới hạn chỉ thấy mục Quản lý tài khoản) |
| Lịch & tham số phục vụ (Admin) | Lịch phục vụ, Tham số hệ thống | Hai tab |

Menu sau khi gộp:

- Nhân viên: Tổng quan, Suất ăn của tôi, Thông báo bảng tin, Phản hồi của tôi, Tài khoản của tôi.
- Bếp: Tổng quan, Check-in & danh sách, Thực đơn, Phản hồi nhân viên, Báo cáo & thống kê; nhóm Nghiệp vụ nhân viên (Tổng quan cá nhân, Suất ăn của tôi, Thông báo bảng tin, Phản hồi của tôi); Tài khoản của tôi.
- Admin: Tổng quan; nhóm Vận hành (Tài khoản & quyền, Duyệt thực đơn, Báo cáo suất ăn, Phản hồi); nhóm Thiết lập hệ thống (Lịch & tham số phục vụ, Quản lý bảng tin, Nhật ký hệ thống); nhóm Nghiệp vụ nhân viên (Tổng quan cá nhân, Suất ăn của tôi, Thông báo bảng tin, Phản hồi của tôi); Tài khoản của tôi.

Tổng quan của Bếp và Admin chỉ chứa phần quản lý của vai trò đó. Phần nhân viên của chính họ (thống kê suất ăn tháng, lịch suất ăn tuần này, bảng tin phía nhân viên) nằm ở nhóm Nghiệp vụ nhân viên: mục Tổng quan cá nhân mở trang tổng quan nhân viên (tiêu đề "Tổng quan cá nhân"), mục Thông báo bảng tin mở bảng tin như nhân viên đọc. Mục quản lý bảng tin của Admin đổi tên thành "Quản lý bảng tin" để không trùng tên.

Các mục giữ riêng vì là đối tượng khác nhau: Duyệt thực đơn, Báo cáo, Phản hồi (xử lý phản hồi khác thống kê), Thông báo bảng tin (khác hộp thông báo cá nhân), Nhật ký hệ thống (toàn hệ thống, khác nhật ký cá nhân).

Nhóm có tiêu đề bấm để thu gọn/mở rộng, trình duyệt nhớ lựa chọn; nhóm chứa trang đang mở luôn mở. Menu cuộn dọc khi dài. Khi thu gọn menu chỉ còn biểu tượng. Trên điện thoại thanh tab xếp thành hai cột. Mã nằm ở `resources/views/layouts/partials/sidebar-nav.blade.php`, `resources/views/layouts/partials/page-tabs.blade.php`, `app/Support/PageTabs.php`, `public/css/responsive.css`, `public/js/app.js`.

## 5. Quyết định và giá trị mặc định đã chọn

- Đuôi email doanh nghiệp mặc định `cpc1hn.com.vn` (đổi được trong Tham số hệ thống).
- Mã nhân viên giữ cách sinh cũ: chữ cái đầu tên phòng ban + 6 chữ số (ví dụ `HC000001`).
- Vai trò `admin_limited` cũ vẫn được giữ cho dữ liệu đang có, nhưng khi tạo tài khoản chỉ chọn 3 vai trò của tài liệu.
- Tham số gắn với ngày ăn (hạn chốt, giờ ca T, thời gian phát, hạn nhượng) chỉ có hiệu lực từ ngày mai trở đi; tham số khác có hiệu lực ngay.
- Thông tin thiết bị/IP của nhật ký được lưu trong `audit_logs.after_data._client` (không thêm cột).
- Ngày làm việc tính Thứ Hai – Thứ Bảy, nghỉ Chủ nhật; chưa trừ ngày lễ.

## 6. Phần tài liệu cần cập nhật theo mã mới

- Mục 2.3 (cơ sở dữ liệu): thêm bảng `meal_qr_tokens`, `system_setting_changes`; bảng `otp_challenges` thêm cột `sent_at`, `grant_expires_at`, `invalidation_reason`, `locked_until`; `users` thêm `personal_email`, `job_title`, `must_change_password`, `initial_password_expires_at`, `password_change_failed_attempts`, `password_change_locked_until`; `feedbacks` thêm `escalate_due_at`, `overdue_at`; `meal_checkins` thêm `override_type`; `menu_change_requests` thêm `original_dishes`, `submit_deadline_at`. Câu "chưa có giao diện Admin chuyên biệt" ở Bảng 112 (service_calendar) không còn đúng.
- Chương 3: các đoạn mã trích dẫn (AuthenticationService, MenuService, CheckinService, TimeSyncService, FeedbackService) đã thay đổi nội dung và số dòng; cần trích lại.
