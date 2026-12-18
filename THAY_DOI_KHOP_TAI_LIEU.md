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
- Bảng `menus` bỏ cột `estimated_cost` (Chi phí dự kiến): sửa mục 2.3 (bảng menus), các đoạn hướng dẫn sử dụng "Tạo thực đơn" ở Chương 3 (nhập ngày, món, ghi chú, chi phí dự kiến) và mẫu tệp nhập (chỉ còn 3 cột ngay, mon_an, ghi_chu).
- Test case TD03 cũ ghi "một ngày lỗi thì không lưu cả lô": sửa kỳ vọng thành "lưu các ngày hợp lệ, ngày lỗi báo lý do" cho khớp Bảng 9 và UC-3.2.
- Tên trạng thái thực đơn trên giao diện nay đúng báo cáo: Nháp, Chờ duyệt, Đã duyệt, Không duyệt, Hết hạn duyệt (trước đây giao diện ghi "Bản nháp", "Cần chỉnh sửa"). Ảnh chụp màn hình cũ trong báo cáo cần chụp lại.

## 7. Sửa theo danh sách lỗi nhóm kiểm thử ([PHP] FIX LỖI, 18/12)

### 7.1. Tài khoản và biểu mẫu chung

| Lỗi nhóm ghi nhận | Đã sửa |
|---|---|
| Email doanh nghiệp và email cá nhân phải khác nhau | Email cá nhân không được dùng đuôi email doanh nghiệp (lấy từ tham số "Đuôi email doanh nghiệp"); kiểm ở giao diện và ở máy chủ khi tạo và khi cập nhật tài khoản (`app/Rules/PersonalEmail.php`). |
| Số điện thoại có bắt buộc không | Không bắt buộc khi tạo tài khoản; có thể bổ sung, sửa sau. Nếu nhập thì phải bắt đầu bằng 0 và có 10–11 chữ số. |
| Không có dấu sao ở trường bắt buộc | Mọi trường bắt buộc (có thuộc tính required) tự hiện dấu * đỏ cạnh nhãn, trên tất cả các màn (`public/js/forms.js`). Trường tùy chọn ghi "(không bắt buộc)". |
| Vị trí công việc: tự gõ hay chọn, dùng để làm gì | Giữ trường này theo UC-2.7 (Admin cập nhật vị trí công việc; bỏ trống khi cập nhật thì báo lỗi E2). Khi tạo tài khoản không bắt buộc; ô nhập vừa cho tự gõ vừa gợi ý danh sách các vị trí đã có. Vị trí hiển thị trong danh sách tài khoản. |
| Không báo lỗi đồng thời các trường trống/sai | Bấm lưu: hệ thống kiểm tra toàn bộ biểu mẫu và hiện tất cả lỗi cùng lúc bằng tiếng Việt dưới từng trường, thay cho bong bóng của trình duyệt chỉ báo một lỗi. Lỗi từ máy chủ cũng gắn đúng trường và đúng hộp thoại; sửa trường thì lỗi cũ (cả trong thông báo góc màn hình) tự mất. |
| Không có mắt nhìn mật khẩu | Mọi ô mật khẩu (đăng nhập, đổi mật khẩu, đặt lại mật khẩu) có nút con mắt để xem/ẩn. |
| "Xác nhận mật khẩu mới" khó hiểu | Đổi thành "Nhập lại mật khẩu mới"; nhập không khớp báo ngay "Mật khẩu nhập lại không khớp với mật khẩu mới." |
| Thông báo lỗi kiểu `validation.array` | Thêm bộ câu thông báo kiểm tra dữ liệu tiếng Việt `lang/vi/validation.php`; không còn hiện khóa kỹ thuật. |

### 7.2. Chuyển giao diện quản trị/bếp sang giao diện nhân viên

Đầu menu bên trái của Bếp và Admin có nút "Giao diện nhân viên". Bấm vào thì menu đổi sang giao diện nhân viên của chính tài khoản đó (Tổng quan cá nhân, Suất ăn của tôi, Thông báo bảng tin, Phản hồi của tôi, Tài khoản của tôi), đầu menu có nút "Về giao diện bếp" hoặc "Về giao diện quản trị" để quay lại. Hệ thống nhớ giao diện đang dùng cho các trang dùng chung (hồ sơ, thông báo).

### 7.3. Thực đơn của Bếp

| Mã | Đã sửa |
|---|---|
| Chi phí dự kiến | Bỏ hẳn: không còn ô nhập, cột danh sách, sắp xếp theo chi phí, cột trong tệp mẫu; cột `estimated_cost` bị xóa khỏi bảng `menus` (migration `2026_12_18_000001`). Tệp mẫu cũ có cột chi_phi vẫn nhập được, cột này bị bỏ qua. |
| S01 | Lập nhiều ngày: lưu từng ngày hợp lệ ở Nháp; ngày nghỉ, ngoài tuần được phép, quá hạn, đã có thực đơn, bị lặp hoặc chưa chọn ngày thì không lưu và báo lý do theo từng ngày. Nếu không còn ngày nào hợp lệ thì không lưu gì, giữ nguyên biểu mẫu và báo lỗi dưới từng ngày. Không ghi đè thực đơn đã có. |
| S02 | "Lưu và gửi duyệt" chỉ lưu Nháp rồi mở hộp thoại xác nhận (ngày, món của từng thực đơn, cảnh báo cam nếu gửi lần đầu sau 17:00 thứ Năm, Xác nhận, Hủy). Hủy giữ Nháp, không báo Admin. Danh sách có ô chọn để gửi duyệt một hoặc nhiều ngày cùng lúc, nút "Gửi duyệt" từng dòng cũng qua hộp thoại xác nhận. Kết quả báo theo từng ngày. |
| S03 | Bỏ quy tắc kiểm tra kiểu mảng gây lỗi `validation.array`; danh sách món được chuẩn hóa mỗi món một dòng (chấp nhận cả dấu chấm phẩy, bỏ dòng trống, khoảng trắng thừa). Nháp được để trống món; gửi duyệt mới bắt buộc có món ("Vui lòng bổ sung món ăn trước khi gửi duyệt."). |
| S04 | Chỉ lập cho tuần kế tiếp (thứ Hai đến Chủ nhật tuần sau); sau 17:00 thứ Bảy báo "Đã hết thời gian lập thực đơn cho tuần kế tiếp." và khóa nút Lập, Nhập từ tệp. Biểu mẫu hiện tình trạng 7 ngày (Còn trống, Không phục vụ, Đã có thực đơn); "Thêm ngày" thêm ngày còn trống kế tiếp (hết ngày thì báo), "Tạo cả tuần" tạo đúng các ngày phục vụ còn trống; ô ngày chỉ cho chọn trong tuần và báo lý do ngay dưới ngày không hợp lệ. |
| S05 | Mở đường dẫn sửa của thực đơn Chờ duyệt, Đã duyệt, Hết hạn duyệt hoặc đã quá hạn thì không mở biểu mẫu, quay về danh sách với thông báo đúng UC-3.3 Luồng con 1. Máy chủ vẫn chặn khi lưu. |
| S08 | Biểu mẫu sửa hiện khung chỉ đọc "Lý do từ chối của Admin"; có Lưu nháp, Gửi duyệt (lưu rồi mở hộp thoại xác nhận) và Hủy; ngày áp dụng khóa (chỉ đọc) nếu từng gửi duyệt. Nháp chưa từng gửi mà ngày đã chốt: ô ngày đỏ, báo "Ngày này đã chốt. Vui lòng chọn ngày khác để gửi duyệt.", nút Gửi duyệt khóa cho đến khi chọn ngày khác. Nút Sửa không còn thay mất nút Lập thực đơn, Nhập từ tệp. |
| S09 | Thống nhất tên trạng thái Nháp, Chờ duyệt, Đã duyệt, Không duyệt, Hết hạn duyệt; "Gửi trễ hạn" là nhãn phụ. Cảnh báo cam khi quá hạn mềm, đỏ khi quá hạn chốt. Câu thông báo dùng đúng bảng ở mục 4 của tài liệu lỗi. |
| V01 | Đã kiểm và áp dụng: chỉ tuần kế tiếp được lập và gửi duyệt. |

### 7.4. Duyệt thực đơn của Admin

- Gộp bảng thực đơn chờ duyệt và bảng đề xuất điều chỉnh thành một bảng; cột đầu là thời điểm gửi yêu cầu, sau đó Loại yêu cầu, Ngày áp dụng, Nội dung, Người gửi, Hạn xử lý, Trạng thái, Thao tác.
- Nút "Xem chi tiết" mở đầy đủ nội dung, ghi chú, người lập, thời điểm gửi lần đầu và gần nhất, hạn, thời gian xử lý thực tế, người xử lý, lý do từ chối và lịch sử xử lý.
- Bộ lọc trên một hàng: tìm kiếm, trạng thái (mặc định Chờ duyệt), loại yêu cầu, hạn xử lý (còn hạn, sắp hết hạn trong 24 giờ, đã quá hạn), khoảng ngày gửi.
- Duyệt nhiều ngày có hộp thoại xác nhận liệt kê các ngày đã chọn. Hộp thoại từ chối (cả thực đơn và đề xuất) có ngày, món, "Lý do từ chối *", "Xác nhận từ chối", "Hủy"; bỏ trống báo "Vui lòng nhập lý do từ chối." dưới ô (S06, S07).
- Nếu Bếp đã gửi lại sau khi Admin mở xem, quyết định cũ không được ghi nhận: "Thông tin thực đơn đã thay đổi. Vui lòng kiểm tra lại trước khi phê duyệt/từ chối."

### 7.5. Bộ lọc danh sách

Bộ lọc ở Hộp thông báo, Nhật ký, Phản hồi, Bảng tin, Lịch sử suất ăn, Thực đơn, Duyệt thực đơn nằm trên một hàng (chỉ xuống hàng khi màn hình hẹp).


## 8. Sửa theo danh sách lỗi lần 2 ([PHP] FIX LỖI, cả hai tab)

### 8.1. Lỗi nghiệp vụ

| Mục | Nguyên nhân | Cách sửa |
| --- | --- | --- |
| Nhượng suất báo 403 | Kiểm tra quyền của form nhượng suất và vào danh sách chờ chỉ cho vai trò Nhân viên. | Bếp và Admin cũng có quyền nghiệp vụ Nhân viên nên được nhượng suất công khai, nhượng đích danh và vào danh sách chờ. |
| Lỗi 01 | Ô ngày trong form sửa bị giới hạn min/max của trình duyệt theo tuần được phép lập, nên Nháp ngày cũ không lưu được dù giữ nguyên ngày. | Giữ nguyên ngày thì luôn lưu Nháp được (sửa món, ghi chú, kể cả chưa có món). Chỉ khi đổi ngày mới kiểm tra ngày đích thuộc tuần được phép lập, có phục vụ và chưa có thực đơn. Vẫn chặn gửi duyệt ngày đã chốt. |
| Lỗi 02 | Trình duyệt gửi danh sách món gốc với xuống dòng CRLF, còn cơ sở dữ liệu lưu LF, nên hệ thống tưởng thực đơn đã bị cập nhật. | So sánh danh sách món sau khi chuẩn hóa (bỏ dòng trống, khoảng trắng, không phân biệt hoa thường). Giữ nguyên món báo "Danh sách món ăn đề xuất chưa có thay đổi."; bản gốc đổi thật vẫn bị chặn. |
| Lỗi 03 | Hạn gửi/hạn xét đề xuất chỉ bỏ Chủ nhật, không bỏ ngày nghỉ cấu hình. | Đếm ngày làm việc theo Lịch phục vụ (bỏ Chủ nhật và ngày nghỉ cấu hình), không tính ngày D. Đúng cả 4 trường hợp trong bảng của tài liệu lỗi. |
| 6.1 | Số chốt cộng cả suất của ngày chưa chốt. | Số chốt chỉ tính các ngày đã qua giờ chốt; suất của ngày chưa chốt hiển thị riêng ở "Tạm tính (ngày chưa chốt)". Bảng theo nhân viên và tệp CSV có thêm cột Tạm tính. |
| V02 | Thông báo duyệt thay món chỉ có câu tóm tắt. | Thông báo cho Bếp và nhân viên đã đăng ký có Ngày áp dụng, Món cũ, Món mới. Đề xuất quá hạn xét chuyển Hết hạn duyệt, giữ món chính thức, báo Bếp một lần dù đồng bộ chạy nhiều lần. |
| S07 | Hộp thoại từ chối đề xuất chỉ có món đề xuất. | Thêm Món hiện tại và Lý do của Bếp vào hộp thoại duyệt/từ chối. Lý do từ chối bắt buộc, không nhận toàn khoảng trắng. |
| S09 | Toast lỗi cũ còn hiện khi sang thao tác khác; câu "Bạn vẫn đăng ký suất bình thường" hiện cả khi đã hết hạn. | Đóng/mở hộp thoại hoặc gửi biểu mẫu khác thì xóa lỗi cũ. Câu hướng dẫn theo trạng thái: còn hạn, chưa mở, đã hết hạn hoặc đã đăng ký. |
| S10 | Mở tệp mẫu bằng Excel tiếng Việt rồi lưu lại, ngày thành dd/mm/yyyy và không đọc được. | Nhập tệp đọc được cả yyyy-mm-dd và dd/mm/yyyy. Không đưa lại Chi phí dự kiến. |

Ngày 28/12 tự chuyển No-show: nhật ký ghi "xử lý lúc 28/12/2026 16:19", tức là đồng hồ máy đã được chỉnh tới sau giờ phát suất rồi chỉnh lại. Đây là kết quả đúng của việc chỉnh giờ khi kiểm thử, không phải lỗi mã.

### 8.2. Tài khoản và phân quyền

- Vị trí công việc bắt buộc, chọn từ danh sách: Giám đốc, Phó giám đốc, Hành chính - Kế toán, Nhân sự, Kinh doanh, Kiểm nghiệm - Chất lượng, Nhân viên xưởng - kho, Nhân viên bếp, Bảo vệ, IT, Khác. Tài khoản cũ có vị trí ngoài danh sách vẫn giữ được giá trị cũ khi sửa.
- Vai trò Admin + Nhân viên luôn toàn quyền. Màn Phân quyền hiển thị khối "Quản trị viên (Admin + Nhân viên)" đã tick sẵn tất cả và không chỉnh được; migration 2026_12_18_000002 đặt lại quyền của vai trò này thành đầy đủ. Khối admin phụ đổi tên thành "Admin giới hạn (admin phụ)".

### 8.3. Giao diện

- Nhân viên – Thực đơn & đăng ký: thanh chọn ngày dài hết màn hình, mặc định chọn hôm nay, ngày đã đăng ký làm mờ nhưng vẫn bấm xem được. Danh sách "Suất ăn sắp tới của bạn" có tiêu đề rõ ràng; bấm dòng để xem Chi tiết suất ăn (thực đơn ngày đó và diễn biến của suất); "Xem QR nhận suất" mở hộp thoại QR.
- Nhân viên – Tổng quan: lịch suất ăn chuyển được tuần trước/tuần sau; bấm ngày đã có suất mở chi tiết suất, ngày chưa có suất mở thực đơn ngày đó.
- Nhân viên – Lịch sử suất ăn: bộ lọc (Tháng, Trạng thái, Từ ngày ăn, Đến ngày ăn) nằm ngay dưới tiêu đề; bỏ bảng nhật ký thao tác, chỉ còn danh sách suất ăn; bấm dòng để xem chi tiết (diễn biến lấy từ nhật ký nằm trong chi tiết).
- Admin – Tổng quan: các thẻ số liệu trên một dòng; số liệu suất ăn hôm nay trên một dòng; khối "Việc cần xử lý" chỉ hiện thực đơn và đề xuất đang chờ duyệt (sắp xếp theo hạn), ẩn bản đã duyệt.
- Bếp – Tổng quan: khối Suất ăn hôm nay và Ngày mai thu gọn/mở rộng được (Ngày mai mặc định thu gọn); số liệu trên một dòng.
- Bếp – Danh sách suất ăn (6.2): có ngày, ca và giờ phát suất, thời điểm cập nhật gần nhất, nút "Tải lại dữ liệu"; danh sách trống theo bộ lọc báo rõ, ví dụ "Không có suất No-show trong ngày.".
- Mọi bảng danh sách tối đa 20 dòng mỗi trang, phân trang ở góc phải dưới bảng (chữ tiếng Việt). Báo cáo: bảng theo mốc thời gian 15 dòng mỗi trang, đổi theo bộ lọc.

### 8.4. Kiểm thử

Thêm tests/Feature/FixListRoundTwoTest.php (12 ca) cho các mục trên. Toàn bộ 111 ca kiểm thử chạy đạt.

## 9. Gộp nhánh codex/meal-transfer của Hiếu vào main (18/12)

- Gộp nguyên nhánh (nhượng suất có bước xác nhận người nhận, vị trí trong hàng nhượng công khai, lịch sử nhượng và nhận; xem chi tiết thông báo; hộp xác nhận thao tác; nút Phản hồi chọn sẵn suất).
- Khôi phục `.env.example` bị xóa nhầm trong commit "xóa chi phí dự kiến" (cần cho bước `cp .env.example .env`).
- Trang Lịch sử suất ăn: nút Phản hồi trong Chi tiết suất ăn bấm được với suất còn hạn và mở form gửi phản hồi ngay trên trang. Danh sách suất đủ điều kiện dùng chung `FeedbackService::eligibleMeals()`; phần xem trước/xóa ảnh của form chuyển vào `public/js/app.js` để trang nào có form cũng dùng được.
