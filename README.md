# QLBA CPC1: Hệ thống quản lý bếp ăn 🍱

**QLBA CPC1** là trang web giúp một công ty quản lý bữa trưa cho nhân viên: từ lúc bếp lên thực đơn, nhân viên đăng ký suất ăn, đến lúc quét mã QR nhận cơm và làm báo cáo.

Mục tiêu là bỏ cách đăng ký bằng giấy hoặc nhắn tin, giúp bếp biết trước cần nấu bao nhiêu suất và giảm đồ ăn thừa.

---

## Ai dùng và dùng để làm gì?

Hệ thống có 3 loại người dùng, mỗi người thấy một giao diện riêng:

### 👤 Nhân viên
- Xem thực đơn các ngày tới và **đăng ký suất ăn** ngay trên cùng một trang.
- Nhận **mã QR** để đưa cho bếp quét khi lấy cơm.
- Hủy suất nếu bận. Có thể **nhượng suất** cho đồng nghiệp hoặc nhường cho bất kỳ ai cần.
- Nếu hết suất thì đăng ký **danh sách chờ**, có người hủy là được nhận.
- Gửi góp ý hoặc khiếu nại về bữa ăn, xem thông báo.

### 👨‍🍳 Bếp
- Lên **thực đơn nhiều ngày** cùng lúc, hoặc nhập nhanh từ file Excel/CSV.
- Gửi thực đơn cho quản trị viên duyệt; nếu bị từ chối thì sửa và gửi lại.
- Xem có bao nhiêu người đăng ký mỗi ngày.
- **Quét QR** để xác nhận nhân viên đã nhận cơm.
- Trả lời phản hồi của nhân viên.

### 🛠️ Quản trị viên
- Tạo và quản lý tài khoản, phân quyền cho từng người.
- Duyệt hoặc từ chối thực đơn của bếp.
- Gửi thông báo, xử lý khiếu nại.
- Xem và **xuất báo cáo** số suất ăn.

> Hiện hệ thống phục vụ **một bữa trưa mỗi ngày**. Nhân viên đăng ký trước tối đa 7 ngày, hạn chót là 8 giờ sáng của ngày ăn.

---

## Một ngày dùng hệ thống trông thế nào?

```
Bếp lên thực đơn ──► Admin duyệt ──► Nhân viên đăng ký ──► Hết giờ chốt (8:00)
                                                                 │
           Báo cáo cuối ngày ◄── Bếp quét QR phát cơm ◄──────────┘
```

Ai đăng ký mà không đến lấy cơm sẽ tự động bị ghi nhận là **vắng mặt**.

---

## Chạy thử trên máy

**Cần có:** PHP 8.3+, Composer, Node.js 20+, và MySQL (có thể dùng XAMPP).

```bash
# 1. Cài thư viện
composer install
npm ci

# 2. Tạo file cấu hình
cp .env.example .env        # Windows PowerShell: Copy-Item .env.example .env
php artisan key:generate
```

Tạo một database tên `meal_db` trong MySQL (phpMyAdmin), rồi mở file `.env` và sửa phần `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` cho đúng máy của bạn.

```bash
# 3. Tạo bảng và build giao diện
php artisan migrate
php artisan storage:link
npm run build

# 4. Chạy web
php artisan serve
```

Mở trình duyệt tại **http://localhost:8000**.

Lần đầu chạy chưa có tài khoản nào. Cách tạo tài khoản quản trị đầu tiên có trong [HUONG_DAN_CHI_TIET.md](HUONG_DAN_CHI_TIET.md#bước-4--tạo-tài-khoản-quản-trị-đầu-tiên).

---

## Dự án được làm bằng gì?

- **Laravel 13** (PHP): phần xử lý phía máy chủ
- **Blade + Bootstrap 5**: giao diện
- **MySQL / MariaDB**: lưu dữ liệu
- **qrcode, html5-qrcode**: tạo và quét mã QR bằng camera
- **OpenSpout**: đọc file Excel khi nhập thực đơn

Code chính nằm ở:

```
app/Services/      → Xử lý nghiệp vụ: thực đơn, suất ăn, QR, nhượng suất…
app/Http/          → Nhận yêu cầu từ trình duyệt và kiểm tra quyền
resources/views/   → Các trang giao diện
database/          → Cấu trúc các bảng dữ liệu
tests/             → Kiểm thử tự động
```

---

## Muốn tìm hiểu sâu hơn?

- **Hướng dẫn cài đặt đầy đủ, cấu trúc thư mục, chạy test và cách sửa lỗi thường gặp:** xem [HUONG_DAN_CHI_TIET.md](HUONG_DAN_CHI_TIET.md)
- **Cập nhật database đang có dữ liệu:** xem [MIGRATION.md](MIGRATION.md)

---

## Nhóm thực hiện

- Đặng Ngọc Toàn ([@ToanNgD](https://github.com/ToanNgD))
- [@pmhieu27](https://github.com/pmhieu27)
