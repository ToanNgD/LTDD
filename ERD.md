# ERD hệ thống quản lý suất ăn CPC1

Sơ đồ mô tả 19 bảng nghiệp vụ trong [schema MySQL/MariaDB](database/schema/mysql-schema.sql). Bảy bảng hạ tầng Laravel nằm ngoài phạm vi sơ đồ.

    ```mermaid
    erDiagram
        users o|..o{ audit_logs : actor_id
        meal_registrations ||..o| feedbacks : meal_registration_id
        users o|..o{ feedbacks : replied_by
        users ||..o{ feedbacks : user_id
        users o|..o{ meal_checkins : checked_by
        meal_registrations ||..o| meal_checkins : meal_registration_id
        meal_registrations ||..o{ meal_qr_tokens : meal_registration_id
        users ||..o{ meal_registrations : user_id
        users ||..o{ meal_transfers : from_user_id
        meal_registrations ||..o{ meal_transfers : meal_registration_id
        meal_registrations o|..o| meal_transfers : received_registration_id
        users o|..o{ meal_transfers : to_user_id
        menus ||..o{ menu_change_requests : menu_id
        users ||..o{ menu_change_requests : requested_by
        users o|..o{ menu_change_requests : reviewed_by
        menus o|..o{ menu_publications : source_menu_id
        users o|..o{ menus : approved_by
        users o|..o{ menus : submitted_by
        users ||..o{ notifications : user_id
        users ||..o{ otp_challenges : user_id
        users o|..o{ system_setting_changes : changed_by
        departments o|..o{ users : department_id
        meal_transfers o|..o| waitlists : matched_transfer_id
        users ||..o{ waitlists : user_id

        audit_logs {
            bigint id PK
            varchar entity_type
            bigint entity_id
            varchar action
            bigint actor_id FK
            text note
            timestamp created_at
            longtext before_data
            longtext after_data
        }
        departments {
            bigint id PK
            varchar code UK
            varchar name
            timestamp created_at
            timestamp updated_at
        }
        feedbacks {
            bigint id PK
            bigint meal_registration_id UK, FK
            bigint user_id FK
            text content
            varchar image_path
            varchar status
            text reply_content
            bigint replied_by FK
            timestamp replied_at
            timestamp escalated_at
            text escalate_reason
            timestamp sla_deadline_at
            timestamp created_at
            timestamp updated_at
            varchar category
            timestamp escalate_due_at
            timestamp overdue_at
        }
        meal_checkins {
            bigint id PK
            bigint meal_registration_id UK, FK
            varchar method
            text reason
            tinyint is_override
            bigint checked_by FK
            timestamp checked_at
            timestamp created_at
            timestamp updated_at
            varchar override_type
        }
        meal_qr_tokens {
            bigint id PK
            bigint meal_registration_id FK
            varchar token UK
            varchar issue_reason
            timestamp issued_at
            timestamp invalidated_at
            varchar invalidation_reason
        }
        meal_registrations {
            bigint id PK
            bigint user_id FK
            date serve_date
            varchar shift
            varchar status
            varchar source
            varchar qr_token UK
            timestamp qr_expires_at
            tinyint is_subsidized
            timestamp cancelled_at
            timestamp created_at
            timestamp updated_at
        }
        meal_transfers {
            bigint id PK
            bigint meal_registration_id FK
            bigint from_user_id FK
            bigint to_user_id FK
            varchar type
            varchar status
            timestamp expires_at
            timestamp responded_at
            timestamp created_at
            timestamp updated_at
            bigint received_registration_id UK, FK
        }
        menu_change_requests {
            bigint id PK
            bigint menu_id FK
            bigint requested_by FK
            bigint reviewed_by FK
            text proposed_dishes
            text proposed_note
            text reason
            text review_note
            varchar status
            timestamp expires_at
            timestamp reviewed_at
            timestamp created_at
            timestamp updated_at
            text original_dishes
            timestamp submit_deadline_at
        }
        menu_publications {
            bigint id PK
            date serve_date
            varchar shift
            bigint source_menu_id FK
            varchar source_type
            text dishes_snapshot
            timestamp published_at
        }
        menus {
            bigint id PK
            date serve_date
            varchar shift
            text dishes
            text note
            varchar status
            text reject_reason
            tinyint is_late_submit
            tinyint is_late_approve
            bigint submitted_by FK
            timestamp submitted_at
            bigint approved_by FK
            timestamp approved_at
            timestamp created_at
            timestamp updated_at
            timestamp first_submitted_at
            timestamp approval_deadline
        }
        notices {
            bigint id PK
            varchar title
            text content
            varchar target_role
            bigint created_by
            datetime expires_at
            timestamp created_at
            timestamp updated_at
        }
        notifications {
            bigint id PK
            bigint user_id FK
            varchar type
            varchar ref_id
            varchar title
            text message
            tinyint is_read
            timestamp read_at
            timestamp created_at
        }
        otp_challenges {
            bigint id PK
            bigint user_id FK
            varchar purpose
            varchar code_hash
            tinyint failed_attempts
            timestamp sent_at
            timestamp expires_at
            timestamp verified_at
            timestamp grant_expires_at
            timestamp consumed_at
            timestamp invalidated_at
            varchar invalidation_reason
            timestamp locked_until
            timestamp created_at
        }
        role_permissions {
            bigint id PK
            varchar role
            varchar module
            tinyint can_view
            tinyint can_create
            tinyint can_edit
            tinyint can_delete
            tinyint can_export
            timestamp created_at
            timestamp updated_at
        }
        service_calendar {
            bigint id PK
            date date UK
            tinyint is_open
            varchar note
            timestamp created_at
            timestamp updated_at
            int planned_meal_count
            timestamp meal_count_closed_at
        }
        system_setting_changes {
            bigint id PK
            varchar setting_key
            varchar old_value
            varchar new_value
            timestamp effective_from
            varchar reason
            bigint changed_by FK
            timestamp created_at
        }
        system_settings {
            bigint id PK
            varchar setting_key UK
            varchar setting_value
            varchar description
            timestamp created_at
            timestamp updated_at
        }
        users {
            bigint id PK
            varchar employee_code UK
            varchar full_name
            varchar role
            varchar status
            bigint department_id FK
            varchar avatar_path
            varchar email UK
            varchar password
            varchar phone
            varchar remember_token
            timestamp created_at
            timestamp updated_at
            varchar personal_email
            varchar job_title
            tinyint must_change_password
            timestamp initial_password_expires_at
            tinyint password_change_failed_attempts
            timestamp password_change_locked_until
        }
        waitlists {
            bigint id PK
            bigint user_id FK
            date serve_date
            varchar shift
            varchar status
            bigint matched_transfer_id UK, FK
            timestamp created_at
            timestamp updated_at
        }

```

## Ràng buộc và cách đọc

- `PK` là khóa chính, `FK` là khóa ngoại, `UK` là khóa duy nhất trên một cột. Sơ đồ hiển thị khóa ngoại vật lý và cho biết đầu liên kết có bắt buộc hay không.
- `menus` và `menu_publications` có khóa duy nhất theo cặp `(serve_date, shift)`. `role_permissions` có khóa duy nhất theo cặp `(role, module)`.
- `meal_transfers.meal_registration_id` liên kết suất gốc. `received_registration_id` liên kết suất mới của người nhận khi giao dịch hoàn tất. `waitlists.matched_transfer_id` liên kết lượt chờ với giao dịch đã ghép.
- `users.role` dùng cùng mã vai trò với `role_permissions.role`. `system_setting_changes.setting_key` tham chiếu khóa tham số theo nghiệp vụ. Các liên kết này không có ràng buộc khóa ngoại trong database. `notices.created_by` cũng không có khóa ngoại vật lý.
- `audit_logs.entity_type` và `entity_id` xác định đối tượng của nhật ký theo nghiệp vụ. `actor_id` là khóa ngoại vật lý đến tài khoản thực hiện.
```
