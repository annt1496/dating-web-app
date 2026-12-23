# Kế hoạch triển khai & Phân công nhiệm vụ (`dating-web-app` — 6 Thành viên / 4 Tuần)

> **Bản chuẩn duy nhất của nhóm.** Tài liệu này đã hợp nhất kết quả kiểm toán kiến trúc & mã nguồn thực tế trong `D:\BTL_LTWeb\dating-web-app`. Mọi thành viên tuân thủ đúng **phạm vi file sở hữu** và **API Contract trong [`docs/API_SPEC.md`](./API_SPEC.md)** bên dưới để code song song không xung đột Git.

---

## 1. Hiện trạng nền tảng chung (ĐÃ HOÀN THIỆN & SẠCH LỖI)

Nhóm trưởng đã rà soát và gia cố sẵn toàn bộ hạ tầng cốt lõi — các thành viên clone về **không cần sửa lại** phần này:

- **Database (`database/init.sql`):** 8 bảng chuẩn `InnoDB` + `utf8mb4_unicode_ci` (`users`, `profiles`, `user_photos`, `swipes`, `matches`, `messages`, `blocks`, `reports`), quy ước chống trùng match `user_one_id < user_two_id`, kèm **12 tài khoản mẫu tiếng Việt** (mật khẩu `Password@123`).
- **Backend Core & Auth (`backend/`):**
  - `Config/Env.php` (ép múi giờ `APP_TIMEZONE=Asia/Ho_Chi_Minh`), `Config/Database.php` (PDO chuẩn + `reconnectIfGone()` chống lỗi `MySQL server has gone away` trên WebSocket CLI), `Config/CloudinaryConfig.php`.
  - `Utils/Router.php` (phân biệt `404 NOT_FOUND` và `405 METHOD_NOT_ALLOWED`), `Utils/Response.php`, `Utils/ApiException.php` (hỗ trợ `501 NOT_IMPLEMENTED` cho endpoint chưa code), `Utils/Request.php`, `Utils/DateFormatter.php`, `Utils/UserFormatter.php`.
  - `Middleware/CorsMiddleware.php` (đủ `GET, POST, PUT, PATCH, DELETE, OPTIONS`), `Middleware/AuthMiddleware.php` (JWT HS256 + `requireAdmin()`).
  - `AuthController` + `AuthService` + `JwtService` + `UserRepository`: `POST /auth/register`, `POST /auth/login`, `GET /auth/me` chạy thật với MySQL.
  - `HealthController` (`GET /health` ẩn chi tiết lỗi khi `APP_DEBUG=false`).
  - `MatchRepository::getMatchesForUser()` đã chuẩn hóa đúng format `API_SPEC.md` (trả `partner`, `last_message`, `unread_count`) và `MessageRepository` chuẩn hóa kiểu `int`/`bool`/ISO 8601.
  - `public/index.php` **đã đăng ký sẵn 100% route** cho cả 6 thành viên.
- **WebSocket Skeleton (`backend/WebSocket/`):** `server.php` và `ChatServer.php` đã xác thực JWT `?token=...`, gọi `Database::reconnectIfGone()` trước mỗi event, và xử lý sẵn khung `chat:send`, `chat:typing`, `chat:read`, `ping/pong`.
- **Frontend Core (`frontend/src/`):**
  - `services/api.js`: **đã khai báo đủ mọi hàm gọi API**, sửa lỗi `FormData` upload ảnh (để trình duyệt tự sinh `boundary`), và phát sự kiện `auth:unauthorized` khi gặp `401`.
  - `context/AuthContext.jsx`: tự động đồng bộ đăng xuất khi nhận `401`, cung cấp `isAdmin`, `setUser`, `refreshUser`.
  - `hooks/useWebSocket.js`: hỗ trợ heartbeat `ping` mỗi 25s, tự reconnect, dừng reconnect khi token sai (`4001`).
  - `App.jsx` & `Navbar.jsx`: đã cấu hình đủ route (`/`, `/discover`, `/chat`, `/profile`, `/blocked`, `/admin/reports`) kèm trang giữ chỗ `ComingSoon` và menu responsive.

---

## 2. Đánh giá khối lượng & Thời gian đề xuất: **4 Tuần**

| Phân hệ còn lại | Việc cần làm thêm từ nền tảng hiện tại | Độ khó |
|---|---|---|
| **Profile & Cloudinary** | Bổ sung `GET /profiles/{userId}`, `PATCH /photos/{photoId}/primary`, `DELETE /photos/{photoId}` (xóa cả Cloudinary); giao diện sửa hồ sơ, tag sở thích, quản lý tối đa 6 ảnh. | Trung bình |
| **Discovery & Matching** | Viết SQL lọc ứng viên (`GET /discovery`: loại bản thân, đã swipe, đã block 2 chiều; lọc tuổi/giới tính/city/Haversine), transaction `POST /swipes` tạo match, `DELETE /matches/{matchId}`, cùng giao diện quẹt thẻ & popup Match. | Cao |
| **Real-time Chat** | Chặn gửi tin khi đã block trong `ChatServer.php`, bổ sung `POST /matches/{matchId}/messages` (fallback/ảnh), log WS; giao diện phòng chat 2 cột, tải tin cũ `before_id`, typing & đã xem. | Cao |
| **Safety & Admin** | Hiện thực `GET/POST/DELETE /blocks` (tự `unmatched`), `POST /reports`, `GET/PATCH /admin/reports`; Modal Chặn/Tố cáo dùng chung, trang Đã chặn, trang Admin duyệt tố cáo. | Trung bình |

---

## 3. Bảng phân công chuẩn cho 6 thành viên (File Ownership)

> **Quy tắc chống xung đột Git:**
> 1. Các file dùng chung (`backend/public/index.php`, `frontend/src/App.jsx`, `frontend/src/services/api.js`, `database/init.sql`, `docs/API_SPEC.md`) do **TV1 (Nhóm trưởng)** giữ cổng và đã được khai báo sẵn đầy đủ.
> 2. Mỗi thành viên chỉ tạo mới và chỉnh sửa trong danh sách file được giao bên dưới, đẩy code lên nhánh riêng rồi tạo Pull Request vào `develop`.

| Thành viên | Vai trò & Phân hệ | File sở hữu ở `backend/` | File sở hữu ở `frontend/src/` | Nhánh Git |
|---|---|---|---|---|
| **TV1 (Nhóm trưởng)** | **Core Gatekeeper, Safety Backend & Admin Moderation** | - `Controllers/SafetyController.php`<br>- `Services/SafetyService.php` *(mới)*<br>- `Repositories/SafetyRepository.php` *(mới)*<br>- `Controllers/AdminController.php`<br>- *Gatekeeper:* `public/index.php`, `AuthService.php` | - `pages/AdminReportsPage.jsx`<br>- `components/Navbar.jsx`<br>- `components/Toast.jsx` *(mới)*<br>- *Gatekeeper:* `App.jsx`, `services/api.js` | `feat/core-safety-admin` |
| **TV2** | **Profile & Cloudinary Media (Full-stack)** | - `Controllers/ProfileController.php`<br>- `Services/ProfileService.php` *(mới)*<br>- `Services/CloudinaryService.php`<br>- `Repositories/ProfileRepository.php` | - `pages/ProfilePage.jsx`<br>- `components/profile/ProfileForm.jsx` *(mới)*<br>- `components/profile/PhotoGalleryManager.jsx` *(mới)*<br>- `components/profile/InterestsSelector.jsx` *(mới)* | `feat/profile-cloudinary` |
| **TV3** | **Discovery & Matching Engine (Backend)** | - `Controllers/DiscoveryController.php`<br>- `Services/DiscoveryService.php` *(mới)*<br>- `Repositories/DiscoveryRepository.php` *(mới)*<br>- `Repositories/MatchRepository.php` | *(Không sửa FE; khớp JSON với TV4 qua `API_SPEC.md`)* | `feat/discovery-matching-be` |
| **TV4** | **Discovery & Swipe UI (Frontend)** | *(Không sửa BE)* | - `pages/DiscoveryPage.jsx`<br>- `components/discovery/SwipeCard.jsx` *(mới)*<br>- `components/discovery/FilterPanel.jsx` *(mới)*<br>- `components/discovery/MatchCelebrationModal.jsx` *(mới)*<br>- `components/discovery/UserProfileModal.jsx` *(mới)* | `feat/discovery-ui` |
| **TV5** | **Real-time Chat REST & WebSocket (Backend)** | - `Controllers/ChatController.php`<br>- `Services/ChatService.php` *(mới)*<br>- `Repositories/MessageRepository.php`<br>- `WebSocket/ChatServer.php`<br>- `WebSocket/server.php` | *(Không sửa FE; khớp event WS với TV6)* | `feat/chat-websocket-be` |
| **TV6** | **Real-time Chat UI & Safety UI (Frontend)** | *(Không sửa BE)* | - `hooks/useWebSocket.js`<br>- `pages/ChatPage.jsx`<br>- `components/chat/MatchListSidebar.jsx` *(mới)*<br>- `components/chat/ChatWindow.jsx` *(mới)*<br>- `components/chat/MessageBubble.jsx` *(mới)*<br>- `components/safety/ReportBlockModal.jsx` *(mới)*<br>- `pages/BlockedUsersPage.jsx` | `feat/chat-safety-ui` |

---

## 4. Lộ trình 4 tuần & Checklist nghiệm thu

### TUẦN 1: Hoàn thiện Backend API & Khung UI tĩnh
*Mục tiêu: Toàn bộ endpoint trả dữ liệu thật từ MySQL (test qua Postman); FE dựng xong giao diện các màn hình.*

#### TV1 — Nhóm trưởng (`feat/core-safety-admin`)
- [ ] Tạo nhánh `develop` từ `main` và phân quyền tạo Pull Request cho 5 thành viên.
- [ ] Tạo `SafetyRepository.php` & `SafetyService.php`, hoàn thiện `SafetyController.php`:
  - [ ] `POST /blocks`: Không cho tự chặn chính mình, insert `blocks`, tự cập nhật `matches.status = 'unmatched'` trong 1 PDO transaction.
  - [ ] `GET /blocks`: Danh sách người đã chặn kèm tên hiển thị và ảnh đại diện.
  - [ ] `DELETE /blocks/{blockedId}`: Bỏ chặn.
  - [ ] `POST /reports`: Validate `reason` (`spam | harassment | fake_profile | inappropriate_content | other`) và lưu vào `reports`.
- [ ] Tạo `components/Toast.jsx` (thông báo thành công/lỗi dùng chung cho cả app).

#### TV2 — Profile & Cloudinary (`feat/profile-cloudinary`)
- [ ] Tạo tài khoản Cloudinary cho nhóm và chia sẻ `CLOUDINARY_URL` mẫu vào nhóm chat để mọi người điền vào `.env`.
- [ ] Tách nghiệp vụ validation từ `ProfileController` sang `Services/ProfileService.php`.
- [ ] Hoàn thiện 3 endpoint còn thiếu trong `ProfileRepository` & `ProfileController`:
  - [ ] `GET /profiles/{userId}`: Lấy hồ sơ công khai kèm ảnh (trả `403 FORBIDDEN` nếu 2 người đã block nhau).
  - [ ] `PATCH /photos/{photoId}/primary`: Kiểm tra đúng chủ sở hữu rồi chuyển `is_primary = 1` trong transaction.
  - [ ] `DELETE /photos/{photoId}`: Xóa ảnh trong MySQL, gọi `CloudinaryService::deleteImage()`, và nếu xóa ảnh chính thì tự đặt ảnh tiếp theo làm ảnh chính.

#### TV3 — Discovery & Matching Backend (`feat/discovery-matching-be`)
- [ ] Tạo `Repositories/DiscoveryRepository.php` & `Services/DiscoveryService.php`.
- [ ] Hoàn thiện `GET /discovery`:
  - [ ] Loại trừ chính mình, user `is_active = 0`, user đã nằm trong `swipes` của mình, và user có quan hệ `blocks` 2 chiều.
  - [ ] Lọc theo `min_age`, `max_age`, `gender`, `city`, `limit` (mặc định 20, tối đa 50); gộp danh sách `photos` bằng 1 truy vấn `IN (...)` tránh N+1.
- [ ] Hoàn thiện `POST /swipes`:
  - [ ] Validate `target_id != current_user_id`, kiểm tra không bị block.
  - [ ] Trong transaction: upsert `swipes` (`like | pass | super_like`); nếu `like`/`super_like` và đối phương cũng đã thích mình → tạo `matches` với `LEAST(a, b)`, `GREATEST(a, b)`.
  - [ ] Trả `{ swipe, matched, match }` đúng `docs/API_SPEC.md`.

#### TV4 — Discovery Frontend (`feat/discovery-ui`)
- [ ] Dựng giao diện `pages/DiscoveryPage.jsx` responsive Desktop + Mobile.
- [ ] Dựng `components/discovery/SwipeCard.jsx`: slider chuyển nhiều ảnh, tên, tuổi, nghề nghiệp, thành phố, bio, tag sở thích, 3 nút **Pass / Super Like / Like**.
- [ ] Dựng `components/discovery/FilterPanel.jsx`: lọc khoảng tuổi, giới tính, thành phố.

#### TV5 — Chat & WebSocket Backend (`feat/chat-websocket-be`)
- [ ] Tạo `Services/ChatService.php`, hoàn thiện `POST /matches/{matchId}/messages` (hỗ trợ gửi văn bản và upload/gửi ảnh `message_type = 'image'`).
- [ ] Nâng cấp `WebSocket/ChatServer.php`:
  - [ ] Kiểm tra quan hệ `blocks` 2 chiều trước khi cho `chat:send` (trả event `error` mã `FORBIDDEN`).
  - [ ] Cập nhật `users.last_active_at` khi user kết nối/gửi tin.
  - [ ] Ghi log lỗi/kết nối vào `backend/storage/logs/ws.log`.

#### TV6 — Chat & Safety Frontend (`feat/chat-safety-ui`)
- [ ] Dựng giao diện 2 cột `pages/ChatPage.jsx` (Mobile tự chuyển giữa danh sách Match và khung Chat).
- [ ] Dựng `components/chat/MatchListSidebar.jsx` (avatar, tên, `last_message`, badge `unread_count`).
- [ ] Dựng `components/chat/ChatWindow.jsx` & `MessageBubble.jsx` (tin trái/phải, thời gian, trạng thái "Đang nhập...", "Đã xem").

**DoD Tuần 1:** Toàn bộ PHP pass `php -l`; Postman test xanh các API của TV1, TV2, TV3, TV5 khớp `API_SPEC.md`; UI khung của TV4, TV6 chạy không lỗi console.

---

### TUẦN 2: Kết nối Frontend – Backend cho từng phân hệ
*Mục tiêu: Thao tác được từng tính năng end-to-end với dữ liệu thật trên trình duyệt.*

- [ ] **TV1:** Review & merge PR Tuần 1 vào `develop`; hoàn thiện `AdminController.php` (`GET /admin/reports`, `PATCH /admin/reports/{reportId}` có tùy chọn khóa `users.is_active = 0`).
- [ ] **TV2:** Hoàn thiện `ProfilePage.jsx`, `ProfileForm.jsx`, `InterestsSelector.jsx`, `PhotoGalleryManager.jsx` kết nối đầy đủ `GET/PUT /profiles/me`, `POST /photos` (hiển thị tiến độ upload), `PATCH /photos/{id}/primary`, `DELETE /photos/{id}` và gọi `refreshUser()` trong `AuthContext`.
- [ ] **TV3:** Hoàn thiện `DELETE /matches/{matchId}` (`status = 'unmatched'`); thêm tính điểm gợi ý ưu tiên cùng thành phố/trùng sở thích (và lọc khoảng cách Haversine nếu có tọa độ).
- [ ] **TV4:** Nối `DiscoveryPage.jsx` với `GET /discovery` & `POST /swipes`; làm `MatchCelebrationModal.jsx` (khi `matched === true`, có nút **"Nhắn tin ngay"** → `/chat?matchId=...`) và `UserProfileModal.jsx` (nối `GET /profiles/{userId}`).
- [ ] **TV5:** Kiểm thử kỹ phân trang ngược `before_id` của `GET /matches/{matchId}/messages`, gửi ảnh trong chat và đồng bộ đọc tin giữa nhiều tab mở cùng lúc.
- [ ] **TV6:** Nối `ChatPage.jsx` với `chatApi` + `useWebSocket`: gửi/nhận tin real-time (optimistic UI bằng `client_temp_id`), debounce `chat:typing` (1.5s), tự gửi `chat:read` khi mở phòng, nút tải tin cũ theo `before_id`.

**DoD Tuần 2:** Upload/xóa ảnh Cloudinary thật chạy tốt; User 1 quẹt Like User 12 (`my.huynh@example.com` đã có one-way like trong `init.sql`) bật đúng popup Match; 2 trình duyệt đăng nhập User 1 & User 2 nhắn tin real-time thấy typing và đã xem tức thì.

---

### TUẦN 3: Tích hợp liên module (Safety, Unmatch, Admin) & Nâng cấp
*Mục tiêu: Toàn bộ luồng ghép liền mạch, chặn/tố cáo/hủy kết đôi tác động đúng trên mọi màn hình.*

- [ ] **TV1:** Hoàn thiện `pages/AdminReportsPage.jsx` (duyệt tố cáo, khóa user vi phạm); bổ sung 1 tài khoản admin mẫu vào `database/init.sql` (nếu cần demo nhanh); điều phối tích hợp nhánh `develop`.
- [ ] **TV2:** Đồng bộ hiển thị ảnh đại diện (`is_primary`) ở mọi trang, thêm gợi ý nhắc user mới đăng ký tải ít nhất 1 ảnh trước khi quẹt thẻ.
- [ ] **TV3:** Kiểm tra lại toàn bộ query `GET /discovery` và `GET /matches` khi có Block/Unmatch/Khóa tài khoản (`is_active = 0`); kiểm tra index bằng `EXPLAIN`.
- [ ] **TV4:** Gắn `ReportBlockModal` (của TV6) vào `SwipeCard` và `UserProfileModal`; chặn xong lập tức loại thẻ đó khỏi stack hiện tại.
- [ ] **TV5:** Kiểm tra tình huống đang chat thì bị đối phương Block/Unmatch (trả lỗi `FORBIDDEN` rõ ràng); *(tùy chọn nâng cấp)* đẩy thêm event `match:new` real-time nếu kịp tiến độ.
- [ ] **TV6:** Hoàn thiện `components/safety/ReportBlockModal.jsx` (dùng chung cho Discovery & Chat), `pages/BlockedUsersPage.jsx` (xem & bỏ chặn), và menu trong `ChatWindow.jsx` (Xem hồ sơ / Hủy kết đôi / Chặn / Tố cáo).

**DoD Tuần 3:** 100% chức năng MVP + Safety + Admin chạy liền mạch trên `develop`. Khi A chặn B: phòng chat ngừng cho nhắn, biến mất khỏi `GET /matches` và không hiện lại ở `GET /discovery`.

---

### TUẦN 4: Kiểm thử chéo (E2E), Sửa Edge-case & Chuẩn bị bảo vệ
*Mục tiêu: Ổn định 100% trên Desktop & Mobile, không lỗi trong buổi demo.*

- [ ] **TV1:** Chạy kiểm thử toàn trình E2E 2 tài khoản song song, chốt nhánh `main`, chuẩn bị kịch bản demo 15 phút & slide.
- [ ] **TV2:** Test trường hợp biên Profile/Ảnh (file > 5MB, file không phải ảnh, xóa ảnh chính, đổi thông tin tiếng Việt có dấu & emoji).
- [ ] **TV3:** Kiểm tra bảo mật SQL (100% prepared statements), test quẹt trùng 2 lần, tự swipe chính mình, swipe người bị khóa/block.
- [ ] **TV4:** Kiểm tra responsive mobile (`375px`) & desktop (`1440px`), fallback khi ứng viên không có ảnh hoặc bio trống.
- [ ] **TV5:** Stress test `WebSocket/server.php` (ngắt mạng, mở 2 tab 1 user, đóng tab đột ngột, idle lâu để kiểm tra `reconnectIfGone`).
- [ ] **TV6:** Kiểm tra UX chat (tự cuộn xuống tin mới nhất, số `unread_count`, thao tác Unmatch/Block/Report mượt mà không lỗi state).

**DoD Tuần 4 (Bàn giao):** `php -l` sạch 100% file PHP; `npm run build` sạch lỗi; kịch bản demo chạy thông suốt từ *Đăng ký → Upload ảnh Cloudinary → Quẹt Like tạo Match → Nhắn tin WebSocket 2 chiều → Chặn & Tố cáo → Admin duyệt*.
