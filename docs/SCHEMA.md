# Database Schema Specification (`dating_app`)

- **Hệ quản trị:** MySQL 8.0+ / MariaDB 10.4+ (XAMPP / Laragon)
- **Storage Engine:** `InnoDB` (hỗ trợ Transaction & Foreign Key)
- **Charset / Collation:** `utf8mb4` / `utf8mb4_unicode_ci` (hỗ trợ đầy đủ tiếng Việt & Emoji 💬❤️)
- **File SQL khởi tạo:** [`database/init.sql`](../database/init.sql)

---

## Tổng quan quan hệ (ER Summary)

```text
users (1) ──────── (1) profiles
  │ (1)
  ├──── (N) user_photos
  ├──── (N) swipes (swiper_id -> users.id, target_id -> users.id)
  ├──── (N) matches (user_one_id -> users.id, user_two_id -> users.id) ──── (N) messages (match_id, sender_id)
  ├──── (N) blocks (blocker_id -> users.id, blocked_id -> users.id)
  └──── (N) reports (reporter_id -> users.id, reported_id -> users.id)
```

---

## Chi tiết các bảng

### 1. `users` — Tài khoản & xác thực
Lưu thông tin đăng nhập cốt lõi và trạng thái tài khoản.

| Cột | Kiểu dữ liệu | Ràng buộc / Mặc định | Mô tả |
|---|---|---|---|
| `id` | `INT UNSIGNED` | `PRIMARY KEY`, `AUTO_INCREMENT` | ID người dùng |
| `email` | `VARCHAR(255)` | `NOT NULL`, `UNIQUE` | Email đăng nhập |
| `password_hash` | `VARCHAR(255)` | `NOT NULL` | Mật khẩu băm (`password_hash` bcrypt/argon2) |
| `role` | `ENUM('user', 'admin')` | `NOT NULL DEFAULT 'user'` | Phân quyền |
| `is_active` | `TINYINT(1)` | `NOT NULL DEFAULT 1` | `1`: hoạt động, `0`: bị khóa/tạm ngưng |
| `last_active_at` | `TIMESTAMP` | `NULL DEFAULT NULL` | Thời điểm hoạt động gần nhất |
| `created_at` | `TIMESTAMP` | `NOT NULL DEFAULT CURRENT_TIMESTAMP` | Ngày tạo |
| `updated_at` | `TIMESTAMP` | `NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` | Ngày cập nhật |

---

### 2. `profiles` — Hồ sơ cá nhân & tiêu chí tìm kiếm
Quan hệ `1-1` với `users`. Tách riêng giúp query danh sách đăng nhập nhẹ và tối ưu filter Discovery.

| Cột | Kiểu dữ liệu | Ràng buộc / Mặc định | Mô tả |
|---|---|---|---|
| `id` | `INT UNSIGNED` | `PRIMARY KEY`, `AUTO_INCREMENT` | ID hồ sơ |
| `user_id` | `INT UNSIGNED` | `NOT NULL`, `UNIQUE`, `FK -> users(id) ON DELETE CASCADE` | Chủ sở hữu hồ sơ |
| `display_name` | `VARCHAR(100)` | `NOT NULL` | Tên hiển thị |
| `birth_date` | `DATE` | `NOT NULL` | Ngày sinh (dùng tính tuổi >= 18) |
| `gender` | `ENUM('male', 'female', 'non_binary', 'other')` | `NOT NULL` | Giới tính |
| `looking_for` | `ENUM('male', 'female', 'everyone')` | `NOT NULL DEFAULT 'everyone'` | Đối tượng muốn tìm |
| `bio` | `TEXT` | `NULL` | Giới thiệu bản thân |
| `interests` | `JSON` | `NULL` | Mảng sở thích dạng JSON (VD: `["Du lịch","Cà phê"]`) |
| `city` | `VARCHAR(100)` | `NOT NULL DEFAULT ''` | Thành phố / Khu vực sinh sống |
| `latitude` | `DECIMAL(10, 7)` | `NULL` | Vĩ độ (phục vụ tính khoảng cách) |
| `longitude` | `DECIMAL(10, 7)` | `NULL` | Kinh độ |
| `min_age_pref` | `TINYINT UNSIGNED` | `NOT NULL DEFAULT 18` | Tuổi tối thiểu mong muốn |
| `max_age_pref` | `TINYINT UNSIGNED` | `NOT NULL DEFAULT 45` | Tuổi tối đa mong muốn |
| `max_distance_km` | `SMALLINT UNSIGNED` | `NOT NULL DEFAULT 50` | Bán kính tìm kiếm (km) |
| `occupation` | `VARCHAR(120)` | `NULL` | Nghề nghiệp |
| `created_at` | `TIMESTAMP` | `NOT NULL DEFAULT CURRENT_TIMESTAMP` | Ngày tạo |
| `updated_at` | `TIMESTAMP` | `NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` | Ngày cập nhật |

**Index:**
- `idx_profiles_gender_city (gender, city)`
- `idx_profiles_birth_date (birth_date)`

---

### 3. `user_photos` — Ảnh hồ sơ (Cloudinary)
Lưu danh sách URL ảnh đã upload lên Cloudinary.

| Cột | Kiểu dữ liệu | Ràng buộc / Mặc định | Mô tả |
|---|---|---|---|
| `id` | `INT UNSIGNED` | `PRIMARY KEY`, `AUTO_INCREMENT` | ID ảnh |
| `user_id` | `INT UNSIGNED` | `NOT NULL`, `FK -> users(id) ON DELETE CASCADE` | Chủ sở hữu ảnh |
| `image_url` | `VARCHAR(500)` | `NOT NULL` | Secure URL từ Cloudinary |
| `cloudinary_public_id` | `VARCHAR(255)` | `NULL` | `public_id` trên Cloudinary để xóa/cập nhật |
| `is_primary` | `TINYINT(1)` | `NOT NULL DEFAULT 0` | `1`: ảnh đại diện chính |
| `sort_order` | `TINYINT UNSIGNED` | `NOT NULL DEFAULT 0` | Thứ tự hiển thị |
| `created_at` | `TIMESTAMP` | `NOT NULL DEFAULT CURRENT_TIMESTAMP` | Ngày upload |

**Index:**
- `idx_user_photos_user_order (user_id, is_primary, sort_order)`

---

### 4. `swipes` — Lịch sử quẹt (Like / Pass / Super Like)
Lưu từng thao tác của `swiper_id` đối với `target_id`.

| Cột | Kiểu dữ liệu | Ràng buộc / Mặc định | Mô tả |
|---|---|---|---|
| `id` | `INT UNSIGNED` | `PRIMARY KEY`, `AUTO_INCREMENT` | ID lượt swipe |
| `swiper_id` | `INT UNSIGNED` | `NOT NULL`, `FK -> users(id) ON DELETE CASCADE` | Người thực hiện |
| `target_id` | `INT UNSIGNED` | `NOT NULL`, `FK -> users(id) ON DELETE CASCADE` | Người được tương tác |
| `action` | `ENUM('like', 'pass', 'super_like')` | `NOT NULL` | Hành động quẹt |
| `created_at` | `TIMESTAMP` | `NOT NULL DEFAULT CURRENT_TIMESTAMP` | Thời điểm quẹt |

**Ràng buộc & Index:**
- `UNIQUE KEY uk_swipes_pair (swiper_id, target_id)` — Mỗi người chỉ swipe một người khác 1 lần (có thể upsert khi cần).
- `idx_swipes_target_action (target_id, action)` — Tăng tốc kiểm tra "người kia đã Like mình chưa".

---

### 5. `matches` — Cặp đôi đã tương hợp
Được tạo tự động trong transaction khi cả 2 user đều có `action IN ('like', 'super_like')` với nhau.

> **Quy ước chống trùng lặp cặp đôi:** Luôn lưu `user_one_id = LEAST(userA, userB)` và `user_two_id = GREATEST(userA, userB)`. Kết hợp `UNIQUE KEY uk_matches_pair (user_one_id, user_two_id)` đảm bảo cặp `(A, B)` không bao giờ tồn tại 2 bản ghi `(A, B)` và `(B, A)`.

| Cột | Kiểu dữ liệu | Ràng buộc / Mặc định | Mô tả |
|---|---|---|---|
| `id` | `INT UNSIGNED` | `PRIMARY KEY`, `AUTO_INCREMENT` | ID cuộc match |
| `user_one_id` | `INT UNSIGNED` | `NOT NULL`, `FK -> users(id) ON DELETE CASCADE` | ID nhỏ hơn trong cặp |
| `user_two_id` | `INT UNSIGNED` | `NOT NULL`, `FK -> users(id) ON DELETE CASCADE` | ID lớn hơn trong cặp |
| `status` | `ENUM('active', 'unmatched')` | `NOT NULL DEFAULT 'active'` | Trạng thái kết đôi |
| `matched_at` | `TIMESTAMP` | `NOT NULL DEFAULT CURRENT_TIMESTAMP` | Thời điểm match |

**Ràng buộc & Index:**
- `UNIQUE KEY uk_matches_pair (user_one_id, user_two_id)`
- `idx_matches_user_two (user_two_id, status)`

---

### 6. `messages` — Lịch sử tin nhắn
Lưu tin nhắn thuộc một `match_id` cụ thể.

| Cột | Kiểu dữ liệu | Ràng buộc / Mặc định | Mô tả |
|---|---|---|---|
| `id` | `INT UNSIGNED` | `PRIMARY KEY`, `AUTO_INCREMENT` | ID tin nhắn |
| `match_id` | `INT UNSIGNED` | `NOT NULL`, `FK -> matches(id) ON DELETE CASCADE` | Thuộc cặp match nào |
| `sender_id` | `INT UNSIGNED` | `NOT NULL`, `FK -> users(id) ON DELETE CASCADE` | Người gửi |
| `content` | `TEXT` | `NOT NULL` | Nội dung tin nhắn (hoặc URL ảnh) |
| `message_type` | `ENUM('text', 'image', 'icebreaker')` | `NOT NULL DEFAULT 'text'` | Loại tin nhắn |
| `is_read` | `TINYINT(1)` | `NOT NULL DEFAULT 0` | `0`: chưa đọc, `1`: đã đọc |
| `read_at` | `TIMESTAMP` | `NULL DEFAULT NULL` | Thời điểm đối phương đọc |
| `created_at` | `TIMESTAMP` | `NOT NULL DEFAULT CURRENT_TIMESTAMP` | Thời điểm gửi |

**Index:**
- `idx_messages_match_created (match_id, created_at)` — Phân trang lịch sử chat nhanh.

---

### 7. `blocks` — Chặn người dùng
Khi `A` chặn `B`, hệ thống ẩn `B` khỏi Discovery của `A` (và ngược lại), đồng thời không cho gửi tin nhắn giữa 2 người.

| Cột | Kiểu dữ liệu | Ràng buộc / Mặc định | Mô tả |
|---|---|---|---|
| `id` | `INT UNSIGNED` | `PRIMARY KEY`, `AUTO_INCREMENT` | ID bản ghi chặn |
| `blocker_id` | `INT UNSIGNED` | `NOT NULL`, `FK -> users(id) ON DELETE CASCADE` | Người chặn |
| `blocked_id` | `INT UNSIGNED` | `NOT NULL`, `FK -> users(id) ON DELETE CASCADE` | Người bị chặn |
| `reason` | `VARCHAR(255)` | `NULL` | Lý do ngắn gọn |
| `created_at` | `TIMESTAMP` | `NOT NULL DEFAULT CURRENT_TIMESTAMP` | Thời điểm chặn |

**Ràng buộc:**
- `UNIQUE KEY uk_blocks_pair (blocker_id, blocked_id)`

---

### 8. `reports` — Tố cáo vi phạm
Lưu các báo cáo vi phạm để Admin/Moderator xem xét xử lý.

| Cột | Kiểu dữ liệu | Ràng buộc / Mặc định | Mô tả |
|---|---|---|---|
| `id` | `INT UNSIGNED` | `PRIMARY KEY`, `AUTO_INCREMENT` | ID tố cáo |
| `reporter_id` | `INT UNSIGNED` | `NOT NULL`, `FK -> users(id) ON DELETE CASCADE` | Người tố cáo |
| `reported_id` | `INT UNSIGNED` | `NOT NULL`, `FK -> users(id) ON DELETE CASCADE` | Người bị tố cáo |
| `reason` | `ENUM('spam', 'harassment', 'fake_profile', 'inappropriate_content', 'other')` | `NOT NULL` | Nhóm lý do |
| `description` | `TEXT` | `NULL` | Mô tả chi tiết |
| `status` | `ENUM('pending', 'reviewed', 'resolved', 'dismissed')` | `NOT NULL DEFAULT 'pending'` | Trạng thái xử lý |
| `created_at` | `TIMESTAMP` | `NOT NULL DEFAULT CURRENT_TIMESTAMP` | Ngày tạo |
| `updated_at` | `TIMESTAMP` | `NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` | Ngày cập nhật |

**Index:**
- `idx_reports_status (status, created_at)`
