-- SQLite schema for the automated test suite.
CREATE TABLE "audit_logs" ("id" integer primary key autoincrement not null, "entity_type" varchar not null, "entity_id" integer, "action" varchar not null, "actor_id" integer, "note" text, "created_at" datetime not null default CURRENT_TIMESTAMP, "before_data" text, "after_data" text, foreign key("actor_id") references "users"("id") on delete set null);
CREATE TABLE "cache" ("key" varchar not null, "value" text not null, "expiration" integer not null, primary key ("key"));
CREATE TABLE "cache_locks" ("key" varchar not null, "owner" varchar not null, "expiration" integer not null, primary key ("key"));
CREATE TABLE "departments" ("id" integer primary key autoincrement not null, "code" varchar not null, "name" varchar not null, "created_at" datetime, "updated_at" datetime);
CREATE TABLE "failed_jobs" ("id" integer primary key autoincrement not null, "uuid" varchar not null, "connection" varchar not null, "queue" varchar not null, "payload" text not null, "exception" text not null, "failed_at" datetime not null default CURRENT_TIMESTAMP);
CREATE TABLE "feedbacks" ("id" integer primary key autoincrement not null, "meal_registration_id" integer not null, "user_id" integer not null, "content" text not null, "image_path" varchar, "status" varchar not null default 'pending', "reply_content" text, "replied_by" integer, "replied_at" datetime, "escalated_at" datetime, "escalate_reason" text, "sla_deadline_at" datetime, "created_at" datetime, "updated_at" datetime, "category" varchar, "escalate_due_at" datetime, "overdue_at" datetime, foreign key("meal_registration_id") references "meal_registrations"("id") on delete cascade, foreign key("user_id") references "users"("id") on delete cascade, foreign key("replied_by") references "users"("id") on delete set null);
CREATE TABLE "job_batches" ("id" varchar not null, "name" varchar not null, "total_jobs" integer not null, "pending_jobs" integer not null, "failed_jobs" integer not null, "failed_job_ids" text not null, "options" text, "cancelled_at" integer, "created_at" integer not null, "finished_at" integer, primary key ("id"));
CREATE TABLE "jobs" ("id" integer primary key autoincrement not null, "queue" varchar not null, "payload" text not null, "attempts" integer not null, "reserved_at" integer, "available_at" integer not null, "created_at" integer not null);
CREATE TABLE "meal_checkins" ("id" integer primary key autoincrement not null, "meal_registration_id" integer not null, "method" varchar not null, "reason" text, "is_override" tinyint(1) not null default '0', "checked_by" integer, "checked_at" datetime not null, "created_at" datetime, "updated_at" datetime, "override_type" varchar, foreign key("meal_registration_id") references "meal_registrations"("id") on delete cascade, foreign key("checked_by") references "users"("id") on delete set null);
CREATE TABLE "meal_qr_tokens" ("id" integer primary key autoincrement not null, "meal_registration_id" integer not null, "token" varchar not null, "issue_reason" varchar not null default 'register', "issued_at" datetime not null default CURRENT_TIMESTAMP, "invalidated_at" datetime, "invalidation_reason" varchar, foreign key("meal_registration_id") references "meal_registrations"("id") on delete cascade);
CREATE TABLE "meal_registrations" ("id" integer primary key autoincrement not null, "user_id" integer not null, "serve_date" date not null, "shift" varchar not null default 'lunch', "status" varchar not null default 'registered', "source" varchar not null default 'self', "qr_token" varchar, "qr_expires_at" datetime, "is_subsidized" tinyint(1) not null default '0', "cancelled_at" datetime, "created_at" datetime, "updated_at" datetime, foreign key("user_id") references "users"("id") on delete cascade);
CREATE TABLE "meal_transfers" ("id" integer primary key autoincrement not null, "meal_registration_id" integer not null, "from_user_id" integer not null, "to_user_id" integer, "type" varchar not null, "status" varchar not null default ('waiting'), "expires_at" datetime not null, "responded_at" datetime, "created_at" datetime, "updated_at" datetime, "received_registration_id" integer, foreign key("to_user_id") references "users"("id") on delete set null on update no action, foreign key("from_user_id") references "users"("id") on delete cascade on update no action, foreign key("meal_registration_id") references "meal_registrations"("id") on delete cascade on update no action, foreign key("received_registration_id") references "meal_registrations"("id") on delete set null);
CREATE TABLE "menu_change_requests" ("id" integer primary key autoincrement not null, "menu_id" integer not null, "requested_by" integer not null, "reviewed_by" integer, "proposed_dishes" text not null, "proposed_note" text, "reason" text not null, "review_note" text, "status" varchar not null default 'pending', "expires_at" datetime, "reviewed_at" datetime, "created_at" datetime, "updated_at" datetime, "original_dishes" text, "submit_deadline_at" datetime, foreign key("menu_id") references "menus"("id") on delete cascade, foreign key("requested_by") references "users"("id") on delete cascade, foreign key("reviewed_by") references "users"("id") on delete set null);
CREATE TABLE "menu_publications" ("id" integer primary key autoincrement not null, "serve_date" date not null, "shift" varchar not null default 'lunch', "source_menu_id" integer, "source_type" varchar not null, "dishes_snapshot" text, "published_at" datetime not null default CURRENT_TIMESTAMP, foreign key("source_menu_id") references "menus"("id") on delete set null);
CREATE TABLE "menus" ("id" integer primary key autoincrement not null, "serve_date" date not null, "shift" varchar not null default 'lunch', "dishes" text not null, "note" text, "status" varchar not null default 'draft', "reject_reason" text, "is_late_submit" tinyint(1) not null default '0', "is_late_approve" tinyint(1) not null default '0', "submitted_by" integer, "submitted_at" datetime, "approved_by" integer, "approved_at" datetime, "created_at" datetime, "updated_at" datetime, "first_submitted_at" datetime, "approval_deadline" datetime, foreign key("submitted_by") references "users"("id") on delete set null, foreign key("approved_by") references "users"("id") on delete set null);
CREATE TABLE "migrations" ("id" integer primary key autoincrement not null, "migration" varchar not null, "batch" integer not null);
CREATE TABLE "notices" ("id" integer primary key autoincrement not null, "title" varchar, "content" text, "target_role" varchar not null default 'all', "created_by" integer, "expires_at" datetime, "created_at" datetime, "updated_at" datetime);
CREATE TABLE "notifications" ("id" integer primary key autoincrement not null, "user_id" integer not null, "type" varchar not null, "ref_id" varchar, "title" varchar not null, "message" text not null, "is_read" tinyint(1) not null default '0', "read_at" datetime, "created_at" datetime not null default CURRENT_TIMESTAMP, foreign key("user_id") references "users"("id") on delete cascade);
CREATE TABLE "otp_challenges" ("id" integer primary key autoincrement not null, "user_id" integer not null, "purpose" varchar not null, "code_hash" varchar not null, "failed_attempts" integer not null default '0', "sent_at" datetime, "expires_at" datetime not null, "verified_at" datetime, "grant_expires_at" datetime, "consumed_at" datetime, "invalidated_at" datetime, "invalidation_reason" varchar, "locked_until" datetime, "created_at" datetime not null default CURRENT_TIMESTAMP, foreign key("user_id") references "users"("id") on delete cascade);
CREATE TABLE "role_permissions" ("id" integer primary key autoincrement not null, "role" varchar not null, "module" varchar not null, "can_view" tinyint(1) not null default '0', "can_create" tinyint(1) not null default '0', "can_edit" tinyint(1) not null default '0', "can_delete" tinyint(1) not null default '0', "can_export" tinyint(1) not null default '0', "created_at" datetime, "updated_at" datetime);
CREATE TABLE "service_calendar" ("id" integer primary key autoincrement not null, "date" date not null, "is_open" tinyint(1) not null default '1', "note" varchar, "created_at" datetime, "updated_at" datetime, "planned_meal_count" integer, "meal_count_closed_at" datetime);
CREATE TABLE "sessions" ("id" varchar not null, "user_id" integer, "ip_address" varchar, "user_agent" text, "payload" text not null, "last_activity" integer not null, primary key ("id"));
CREATE TABLE "system_setting_changes" ("id" integer primary key autoincrement not null, "setting_key" varchar not null, "old_value" varchar, "new_value" varchar not null, "effective_from" datetime not null, "reason" varchar, "changed_by" integer, "created_at" datetime not null default CURRENT_TIMESTAMP, foreign key("changed_by") references "users"("id") on delete set null);
CREATE TABLE "system_settings" ("id" integer primary key autoincrement not null, "setting_key" varchar not null, "setting_value" varchar not null, "description" varchar, "created_at" datetime, "updated_at" datetime);
CREATE TABLE "users" ("id" integer primary key autoincrement not null, "role" varchar not null default ('employee'), "email" varchar, "password" varchar, "phone" varchar, "remember_token" varchar, "created_at" datetime, "updated_at" datetime, "employee_code" varchar, "full_name" varchar, "status" varchar not null default 'active', "department_id" integer, "avatar_path" varchar, "personal_email" varchar, "job_title" varchar, "must_change_password" tinyint(1) not null default '0', "initial_password_expires_at" datetime, "password_change_failed_attempts" integer not null default '0', "password_change_locked_until" datetime, foreign key("department_id") references "departments"("id") on delete set null);
CREATE TABLE "waitlists" ("id" integer primary key autoincrement not null, "user_id" integer not null, "serve_date" date not null, "shift" varchar not null default ('lunch'), "status" varchar not null default ('waiting'), "matched_transfer_id" integer, "created_at" datetime, "updated_at" datetime, foreign key("user_id") references "users"("id") on delete cascade on update no action, foreign key("matched_transfer_id") references "meal_transfers"("id") on delete set null);
CREATE INDEX "audit_logs_actor_idx" on "audit_logs" ("actor_id", "created_at");
CREATE INDEX "audit_logs_entity_idx" on "audit_logs" ("entity_type", "entity_id");
CREATE INDEX "cache_expiration_index" on "cache" ("expiration");
CREATE INDEX "cache_locks_expiration_index" on "cache_locks" ("expiration");
CREATE UNIQUE INDEX "departments_code_unique" on "departments" ("code");
CREATE INDEX "failed_jobs_connection_queue_failed_at_index" on "failed_jobs" ("connection", "queue", "failed_at");
CREATE UNIQUE INDEX "failed_jobs_uuid_unique" on "failed_jobs" ("uuid");
CREATE UNIQUE INDEX "feedbacks_meal_registration_id_unique" on "feedbacks" ("meal_registration_id");
CREATE INDEX "feedbacks_status_idx" on "feedbacks" ("status", "created_at");
CREATE INDEX "jobs_queue_index" on "jobs" ("queue");
CREATE UNIQUE INDEX "meal_checkins_meal_registration_id_unique" on "meal_checkins" ("meal_registration_id");
CREATE INDEX "meal_qr_tokens_meal_idx" on "meal_qr_tokens" ("meal_registration_id", "invalidated_at");
CREATE UNIQUE INDEX "meal_qr_tokens_token_unique" on "meal_qr_tokens" ("token");
CREATE INDEX "meal_reg_date_status_idx" on "meal_registrations" ("serve_date", "shift", "status");
CREATE INDEX "meal_reg_user_date_status_idx" on "meal_registrations" ("user_id", "serve_date", "shift", "status");
CREATE UNIQUE INDEX "meal_registrations_qr_token_unique" on "meal_registrations" ("qr_token");
CREATE UNIQUE INDEX "meal_transfers_received_registration_id_unique" on "meal_transfers" ("received_registration_id");
CREATE INDEX "meal_transfers_status_idx" on "meal_transfers" ("status", "type", "expires_at");
CREATE INDEX "menu_change_requests_status_idx" on "menu_change_requests" ("status", "created_at");
CREATE UNIQUE INDEX "menu_publications_date_shift_unique" on "menu_publications" ("serve_date", "shift");
CREATE UNIQUE INDEX "menus_serve_date_shift_unique" on "menus" ("serve_date", "shift");
CREATE INDEX "notifications_dedup_idx" on "notifications" ("user_id", "type", "ref_id");
CREATE INDEX "notifications_user_read_idx" on "notifications" ("user_id", "is_read", "created_at");
CREATE INDEX "otp_challenges_user_purpose_idx" on "otp_challenges" ("user_id", "purpose", "created_at");
CREATE UNIQUE INDEX "role_permissions_role_module_unique" on "role_permissions" ("role", "module");
CREATE UNIQUE INDEX "service_calendar_date_unique" on "service_calendar" ("date");
CREATE INDEX "sessions_last_activity_index" on "sessions" ("last_activity");
CREATE INDEX "sessions_user_id_index" on "sessions" ("user_id");
CREATE INDEX "system_setting_changes_key_idx" on "system_setting_changes" ("setting_key", "effective_from");
CREATE UNIQUE INDEX "system_settings_setting_key_unique" on "system_settings" ("setting_key");
CREATE UNIQUE INDEX "users_email_unique" on "users" ("email");
CREATE UNIQUE INDEX "users_employee_code_unique" on "users" ("employee_code");
CREATE INDEX "users_personal_email_index" on "users" ("personal_email");
CREATE INDEX "waitlists_fifo_idx" on "waitlists" ("serve_date", "shift", "status", "created_at");
CREATE UNIQUE INDEX "waitlists_matched_transfer_unique" on "waitlists" ("matched_transfer_id");

INSERT INTO migrations (id, migration, batch) VALUES (1, 'cpc1_schema_baseline', 1);

INSERT INTO role_permissions (role, module, can_view, can_create, can_edit, can_delete, can_export) VALUES
    ('admin', 'meals', 1, 1, 1, 1, 1),
    ('admin', 'menu', 1, 1, 1, 1, 1),
    ('admin', 'notices', 1, 1, 1, 1, 1),
    ('admin', 'reports', 1, 1, 1, 1, 1),
    ('admin', 'users', 1, 1, 1, 1, 1),
    ('employee', 'meals', 1, 1, 1, 1, 0),
    ('employee', 'menu', 1, 0, 0, 0, 0),
    ('employee', 'notices', 1, 0, 0, 0, 0),
    ('kitchen_staff', 'meals', 1, 0, 1, 0, 0),
    ('kitchen_staff', 'menu', 1, 1, 1, 1, 0),
    ('kitchen_staff', 'notices', 1, 0, 0, 0, 0),
    ('kitchen_staff', 'reports', 1, 0, 0, 0, 0);
