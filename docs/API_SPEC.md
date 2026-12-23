# API & WebSocket Specification

- **REST Base URL:** `http://localhost:8000/api/v1`
- **WebSocket URL:** `ws://localhost:8080?token=<JWT_TOKEN>`
- **Content-Type:** `application/json; charset=utf-8` (trừ upload ảnh dùng `multipart/form-data`)
- **Authentication:** Header `Authorization: Bearer <JWT_TOKEN>`

---

## 1. Quy ước Response & Mã lỗi thống nhất

### Response thành công
```json
{
  "success": true,
  "message": "Đăng nhập thành công",
  "data": {}
}
```

### Response lỗi
```json
{
  "success": false,
  "error": {
    "code": "VALIDATION_ERROR",
    "message": "Dữ liệu đầu vào không hợp lệ",
    "details": {
      "email": "Email không đúng định dạng"
    }
  }
}
```

### Bảng mã lỗi chuẩn

| HTTP Status | `error.code` | Ý nghĩa |
|---|---|---|
| `400` | `BAD_REQUEST` | Request sai cú pháp hoặc thiếu tham số bắt buộc |
| `401` | `UNAUTHORIZED` | Thiếu JWT, JWT hết hạn hoặc không hợp lệ, sai email/mật khẩu |
| `403` | `FORBIDDEN` | Không có quyền truy cập tài nguyên (hoặc đã bị chặn/khóa tài khoản) |
| `404` | `NOT_FOUND` | Không tìm thấy tài nguyên |
| `405` | `METHOD_NOT_ALLOWED` | Đường dẫn tồn tại nhưng sai phương thức HTTP (kèm header `Allow`) |
| `409` | `CONFLICT` | Trùng dữ liệu (ví dụ: email đã tồn tại, đã chặn người này) |
| `422` | `VALIDATION_ERROR` | Lỗi kiểm tra dữ liệu (`details` chứa từng field lỗi) |
| `500` | `INTERNAL_SERVER_ERROR` | Lỗi hệ thống nội bộ |
| `501` | `NOT_IMPLEMENTED` | Route đã đăng ký sẵn nhưng thành viên phụ trách chưa hoàn thiện logic |

---

## 2. REST API Endpoints

### A. System Health

#### `GET /health`
Kiểm tra kết nối API và Database.
- **Auth:** Không
- **Response `200`:**
```json
{
  "success": true,
  "message": "API is running",
  "data": {
    "status": "ok",
    "database": "connected",
    "timestamp": "2026-12-16T11:30:00+07:00"
  }
}
```

---

### B. Auth & Account

#### `POST /auth/register`
Đăng ký tài khoản mới và tự động tạo bản ghi `profiles` ban đầu trong cùng 1 transaction.
- **Auth:** Không
- **Request Body:**
```json
{
  "email": "anh.tran@example.com",
  "password": "Password@123",
  "display_name": "Trần Tuấn Anh",
  "birth_date": "1999-05-14",
  "gender": "male",
  "looking_for": "female",
  "city": "TP. Hồ Chí Minh"
}
```
> **Validation:** `email` hợp lệ & chưa tồn tại; `password` >= 8 ký tự; `birth_date` định dạng `YYYY-MM-DD` và đủ >= 18 tuổi; `gender` thuộc `male | female | non_binary | other`; `looking_for` (tùy chọn, mặc định `everyone`) thuộc `male | female | everyone`.

- **Response `201`:**
```json
{
  "success": true,
  "message": "Đăng ký tài khoản thành công",
  "data": {
    "token": "eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9...",
    "token_type": "Bearer",
    "expires_in": 86400,
    "user": {
      "id": 11,
      "email": "anh.tran@example.com",
      "role": "user",
      "is_active": true,
      "profile": {
        "display_name": "Trần Tuấn Anh",
        "birth_date": "1999-05-14",
        "age": 27,
        "gender": "male",
        "looking_for": "female",
        "bio": null,
        "interests": [],
        "city": "TP. Hồ Chí Minh",
        "occupation": null,
        "min_age_pref": 18,
        "max_age_pref": 45,
        "max_distance_km": 50
      },
      "photos": []
    }
  }
}
```

#### `POST /auth/login`
Đăng nhập bằng email và mật khẩu.
- **Auth:** Không
- **Request Body:**
```json
{
  "email": "minh.nguyen@example.com",
  "password": "Password@123"
}
```
- **Response `200`:** Trả về cấu trúc giống `POST /auth/register` (`token`, `token_type`, `expires_in`, `user`).
- **Response `401`:** Sai email/mật khẩu (`UNAUTHORIZED`).

#### `GET /auth/me`
Lấy thông tin người dùng hiện tại đang đăng nhập.
- **Auth:** Bearer JWT
- **Response `200`:**
```json
{
  "success": true,
  "message": "Lấy thông tin người dùng thành công",
  "data": {
    "user": {
      "id": 1,
      "email": "minh.nguyen@example.com",
      "role": "user",
      "is_active": true,
      "profile": { ... },
      "photos": [
        {
          "id": 1,
          "image_url": "https://images.unsplash.com/...",
          "is_primary": true,
          "sort_order": 0
        }
      ]
    }
  }
}
```

---

### C. Profile & Photos (Cloudinary)

#### `GET /profiles/me`
Lấy hồ sơ cá nhân đầy đủ của chính mình (cấu trúc `data.user` gồm `profile` và `photos` giống `GET /auth/me`).
- **Auth:** Bearer JWT

#### `PUT /profiles/me`
Cập nhật thông tin hồ sơ cá nhân & tiêu chí tìm kiếm.
- **Auth:** Bearer JWT
- **Request Body:**
```json
{
  "display_name": "Nguyễn Hoàng Minh",
  "bio": "Thích chạy bộ buổi sáng, cà phê sữa đá và du lịch Đà Lạt.",
  "occupation": "Software Engineer",
  "city": "TP. Hồ Chí Minh",
  "looking_for": "female",
  "interests": ["Chạy bộ", "Cà phê", "Du lịch", "Nhiếp ảnh"],
  "min_age_pref": 21,
  "max_age_pref": 30,
  "max_distance_km": 30
}
```
- **Response `200`:** Trả về `data.user` (gồm `profile` và `photos`) đã cập nhật.

#### `GET /profiles/{userId}`
Xem chi tiết hồ sơ của một người dùng khác (bị chặn sẽ trả `403 FORBIDDEN`).
- **Auth:** Bearer JWT

#### `POST /photos`
Upload ảnh hồ sơ lên Cloudinary và lưu URL vào bảng `user_photos`.
- **Auth:** Bearer JWT
- **Content-Type:** `multipart/form-data`
- **Form Fields:**
  - `photo`: File ảnh (`jpg`, `jpeg`, `png`, `webp`, tối đa 5MB)
  - `is_primary`: `0` hoặc `1` (tùy chọn)
- **Response `201`:**
```json
{
  "success": true,
  "message": "Tải ảnh lên thành công",
  "data": {
    "photo": {
      "id": 25,
      "user_id": 1,
      "image_url": "https://res.cloudinary.com/<cloud>/image/upload/v123/dating_app/abc.jpg",
      "cloudinary_public_id": "dating_app/abc",
      "is_primary": true,
      "sort_order": 0
    }
  }
}
```

#### `PATCH /photos/{photoId}/primary`
Đặt một ảnh làm ảnh đại diện chính (`is_primary = 1`).
- **Auth:** Bearer JWT

#### `DELETE /photos/{photoId}`
Xóa ảnh khỏi DB và gọi Cloudinary API để xóa ảnh trên cloud.
- **Auth:** Bearer JWT

---

### D. Discovery & Matching

#### `GET /discovery`
Lấy danh sách hồ sơ gợi ý phù hợp với bộ lọc (tự động loại trừ chính mình, người đã swipe, người đã block hoặc bị block).
- **Auth:** Bearer JWT
- **Query Params:**
  - `min_age` (int, optional, default theo `profiles.min_age_pref`)
  - `max_age` (int, optional, default theo `profiles.max_age_pref`)
  - `gender` (`male | female | non_binary | other | all`, optional)
  - `city` (string, optional)
  - `limit` (int, optional, default `20`, max `50`)
- **Response `200`:**
```json
{
  "success": true,
  "message": "Lấy danh sách gợi ý thành công",
  "data": {
    "candidates": [
      {
        "user_id": 2,
        "display_name": "Lê Thảo Vy",
        "age": 24,
        "gender": "female",
        "city": "TP. Hồ Chí Minh",
        "occupation": "UI/UX Designer",
        "bio": "Mê vẽ tranh, nuôi mèo và nghe nhạc indie.",
        "interests": ["Thiết kế", "Mèo", "Nhạc Indie", "Trà sữa"],
        "photos": [
          {
            "id": 2,
            "image_url": "https://...",
            "is_primary": true
          }
        ]
      }
    ]
  }
}
```

#### `POST /swipes`
Thực hiện quẹt phải (`like` / `super_like`) hoặc quẹt trái (`pass`). Nếu đối phương đã `like` hoặc `super_like` trước đó, hệ thống tự động tạo bản ghi trong `matches`.
- **Auth:** Bearer JWT
- **Request Body:**
```json
{
  "target_id": 2,
  "action": "like"
}
```
- **Response `200`:**
```json
{
  "success": true,
  "message": "Chúc mừng! Bạn đã có một Match mới",
  "data": {
    "swipe": {
      "swiper_id": 1,
      "target_id": 2,
      "action": "like"
    },
    "matched": true,
    "match": {
      "id": 5,
      "matched_at": "2026-12-16T11:40:00+07:00",
      "partner": {
        "user_id": 2,
        "display_name": "Lê Thảo Vy",
        "avatar_url": "https://..."
      }
    }
  }
}
```

#### `GET /matches`
Lấy danh sách các cặp đã match kèm tin nhắn cuối cùng và số tin chưa đọc.
- **Auth:** Bearer JWT
- **Response `200`:**
```json
{
  "success": true,
  "message": "Lấy danh sách match thành công",
  "data": {
    "matches": [
      {
        "match_id": 1,
        "matched_at": "2026-12-15T20:10:00+07:00",
        "unread_count": 2,
        "partner": {
          "user_id": 2,
          "display_name": "Lê Thảo Vy",
          "avatar_url": "https://...",
          "last_active_at": "2026-12-16T11:00:00+07:00"
        },
        "last_message": {
          "id": 12,
          "sender_id": 2,
          "content": "Cuối tuần này bạn rảnh không?",
          "message_type": "text",
          "created_at": "2026-12-16T10:55:00+07:00"
        }
      }
    ]
  }
}
```

#### `DELETE /matches/{matchId}`
Hủy kết đôi (`status = 'unmatched'`).
- **Auth:** Bearer JWT

---

### E. Chat History (REST)

#### `GET /matches/{matchId}/messages`
Lấy lịch sử tin nhắn của một cuộc match (hỗ trợ cursor pagination theo `before_id`).
- **Auth:** Bearer JWT
- **Query Params:** `limit` (default `50`), `before_id` (optional)
- **Response `200`:**
```json
{
  "success": true,
  "message": "Lấy lịch sử tin nhắn thành công",
  "data": {
    "match_id": 1,
    "messages": [
      {
        "id": 10,
        "match_id": 1,
        "sender_id": 1,
        "content": "Chào Vy, rất vui được match với bạn!",
        "message_type": "text",
        "is_read": true,
        "read_at": "2026-12-16T10:02:00+07:00",
        "created_at": "2026-12-16T10:00:00+07:00"
      }
    ]
  }
}
```

#### `POST /matches/{matchId}/messages`
Gửi tin nhắn qua REST (fallback khi WebSocket không khả dụng hoặc gửi tin nhắn ảnh).
- **Auth:** Bearer JWT
- **Request Body:**
```json
{
  "content": "Chào bạn!",
  "message_type": "text"
}
```

#### `PATCH /matches/{matchId}/messages/read`
Đánh dấu toàn bộ tin nhắn đối phương gửi trong `matchId` là đã đọc.
- **Auth:** Bearer JWT

---

### F. Safety (Block & Report)

#### `GET /blocks`
Danh sách người dùng mà bạn đã chặn.
- **Auth:** Bearer JWT

#### `POST /blocks`
Chặn một người dùng (đồng thời chuyển match giữa 2 người thành `unmatched` nếu có).
- **Auth:** Bearer JWT
- **Request Body:**
```json
{
  "blocked_id": 7,
  "reason": "Gửi tin nhắn làm phiền"
}
```

#### `DELETE /blocks/{blockedId}`
Bỏ chặn một người dùng.
- **Auth:** Bearer JWT

#### `POST /reports`
Tố cáo một người dùng vi phạm.
- **Auth:** Bearer JWT
- **Request Body:**
```json
{
  "reported_id": 7,
  "reason": "fake_profile",
  "description": "Sử dụng ảnh giả mạo người nổi tiếng."
}
```
> `reason` thuộc: `spam | harassment | fake_profile | inappropriate_content | other`.

---

### G. Admin Moderation (Chỉ `role = 'admin'`)

#### `GET /admin/reports`
Lấy danh sách tố cáo vi phạm (hỗ trợ lọc query `?status=pending|reviewed|resolved|dismissed`).
- **Auth:** Bearer JWT (`role === 'admin'`, nếu không sẽ trả `403 FORBIDDEN`)

#### `PATCH /admin/reports/{reportId}`
Cập nhật trạng thái xử lý tố cáo và tùy chọn khóa tài khoản vi phạm (`users.is_active = 0`).
- **Auth:** Bearer JWT (`role === 'admin'`)
- **Request Body:**
```json
{
  "status": "resolved",
  "lock_user": true
}
```

---

## 3. WebSocket Protocol (`cboden/ratchet`)

### Kết nối & Xác thực
Client kết nối tới:
```text
ws://localhost:8080?token=<JWT_TOKEN>
```
Server giải mã `token` khi `onOpen`. Nếu token thiếu hoặc không hợp lệ, server gửi sự kiện `error` và đóng kết nối (`close(4001)`).

### Format chung mọi thông điệp WebSocket
```json
{
  "event": "<event_name>",
  "payload": {}
}
```

### Sự kiện Client → Server

| Event | Payload mẫu | Mô tả |
|---|---|---|
| `chat:send` | `{"match_id": 1, "content": "Hello!", "message_type": "text", "client_temp_id": "tmp_123"}` | Gửi tin nhắn mới; Server kiểm tra quyền thuộc `match_id`, lưu MySQL rồi phát tới 2 phía |
| `chat:typing` | `{"match_id": 1, "is_typing": true}` | Thông báo trạng thái đang gõ phím |
| `chat:read` | `{"match_id": 1}` | Đánh dấu đã đọc các tin nhắn trong match |
| `ping` | `{}` | Giữ kết nối (heartbeat) |

### Sự kiện Server → Client

| Event | Payload mẫu | Mô tả |
|---|---|---|
| `auth:connected` | `{"user_id": 1, "connected_at": "2026-12-16T11:30:00+07:00"}` | Xác nhận kết nối WebSocket thành công |
| `chat:message` | `{"id": 15, "match_id": 1, "sender_id": 1, "content": "Hello!", "message_type": "text", "is_read": false, "created_at": "2026-12-16T11:31:00+07:00", "client_temp_id": "tmp_123"}` | Tin nhắn đã được lưu vào MySQL và đẩy real-time tới cả người gửi & người nhận |
| `chat:typing` | `{"match_id": 1, "user_id": 2, "is_typing": true}` | Đối phương đang nhập |
| `chat:read_receipt` | `{"match_id": 1, "reader_id": 2, "read_at": "2026-12-16T11:32:00+07:00"}` | Đối phương đã đọc tin nhắn |
| `error` | `{"code": "FORBIDDEN", "message": "Bạn không thuộc cuộc trò chuyện này"}` | Lỗi xử lý sự kiện WebSocket |
| `pong` | `{"timestamp": 1765859460}` | Phản hồi heartbeat |
