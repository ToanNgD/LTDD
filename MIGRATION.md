# Schema và migration

Schema MySQL/MariaDB dùng chung của CPC1 nằm tại [database/schema/mysql-schema.sql](database/schema/mysql-schema.sql). Xem [ERD](ERD.md) để tra cứu 19 bảng nghiệp vụ. Bảy bảng còn lại do Laravel dùng cho migration, phiên đăng nhập, cache và hàng đợi.

## Cài mới

Tạo database MySQL/MariaDB trống, cấu hình `.env` và đảm bảo trình khách `mysql` có trong PATH. Sau đó chạy:

```bash
php artisan migrate
```

Laravel nạp một file SQL chứa cấu trúc, mốc cài đặt và 12 dòng quyền mặc định. Có thể nhập trực tiếp file `mysql-schema.sql` vào một database trống. Tạo tài khoản quản trị đầu tiên theo [README](README.md#4-tạo-tài-khoản-quản-trị-đầu-tiên).

## Bảo trì

- Tạo migration mới khi có thay đổi tiếp theo. Laravel chạy các migration mới sau khi nạp schema.
- [Schema SQLite](database/schema/sqlite-schema.sql) dùng cho bộ test trong bộ nhớ. Khi cập nhật schema, đối chiếu cấu trúc và 12 quyền mặc định giữa bản MySQL và SQLite.
- Nếu tạo lại bản dump bằng `php artisan schema:dump`, bổ sung lại quyền mặc định vì Laravel chỉ xuất cấu trúc và bản ghi bảng `migrations`. Cập nhật [ERD](ERD.md) khi bảng, khóa hoặc trường nghiệp vụ thay đổi.
