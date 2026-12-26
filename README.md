# Hệ thống quản lý suất ăn nội bộ CPC1 Hà Nội

Ứng dụng web giúp nhân viên đăng ký và nhượng suất ăn, bộ phận bếp lập thực đơn và phát suất, quản trị viên duyệt thực đơn và theo dõi báo cáo. Hệ thống phục vụ một ca trưa và được phát triển bởi nhóm 5 thành viên.

## Tính năng chính

| Vai trò | Chức năng |
| --- | --- |
| **Nhân viên** | Xem thực đơn, đăng ký hoặc hủy suất, nhượng đích danh hoặc công khai, đăng ký chờ, xem mã QR và gửi phản hồi. |
| **Bếp** | Lập thực đơn theo ngày, nhập CSV/XLSX, gửi duyệt, theo dõi số suất đã chốt và xác nhận phát suất bằng QR hoặc check-in thủ công. |
| **Quản trị viên** | Quản lý tài khoản, phòng ban và quyền, duyệt thực đơn, thiết lập lịch phục vụ, xem và xuất báo cáo CSV. |

Suất nhượng công khai được ghép theo thứ tự chờ FIFO. Khi nhượng thành công, hệ thống vô hiệu hóa QR cũ và cấp mã mới cho người nhận.

## Yêu cầu

- **PHP 8.3 trở lên** và Composer 2. Dự án dùng **Laravel 13**.
- **MySQL hoặc MariaDB** và trình khách `mysql` có trong PATH.
- **Node.js 22.12 trở lên trong dòng 22 LTS** và npm để build tài nguyên giao diện bằng Vite.
- Để quét QR bằng camera, truy cập qua `localhost` hoặc HTTPS và cấp quyền camera cho trình duyệt.

## Cài đặt và chạy

1. Clone repo, cài thư viện và tạo file cấu hình.

   ```bash
   git clone https://github.com/ToanNgD/LTDD.git
   cd LTDD
   composer install
   npm ci
   cp .env.example .env
   ```

   Trên PowerShell, có thể dùng `Copy-Item .env.example .env`.

2. Tạo một database MySQL/MariaDB trống, ví dụ `meal_cpc1`. Sửa các biến `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` và `DB_PASSWORD` trong `.env` theo máy của bạn.

3. Khởi tạo ứng dụng và chạy web.

   ```bash
   php artisan key:generate
   php artisan migrate
   php artisan storage:link
   npm run build
   php artisan serve
   ```

   Laravel nạp [schema MySQL](database/schema/mysql-schema.sql) và quyền mặc định khi cài trên database trống. Mở [http://127.0.0.1:8000](http://127.0.0.1:8000) và làm theo [hướng dẫn tạo tài khoản quản trị đầu tiên](HUONG_DAN_CHI_TIET.md#bước-4--tạo-tài-khoản-quản-trị-đầu-tiên).

## Hướng dẫn sử dụng

1. Đăng nhập bằng tài khoản **Bếp** để lập thực đơn và gửi duyệt.
2. Dùng tài khoản **Quản trị viên** để duyệt thực đơn và tạo tài khoản theo vai trò cần thử.
3. Dùng tài khoản **Nhân viên** để đăng ký suất. Khi đến khung giờ cho phép, thử nhượng suất hoặc đăng ký chờ.
4. Khi đến giờ phát suất, Nhân viên mở mã QR. Bếp quét, đối chiếu thông tin và xác nhận phát suất.
5. Mở **Báo cáo** để xem số suất đã chốt, đã nhận và vắng mặt theo thời gian, phòng ban hoặc nhân viên.

## Cấu trúc thư mục

- `app/` chứa controller, model Eloquent và các service nghiệp vụ.
- `database/schema/` chứa file SQL cài đặt MySQL/MariaDB và schema SQLite dành cho kiểm thử.
- `resources/` chứa giao diện Blade, CSS và JavaScript.
- `routes/` chứa route web và lịch tác vụ.
- `tests/` chứa các kiểm thử nghiệp vụ.

Tài liệu đi kèm gồm [ERD của 19 bảng nghiệp vụ](ERD.md), [hướng dẫn chi tiết](HUONG_DAN_CHI_TIET.md) và [ghi chú về schema](MIGRATION.md).

## Thành viên

Dự án nhóm 5 thành viên. Hai tài khoản GitHub được ghi nhận trong repo là [Đặng Ngọc Toàn](https://github.com/ToanNgD) và [@pmhieu27](https://github.com/pmhieu27).

## Giấy phép

`composer.json` khai báo MIT. Repo hiện chưa có tệp `LICENSE` riêng.
