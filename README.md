# Hệ thống quản lý suất ăn nội bộ CPC1 Hà Nội

Ứng dụng web cho nhân viên đăng ký và nhượng suất ăn, bộ phận bếp lập thực đơn và xác nhận phát suất, quản trị viên duyệt thực đơn và theo dõi báo cáo. Dự án nhóm 5 thành viên, xây dựng bằng PHP, Laravel, MySQL/MariaDB, Blade, Bootstrap và JavaScript.

## Tính năng chính

| Vai trò | Chức năng |
| --- | --- |
| Nhân viên | Xem thực đơn theo ngày hoặc tuần, đăng ký và hủy suất, xem QR và lịch sử suất ăn, nhượng suất, đăng ký chờ, gửi phản hồi kèm ảnh. |
| Bếp | Lập thực đơn nhiều ngày, nhập CSV/XLSX và xem trước, gửi duyệt, xem số suất đã chốt, quét QR để xác nhận phát suất và xử lý phản hồi. |
| Quản trị viên | Quản lý tài khoản, phòng ban, quyền và lịch phục vụ, duyệt thực đơn, xem báo cáo theo thời gian, nhân viên hoặc phòng ban và xuất CSV. |

Hệ thống phục vụ một ca trưa. Với nhượng công khai, hệ thống ưu tiên ghép suất được nhượng sớm nhất với nhân viên đủ điều kiện đã chờ lâu nhất. Khi giao dịch hoàn tất, hệ thống liên kết suất gốc với suất của người nhận, vô hiệu hóa mã QR cũ và cấp mã mới. Khi quét mã, bếp có thể đối chiếu thông tin trước khi xác nhận phát suất.

### Đóng góp cá nhân

- Phân tích yêu cầu của nhân viên và bộ phận bếp. Mô hình hóa quy trình đăng ký hiện tại (As-Is) và quy trình nhượng suất đề xuất (To-Be) bằng BPMN.
- Xây dựng biểu đồ use case và viết đặc tả cho luồng nhượng đích danh, nhượng công khai, nhận suất và đăng ký chờ. Xác định quy tắc ghép theo FIFO.
- Thiết kế cơ sở dữ liệu MySQL, xác định khóa chính, khóa ngoại và quan hệ giữa các bảng để truy vết từ lượt đăng ký đến lúc nhận suất.
- Xây dựng giao diện web và truy vấn dữ liệu bằng Eloquent để hiển thị thông tin theo lựa chọn của người dùng.

## Yêu cầu

- **PHP 8.3 trở lên**, Composer 2 và Laravel 13 theo `composer.lock`.
- **MySQL hoặc MariaDB**. Có thể dùng dịch vụ cơ sở dữ liệu đi kèm XAMPP.
- **Node.js 20.19.x trở lên trong dòng 20, 22.12.x trở lên trong dòng 22, hoặc dòng 23 trở lên**, cùng npm để build bằng Vite 8.
- Các extension PHP cần có gồm `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `curl`, `dom`, `libxml`, `xml`, `xmlreader` và `zip`. Kiểm thử cần thêm `pdo_sqlite`.
- Để quét QR bằng camera, mở ứng dụng qua localhost hoặc HTTPS và cấp quyền camera cho trình duyệt.

## Cài đặt và chạy

### 1. Lấy mã nguồn và cài thư viện

```bash
git clone https://github.com/ToanNgD/LTDD.git
cd LTDD
composer install
npm ci
```

### 2. Cấu hình môi trường

Bật MySQL/MariaDB và tạo database trống `meal_db` với bộ ký tự `utf8mb4`. Sao chép `.env.example` thành `.env` bằng `cp .env.example .env` hoặc `Copy-Item .env.example .env` trên PowerShell, rồi sửa cấu hình kết nối theo máy của bạn.

```dotenv
APP_NAME="QLBA CPC1"
APP_ENV=local
APP_KEY=
APP_DEBUG=false
APP_URL=http://localhost:8000
APP_TIMEZONE=Asia/Ho_Chi_Minh

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=meal_db
DB_USERNAME=root
DB_PASSWORD=

MAIL_MAILER=log
```

### 3. Khởi tạo ứng dụng và chạy web

```bash
php artisan key:generate
php artisan config:clear
php artisan migrate
php artisan storage:link
npm run build
php artisan serve
```

Mở [http://localhost:8000](http://localhost:8000). Chỉ chạy `key:generate` khi cấu hình ứng dụng lần đầu. Liên kết `public/storage` phục vụ ảnh tải lên, còn bản build Vite chứa mã tạo và quét QR. Bootstrap và Bootstrap Icons được tải qua CDN.

### 4. Tạo tài khoản quản trị đầu tiên

Trên database vừa cài, chạy `php artisan tinker` và thay email, mã nhân viên, mật khẩu mẫu bằng thông tin bạn chọn trước khi thực thi:

```php
\App\Models\User::create([
    'employee_code' => 'ADMIN001',
    'full_name' => 'Quản trị hệ thống',
    'role' => 'admin',
    'status' => 'active',
    'email' => 'admin@example.com',
    'password' => \Illuminate\Support\Facades\Hash::make('ThayBangMatKhauRieng'),
]);
```

Thoát Tinker bằng `exit`, đăng nhập và dùng trang quản trị để tạo tài khoản Bếp và Nhân viên. Seeder mặc định chỉ tạo một nhân viên thử nghiệm. Hãy dùng các tài khoản do bạn tạo để trải nghiệm đủ ba vai trò.

## Hướng dẫn sử dụng

1. **Bếp** lập thực đơn nhiều ngày và gửi duyệt.
2. **Quản trị viên** duyệt thực đơn để nhân viên xem.
3. **Nhân viên** đăng ký suất. Trong khung giờ nhượng, thử gửi lời mời đích danh hoặc đăng ký chờ bằng một tài khoản thứ hai rồi nhượng công khai từ tài khoản có suất.
4. **Bếp** quét QR của người nhận trong giờ phát suất và xác nhận check-in.
5. **Quản trị viên** chọn ngày tương ứng trong báo cáo để đối chiếu số suất đã chốt, đã nhận, No-show và đã nhượng.

### Chạy và xử lý lỗi thường gặp

- Chạy `php artisan schedule:work` trong terminal riêng nếu muốn tác vụ đánh dấu No-show chạy định kỳ.
- Với `MAIL_MAILER=log`, mở `storage/logs/laravel.log` để xem email thử nghiệm. Cấu hình SMTP nếu muốn gửi email thật.
- Nếu thiếu Vite manifest hoặc QR không hiển thị, chạy lại `npm ci` và `npm run build`. Khi dùng máy chủ Vite để phát triển giao diện, chạy `npm run dev` ở terminal riêng.
- Xem thêm [hướng dẫn chi tiết](HUONG_DAN_CHI_TIET.md) và [ghi chú migration](MIGRATION.md) khi cài đặt hoặc cập nhật database có dữ liệu.

## Cấu trúc thư mục

- `app/Http/`: Controller, middleware và kiểm tra dữ liệu đầu vào.
- `app/Services/` và `app/Models/`: Nghiệp vụ và các model Eloquent.
- `database/`: Migration, seeder và factory.
- `resources/`: Giao diện Blade, CSS và JavaScript, gồm mã tạo và quét QR.
- `public/`: Tài nguyên tĩnh và thư mục gốc của web server.
- `routes/`: Route web và lịch tác vụ.
- `tests/`: Kiểm thử nghiệp vụ. Chạy bằng `php artisan test --compact` với SQLite trong bộ nhớ.

## Nhóm thực hiện

- Đặng Ngọc Toàn ([@ToanNgD](https://github.com/ToanNgD))
- [@pmhieu27](https://github.com/pmhieu27)
