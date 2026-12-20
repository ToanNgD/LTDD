# QLBA CPC1 — Hệ thống quản lý bếp ăn

Ứng dụng quản lý suất ăn nội bộ, xây dựng bằng Laravel, PHP, Blade và MySQL/MariaDB. Hệ thống có ba giao diện chính: **Nhân viên**, **Bếp** và **Quản trị viên**; hỗ trợ thêm vai trò quản trị có giới hạn quyền (`admin_limited`).

## 1. Chức năng chính

| Vai trò | Chức năng |
| --- | --- |
| Nhân viên | Xem thực đơn và đăng ký suất ăn trên cùng một trang; xem QR, hủy suất, xem nhật ký; nhượng đích danh/công khai, đăng ký danh sách chờ; gửi góp ý/khiếu nại; xem thông báo và quản lý hồ sơ. |
| Bếp | Lập thực đơn nhiều ngày theo bảng; nhập CSV/XLSX và xem trước; lưu nháp, gửi duyệt, sửa thực đơn bị từ chối; xem danh sách suất ăn; quét QR/check-in; xử lý phản hồi. |
| Quản trị viên | Quản lý tài khoản và phân quyền; duyệt/từ chối thực đơn; quản lý thông báo, xử lý khiếu nại; xem và xuất báo cáo suất ăn. |

Hệ thống hiện phục vụ **một ca trưa**. Các thao tác vẫn được kiểm tra quyền, thời hạn và trạng thái ở phía máy chủ.

## 2. Yêu cầu môi trường

- **PHP 8.3 trở lên**, tương thích với các gói trong `composer.lock`; **Composer 2**.
- **MySQL hoặc MariaDB**; có thể dùng MySQL của XAMPP.
- **Node.js 20.19+ hoặc 22.12+** và npm để chạy Vite 8.
- Các extension PHP: `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `curl`, `dom`, `libxml`, `xml`, `xmlreader`, `zip`. Kiểm thử cần thêm `pdo_sqlite`.
- Trình duyệt hỗ trợ camera để quét QR. Camera cần được cấp quyền và chạy trên **localhost hoặc HTTPS**.

Kiểm tra trong terminal:

```powershell
php -v
php -m
composer --version
node -v
npm -v
```

Dự án dùng Laravel 13, Bootstrap 5, Vite, OpenSpout để đọc Excel, `qrcode` để tạo QR và `html5-qrcode` để quét QR. Phiên bản cụ thể được khóa trong `composer.lock` và `package-lock.json`.

## 3. Cài đặt lần đầu trên Windows

Chạy các lệnh bên dưới bằng **PowerShell**, tại thư mục chứa file `artisan`. Nếu dùng XAMPP, bật MySQL trước; Apache chỉ cần khi truy cập phpMyAdmin hoặc chạy ứng dụng qua Apache.

### Bước 1 — Cài các thư viện

```powershell
composer install
npm ci
```

Dùng các file lock sẵn có để cài đúng phiên bản. Không cần chạy `composer update` khi chỉ muốn khởi động dự án.

### Bước 2 — Tạo cấu hình môi trường

```powershell
if (-not (Test-Path .env)) { Copy-Item .env.example .env }
php artisan key:generate
```

Chỉ tạo `APP_KEY` khi cài mới. Giữ nguyên khóa và file `.env` nếu dự án đã được cấu hình.

Tạo database `meal_db` trong MySQL/phpMyAdmin, chọn bộ ký tự `utf8mb4`, rồi sửa `.env`:

```dotenv
APP_NAME="QLBA CPC1"
APP_ENV=local
APP_DEBUG=false
APP_URL=http://localhost:8000
APP_TIMEZONE=Asia/Ho_Chi_Minh

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=meal_db
DB_USERNAME=root
DB_PASSWORD=

MEAL_REGISTRATION_DAYS=7
MEAL_REGISTRATION_CUTOFF=08:00
```

Thay thông tin database theo máy của bạn. Mật khẩu trống chỉ phù hợp khi MySQL local của bạn được cấu hình như vậy.

**Khung đăng ký:** phần xử lý nghiệp vụ hiện giới hạn D−7 đến giờ chốt ngày ăn, nên đặt `MEAL_REGISTRATION_DAYS=7` để giao diện khớp với nghiệp vụ, thay cho giá trị 14 đang có trong `.env.example`. Giờ chốt nghiệp vụ đọc từ bảng `system_settings` với khóa `cutoff_time` (mặc định `08:00`); biến môi trường không thay thế giá trị đã lưu trong bảng này.

### Bước 3 — Tạo các bảng và thư mục lưu trữ

```powershell
php artisan config:clear
php artisan migrate
php artisan storage:link
```

Migration tạo/cập nhật bảng trong database đã cấu hình, gồm cả thông báo, phiên đăng nhập và hàng đợi. Không cần import SQL riêng khi cài mới. Với database có dữ liệu, sao lưu trước khi chạy migration; xem thêm [MIGRATION.md](MIGRATION.md).

### Bước 4 — Tạo tài khoản quản trị đầu tiên

Nếu đã có tài khoản quản trị, bỏ qua bước này. Database mới không được tự động cấp admin bởi `DatabaseSeeder`.

Mở Tinker:

```powershell
php artisan tinker
```

Nhập đoạn PHP sau và **thay email, mã nhân viên, mật khẩu** trước khi chạy:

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

Gõ `exit` để thoát. Đăng nhập bằng tài khoản vừa tạo, sau đó dùng giao diện quản trị để tạo tài khoản Bếp/Nhân viên và cấu hình quyền tương ứng.

`php artisan db:seed` **không bắt buộc**: seeder hiện chỉ tạo nhân viên thử nghiệm `test@example.com` với mật khẩu `password`, không tạo dữ liệu nghiệp vụ đầy đủ. Không dùng tài khoản này trên môi trường công khai; chạy seeder lặp lại có thể trùng email.

### Bước 5 — Build giao diện và chạy web

```powershell
npm run build
php artisan serve --host=127.0.0.1 --port=8000
```

Mở **[http://localhost:8000](http://localhost:8000)**. Giữ terminal chạy server; dừng bằng `Ctrl+C`.

Bước build là cần thiết vì giao diện QR tải bundle qua Vite, còn `public/build/` không được đưa lên Git. Các file CSS và JavaScript chính trong `public/` được phục vụ trực tiếp. Bootstrap và Bootstrap Icons tải từ CDN nên cần Internet để hiển thị đầy đủ.

## 4. Chạy trong các lần tiếp theo

Bật MySQL, mở terminal tại thư mục dự án:

```powershell
php artisan serve --port=8000
```

Khi chỉnh các tài nguyên trong `resources/css/` hoặc `resources/js/`, mở thêm terminal:

```powershell
npm run dev
```

Giữ cả hai terminal hoạt động. Nếu chỉ muốn chạy bản build, dùng `npm run build` rồi chạy PHP server. Sau khi dừng Vite, nếu ứng dụng vẫn trỏ tới máy chủ Vite đã tắt, xóa file `public/hot` còn sót và build lại.

Sau khi lấy code mới:

```powershell
composer install
npm ci
php artisan migrate
npm run build
php artisan config:clear
php artisan view:clear
```

### Tác vụ theo thời gian

Mở terminal riêng nếu muốn tác vụ đánh dấu no-show chạy định kỳ cả khi không có người mở trang:

```powershell
php artisan schedule:work
```

Lịch hiện tại trong `routes/console.php` chạy `qlba:mark-no-shows` mỗi phút. Hệ thống cũng đồng bộ các trạng thái theo thời gian khi truy cập các trang nghiệp vụ liên quan. Trên máy chủ, dùng lịch hệ điều hành gọi `php artisan schedule:run` mỗi phút.

### Email và chuyển tài khoản thử nghiệm

- Mặc định `MAIL_MAILER=log`: nội dung email được ghi vào `storage/logs/laravel.log`, không gửi tới hộp thư. Cấu hình SMTP trong `.env` nếu cần gửi email khôi phục mật khẩu thật.
- Khi `APP_ENV=local`, header hỗ trợ chuyển nhanh giữa các tài khoản đang hoạt động có sẵn. Chức năng này không tự tạo tài khoản. Dùng `APP_ENV=production` khi công khai ứng dụng để tắt chức năng chuyển tài khoản local.

## 5. Cấu trúc thư mục

```text
BTL_PHP_CPC1/
├── app/
│   ├── Console/Commands/       # Lệnh Artisan: no-show, đồng bộ hạn duyệt...
│   ├── Http/
│   │   ├── Controllers/        # Nhận request, gọi service, trả view/redirect
│   │   ├── Middleware/         # Kiểm tra đăng nhập, vai trò và quyền
│   │   └── Requests/           # Validate dữ liệu biểu mẫu
│   ├── Mail/                   # Email của hệ thống
│   ├── Models/                 # Eloquent models và quan hệ dữ liệu
│   ├── Providers/              # Khởi tạo dịch vụ, cấu hình dùng chung
│   └── Services/               # Nghiệp vụ thực đơn, suất ăn, QR, nhượng suất...
├── bootstrap/                 # Khởi tạo Laravel và cấu hình middleware
├── config/                    # Cấu hình ứng dụng, database, mail, qlba...
├── database/
│   ├── factories/             # Dữ liệu mẫu cho kiểm thử
│   ├── migrations/            # Lịch sử tạo/cập nhật cấu trúc database
│   └── seeders/               # Khởi tạo dữ liệu thử nghiệm
├── public/                    # Document root khi chạy web
│   ├── build/                 # Bundle Vite sinh ra sau npm run build
│   ├── css/                   # CSS chung, admin, portal, responsive...
│   ├── images/                # Logo và ảnh tĩnh
│   └── js/                    # JS sidebar, toast, bộ lọc, nhập thực đơn...
├── resources/
│   ├── css/                   # CSS nguồn do Vite xử lý
│   ├── js/                    # JS nguồn, gồm qr.js tạo/quét QR
│   └── views/                 # Các giao diện Blade
│       ├── layouts/           # Khung trang, header, sidebar, footer, toast
│       ├── dashboard/         # Giao diện tổng quan và màn hình theo vai trò
│       ├── auth/              # Đăng nhập, khôi phục mật khẩu
│       ├── admin/             # Tài khoản, phân quyền, thông báo, khiếu nại
│       ├── meals/             # Nhượng suất, danh sách chờ, nhật ký suất ăn
│       ├── menus/             # Form lập thực đơn và xem trước nhập tệp
│       ├── notifications/     # Danh sách thông báo
│       ├── profile/           # Hồ sơ tài khoản
│       └── reports/           # Báo cáo
├── routes/
│   ├── web.php                # Route web và phân quyền theo vai trò
│   └── console.php            # Lệnh console và lịch tác vụ
├── storage/                   # Log, cache, session và file tải lên
├── tests/                     # Kiểm thử Feature/Unit
├── vendor/                    # Thư viện PHP do Composer cài
├── node_modules/              # Thư viện JavaScript do npm cài
├── .env.example               # Mẫu cấu hình, không chứa bí mật thật
├── artisan                    # CLI Laravel
├── composer.json / .lock      # Thư viện PHP và phiên bản đã khóa
├── package.json               # Thư viện JS và lệnh frontend
├── package-lock.json          # Phiên bản JS đã khóa
├── phpunit.xml                # Cấu hình kiểm thử
└── vite.config.js             # Cấu hình build frontend
```

Luồng xử lý chính: **Route → Middleware → Controller/Form Request → Service → Model → Blade/Response**. Các màn Nhân viên và Bếp hiện được điều phối bởi `DashboardController`; nghiệp vụ được đặt trong các service tương ứng để tái sử dụng.

## 6. Kiểm thử và định dạng code

```powershell
# Chạy toàn bộ kiểm thử
php artisan test --compact

# Chỉ chạy các luồng thực đơn và nghiệp vụ liên quan
php artisan test --compact tests/Feature/MenuBatchTest.php tests/Feature/ErdWorkflowTest.php

# Định dạng các file PHP đang thay đổi
vendor/bin/pint --dirty --format agent
```

`phpunit.xml` cấu hình SQLite trong bộ nhớ (`:memory:`), không dùng database MySQL đang chạy ứng dụng. Bật extension `pdo_sqlite` trước khi chạy kiểm thử.

## 7. Lỗi thường gặp

| Hiện tượng | Cách kiểm tra/xử lý |
| --- | --- |
| Terminal không nhận `php` hoặc `composer` | Kiểm tra PATH; với XAMPP, trỏ tới thư mục PHP đúng phiên bản. |
| Không kết nối được database | Bật MySQL, kiểm tra `DB_HOST`, cổng, tên database và thông tin đăng nhập; chạy `php artisan config:clear`. |
| Thiếu bảng như `notifications` hoặc `sessions` | Kiểm tra đang trỏ đúng database, chạy `php artisan migrate` và xem `php artisan migrate:status`. |
| Thiếu `vendor/autoload.php` | Chạy `composer install`. |
| Không tìm thấy Vite manifest hoặc QR không tải | Chạy `npm ci` rồi `npm run build`, hoặc giữ `npm run dev` hoạt động. |
| Giao diện chưa cập nhật | Nhấn `Ctrl+F5`, chạy `php artisan view:clear`; nếu sửa tài nguyên Vite thì build lại. |
| Không mở được camera | Dùng localhost hoặc HTTPS, cấp quyền camera và kiểm tra thiết bị có đang bị ứng dụng khác sử dụng. |
| Không thấy email đặt lại mật khẩu | Với mailer `log`, xem `storage/logs/laravel.log`; muốn gửi email thật cần SMTP. |
| HTTP 429 khi đăng nhập | Hệ thống giới hạn số lần thử; chờ hết thời gian giới hạn rồi thử lại, không gửi liên tiếp. |
| Cổng 8000 đang được sử dụng | Chạy `php artisan serve --port=8001` và truy cập đúng cổng. |

Khi chạy qua Apache/Nginx, document root phải trỏ tới **`public/`**. Giữ `.env`, file upload và log ngoài Git; không chạy `migrate:fresh`/`db:wipe` trên database có dữ liệu cần giữ. Khi công khai ứng dụng, dùng HTTPS, `APP_ENV=production`, `APP_DEBUG=false` và thông tin đăng nhập riêng.
