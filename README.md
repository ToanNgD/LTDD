# QLBA CPC1 — Hệ thống quản lý bếp ăn

Ứng dụng quản lý suất ăn nội bộ được xây dựng bằng **Laravel 13** theo mô hình MVC, sử dụng PHP, Blade, Eloquent và MySQL/MariaDB. Dự án phục vụ ba nhóm người dùng: nhân viên, nhân viên bếp và quản trị viên. Giao diện sử dụng thương hiệu CPC1; nghiệp vụ được xử lý trong các controller, service và model của Laravel.

## Chức năng

### Nhân viên

- Đăng ký hoặc hủy suất ăn theo ngày và ca.
- Đặt suất ăn cho khách và xem lịch sử đăng ký.
- Xem thực đơn, thông báo và cập nhật hồ sơ.
- Gửi góp ý/khiếu nại, đính kèm ảnh và xem phản hồi.

### Nhân viên bếp

- Check-in thủ công bằng mã nhân viên; hỗ trợ xác nhận suất phát sinh và hoàn tác check-in.
- Theo dõi số liệu, danh sách suất ăn và đánh dấu no-show.
- Tạo, gửi duyệt thực đơn và quản lý mẫu thực đơn.

### Quản trị viên

- Xem tổng quan, quản lý tài khoản và phân quyền.
- Duyệt/từ chối thực đơn; quản lý thông báo và khiếu nại.
- Xem, xuất báo cáo suất ăn và điều chỉnh đăng ký ngoài hạn.

Nhận diện khuôn mặt, quản lý nguyên liệu, nhà cung cấp, mua hàng và thanh toán không thuộc phạm vi ứng dụng Laravel hiện tại.

## Công nghệ và yêu cầu

- PHP **8.3 trở lên** và Composer 2.
- MySQL hoặc MariaDB. Có thể dùng MySQL đi kèm XAMPP.
- Các extension PHP cần cho Laravel và kết nối cơ sở dữ liệu, đặc biệt `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `curl` và `xml`.
- Nếu chạy bộ kiểm thử, bật thêm extension `pdo_sqlite`.
- Node.js/npm chỉ cần khi làm việc với tài nguyên Vite trong `resources/`.

Kiểm tra PHP mà terminal đang sử dụng:

```powershell
php -v
composer --version
```

Nếu dùng XAMPP, đảm bảo PHP CLI đang trỏ tới phiên bản PHP 8.3 trở lên. Nếu lệnh `php` không được nhận diện, thêm thư mục PHP của XAMPP (ví dụ `C:\xampp\php`) vào `PATH`, hoặc gọi trực tiếp `C:\xampp\php\php.exe`.

## Cài đặt và chạy trên Windows/XAMPP

Mở PowerShell tại thư mục dự án — thư mục chứa file `artisan`.

### 1. Cài dependencies và tạo cấu hình local

```powershell
if (-not (Test-Path .env)) { Copy-Item .env.example .env }
composer install
php artisan key:generate
```

Lệnh kiểm tra trước khi sao chép giúp không ghi đè `.env` đã có. Không đưa `.env` lên GitHub vì file này chứa cấu hình và thông tin kết nối riêng của máy chủ.

### 2. Tạo database MySQL bằng XAMPP

1. Mở XAMPP Control Panel và khởi động **MySQL**.
2. Mở phpMyAdmin tại `http://localhost/phpmyadmin`.
3. Tạo một database, ví dụ `meal_db`, với collation `utf8mb4_unicode_ci`.
4. Mở `.env` và cấu hình thông tin MySQL tương ứng:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=meal_db
DB_USERNAME=root
DB_PASSWORD=
```

`DB_PASSWORD` để trống chỉ phù hợp với cấu hình XAMPP local mặc định. Hãy dùng tài khoản và mật khẩu riêng khi triển khai lên máy chủ.

### 3. Tạo bảng và liên kết lưu trữ

```powershell
php artisan migrate
php artisan storage:link
```

Các bảng được khai báo trong `database/migrations/` và được tạo trong database đã cấu hình; không cần import một file SQL riêng để cài mới. Migration cũng hỗ trợ một số trường hợp database QLBA cũ, vì vậy hãy sao lưu và thử trên bản sao trước khi kết nối database đang có dữ liệu.

### 4. Tạo tài khoản quản trị đầu tiên

Migration không tạo tài khoản đăng nhập admin mặc định. Nếu database đã có tài khoản phù hợp thì dùng tài khoản đó; nếu là database mới, chạy:

```powershell
php artisan tinker
```

Trong Tinker, tạo admin với mật khẩu mạnh của riêng bạn:

```php
\App\Models\User::create([
    'role' => 'admin',
    'email' => 'admin@example.com',
    'password' => \Illuminate\Support\Facades\Hash::make('ThayBangMatKhauManh'),
    'name' => 'Quản trị hệ thống',
    'is_approved' => true,
    'is_blocked' => false,
]);
```

Thoát Tinker bằng `exit`, sau đó đăng nhập bằng email và mật khẩu vừa tạo. Không dùng mật khẩu ví dụ này trong môi trường thật. `DatabaseSeeder` hiện tại chỉ tạo tài khoản thử nghiệm, không tạo admin; không dùng tài khoản thử nghiệm trong production.

### 5. Khởi chạy ứng dụng

```powershell
php artisan serve
```

Mở `http://127.0.0.1:8000`. Dừng server bằng `Ctrl+C`.

Nếu triển khai qua Apache thay vì `artisan serve`, document root của VirtualHost phải trỏ tới thư mục `public/`, không trỏ tới thư mục gốc của dự án. Giao diện tải Bootstrap và Bootstrap Icons từ CDN nên cần kết nối Internet để hiển thị đầy đủ.

## Cấu hình thường dùng

Các giá trị mặc định nằm trong `.env.example`:

```dotenv
MEAL_COST=60000
MEAL_REGISTRATION_DAYS=14
MEAL_REGISTRATION_CUTOFF=08:00
```

Sau khi chỉnh biến môi trường, có thể làm mới cấu hình đã cache bằng:

```powershell
php artisan config:clear
```

Đặt lại mật khẩu qua email cần cấu hình SMTP (`MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`). Mặc định `MAIL_MAILER=log` ghi email vào log thay vì gửi tới hộp thư.

Các tác vụ no-show và hết hạn duyệt thực đơn cần Laravel Scheduler. Khi chạy local, mở terminal thứ hai:

```powershell
php artisan schedule:work
```

Trên server, cấu hình hệ thống gọi `php artisan schedule:run` mỗi phút.

## Kiểm thử và tài nguyên frontend

Chạy bộ kiểm thử:

```powershell
php artisan test
```

Kiểm tra định dạng PHP bằng Pint:

```powershell
vendor\bin\pint --test
```

Tài nguyên giao diện Laravel trong `resources/css/` và `resources/js/` được quản lý bằng Vite. Nếu cần build chúng:

```powershell
npm install
npm run dev
```

Hoặc tạo bản build:

```powershell
npm run build
```

Các stylesheet của giao diện chính hiện nằm trong `public/css/` và được Laravel phục vụ trực tiếp.

## Cấu trúc dự án

```text
app/
├── Http/Controllers/   # Nhận request và trả response/view
├── Http/Requests/      # Xác thực dữ liệu đầu vào
├── Http/Middleware/    # Xác thực vai trò và quyền
├── Models/             # Eloquent models
└── Services/           # Nghiệp vụ và truy vấn
database/
├── migrations/         # Định nghĩa/cập nhật cấu trúc bảng
├── factories/
└── seeders/
resources/views/         # Giao diện Blade
public/css/              # Theme và CSS ứng dụng
public/images/           # Logo và hình ảnh tĩnh
routes/web.php           # Các route theo vai trò
tests/                   # Unit và feature tests
legacy/                  # Mã nguồn cũ để tham khảo
```

## Lưu ý database và triển khai

- Sao lưu database trước khi chạy migration trên dữ liệu QLBA hiện có; xem thêm [MIGRATION.md](MIGRATION.md) về phạm vi tương thích.
- **Không chạy `php artisan migrate:fresh` hoặc `php artisan db:wipe` trên database có dữ liệu cần giữ**; các lệnh này xóa bảng/dữ liệu.
- Dùng `php artisan migrate:status` để xem trạng thái migration.
- Không commit `.env`, thông tin đăng nhập, log, file upload hoặc database local.
- Khi triển khai production, đặt `APP_DEBUG=false`, dùng HTTPS, mật khẩu mạnh và cấu hình SMTP phù hợp.

Thư mục `legacy/` chỉ là tài liệu/mã nguồn tham khảo; ứng dụng chạy từ project Laravel hiện tại. Các API cũ không được đảm bảo tương thích với route Laravel.
