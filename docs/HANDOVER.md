# Tài Liệu Bàn Giao & Hướng Dẫn Bắt Đầu Cho Nhóm (`dating-web-app`)

> **Dành cho 6 thành viên đồ án Lập trình Web (Project Jira: `DATE`).**
> Đọc kỹ tài liệu này trong 5 phút trước khi code để biết **chính xác bạn cần mở 2–3 file nào** và **không bị xung đột Git (merge conflict)**.

---

## 1. Phân tách rõ: Phần sườn có sẵn vs. Phần thành viên tự code

### A. Phần sườn hạ tầng có sẵn (~25–30% nền tảng kỹ thuật — **KHÔNG TỰ Ý SỬA**)
Nhóm trưởng đã dựng sẵn và kiểm thử thông suốt bộ khung dùng chung để cả 6 người làm song song ngay từ ngày đầu:
- **Database (`database/init.sql`):** 8 bảng MySQL chuẩn `InnoDB` + `utf8mb4_unicode_ci` và **12 tài khoản mẫu tiếng Việt** (mật khẩu `Password@123`).
- **Hạ tầng Backend (`backend/`):**
  - `Config/` (`Env.php` múi giờ `+07:00`, `Database.php` PDO + `reconnectIfGone()`, `CloudinaryConfig.php`)
  - `Middleware/` (`CorsMiddleware.php`, `AuthMiddleware.php` JWT + `requireAdmin()`)
  - `Utils/` (`Router.php` xử lý 404/405, `Response.php`, `ApiException.php` 501, `Request.php`, `DateFormatter.php`, `UserFormatter.php`)
  - Luồng mẫu **Auth** chạy thực tế: `AuthController`, `AuthService`, `JwtService`, `UserRepository`, `HealthController`.
  - File route tập trung `backend/public/index.php` (**đã đăng ký sẵn 100% route cho cả 6 thành viên**).
  - Khung WebSocket `backend/WebSocket/server.php` & `ChatServer.php` (đã xác thực JWT `?token=...`).
- **Hạ tầng Frontend (`frontend/src/`):**
  - `services/api.js` (**đã khai báo sẵn 100% hàm gọi API** + tự gắn JWT + xử lý `FormData` & `401`).
  - `context/AuthContext.jsx`, `components/ProtectedRoute.jsx`, `components/Navbar.jsx`, `components/ComingSoon.jsx`.
  - `App.jsx` (**đã khai báo sẵn toàn bộ route**), `LoginPage.jsx`, `RegisterPage.jsx`, `DashboardPage.jsx`.

> **Quy tắc vàng:** Tuyệt đối **không sửa** `backend/public/index.php`, `frontend/src/App.jsx`, `frontend/src/services/api.js`, `database/init.sql`. Nếu cần thay đổi, nhắn Nhóm trưởng (TV1) xử lý tập trung.

---

### B. Bảng chỉ định file đang trống (`501 NOT_IMPLEMENTED` / trang giữ chỗ) cho từng thành viên

Mỗi bạn **chỉ cần mở đúng 2–3 file thuộc phân hệ của mình** dưới đây để điền logic thật (các endpoint chưa code hiện trả về `501` và các trang chưa code đang hiển thị màn `ComingSoon`):

| Mã | Thành viên | Nhánh Git | File đang chờ code ở `backend/` | File đang chờ code ở `frontend/src/` | Mã task Jira Sprint 1 |
|---|---|---|---|---|---|
| **TV1** | Nguyễn Trường An *(Nhóm trưởng)* | `feat/core-safety-admin` | `Controllers/SafetyController.php` *(501)*, `Controllers/AdminController.php` *(501)*, tạo `Services/SafetyService.php` & `Repositories/SafetyRepository.php` | `pages/AdminReportsPage.jsx` *(placeholder)*, tạo `components/Toast.jsx` | `DATE-1` → `DATE-4` |
| **TV2** | Đào Nguyễn Thiện Hiếu | `feat/profile-cloudinary` | `Controllers/ProfileController.php` *(3 hàm `501`: `publicProfile`, `setPrimaryPhoto`, `deletePhoto`)*, `Repositories/ProfileRepository.php`, tạo `Services/ProfileService.php` | `pages/ProfilePage.jsx` *(placeholder)*, tạo `components/profile/*` (`ProfileForm`, `PhotoGalleryManager`, `InterestsSelector`) | `DATE-5` → `DATE-7` |
| **TV3** | Nguyễn Trần Đình Hiệu | `feat/discovery-matching-be` | `Controllers/DiscoveryController.php` *(3 hàm `501`: `candidates`, `swipe`, `unmatch`)*, `Repositories/MatchRepository.php`, tạo `Services/DiscoveryService.php` & `Repositories/DiscoveryRepository.php` | *(Không sửa Frontend)* | `DATE-8`, `DATE-9` |
| **TV4** | Nguyễn Huy Long Hồ | `feat/discovery-ui` | *(Không sửa Backend)* | `pages/DiscoveryPage.jsx` *(placeholder)*, tạo `components/discovery/*` (`SwipeCard`, `FilterPanel`, `MatchCelebrationModal`, `UserProfileModal`) | `DATE-10`, `DATE-11` |
| **TV5** | Phạm Trung Hiếu | `feat/chat-websocket-be` | `Controllers/ChatController.php` *(`sendMessage` trả `501`)*, `Repositories/MessageRepository.php`, `WebSocket/ChatServer.php` *(thêm check `blocks`, `last_active_at`, log)*, tạo `Services/ChatService.php` | *(Không sửa Frontend)* | `DATE-12`, `DATE-13` |
| **TV6** | Nguyễn Vũ Bảo Minh | `feat/chat-safety-ui` | *(Không sửa Backend)* | `pages/ChatPage.jsx` *(placeholder)*, `pages/BlockedUsersPage.jsx` *(placeholder)*, `hooks/useWebSocket.js`, tạo `components/chat/*` & `components/safety/ReportBlockModal.jsx` | `DATE-14`, `DATE-15` |

---

## 2. Quy trình bắt đầu từng bước cho thành viên mới (Copy-Paste)

### Bước 1: Chấp nhận lời mời Jira & GitHub
1. Mở email cá nhân (kiểm tra cả mục **Spam / Quảng cáo**), bấm **Accept invite** cho:
   - **Jira Cloud** (Project **`DATE`** — `BTL LTWeb - Dating Web App`) để xem danh sách task và hạn chót từng tuần của bạn.
   - **GitHub Repository** (`dating-web-app`) để có quyền đẩy nhánh code.

### Bước 2: Clone dự án và chuyển sang nhánh `develop`
```bash
git clone <link-repo-github-dating-web-app>
cd dating-web-app
git checkout develop
git pull origin develop
```

### Bước 3: Cài Database trên XAMPP / Laragon
1. Mở **XAMPP Control Panel** → bấm **Start** cho **Apache** và **MySQL**.
   *(Nếu máy có cài sẵn MySQL Server 8.0 độc lập chiếm cổng `3306`, mở PowerShell quyền Admin chạy `net stop MySQL80` trước khi Start MySQL trong XAMPP).*
2. Import file `database/init.sql` bằng **1 trong 2 cách**:
   - **phpMyAdmin:** Vào `http://localhost/phpmyadmin` → tab **Import** → chọn `database/init.sql` → bấm **Go**.
   - **Dòng lệnh (CMD/PowerShell):**
     ```cmd
     C:\xampp\mysql\bin\mysql.exe -h 127.0.0.1 -P 3306 -u root --default-character-set=utf8mb4 < database\init.sql
     ```

### Bước 4: Tạo `.env` & Cài thư viện Backend + Frontend
```powershell
# 1. Cài Backend (tại thư mục gốc dating-web-app)
cd backend
Copy-Item .env.example .env
composer install
# (Nếu chưa cài composer toàn cục, dùng: C:\xampp\php\php.exe -d extension=zip composer.phar install)

# 2. Cài Frontend
cd ..\frontend
Copy-Item .env.example .env
npm install
```

### Bước 5: Chạy 3 dịch vụ trên 3 cửa sổ Terminal riêng
- **Terminal 1 (PHP REST API — cổng `8000`):**
  ```powershell
  cd backend
  C:\xampp\php\php.exe -S localhost:8000 -t public
  ```
- **Terminal 2 (WebSocket Server — cổng `8080`):**
  ```powershell
  cd backend
  C:\xampp\php\php.exe WebSocket/server.php
  ```
- **Terminal 3 (React Frontend — cổng `5173`):**
  ```powershell
  cd frontend
  npm run dev
  ```
- Mở `http://localhost:5173`, bấm nút điền nhanh tài khoản mẫu `minh.nguyen@example.com` / `Password@123` để xác nhận kết nối thành công.

### Bước 6: Tạo nhánh cá nhân, Commit kèm mã Jira & Tạo Pull Request
```bash
# Luôn tách nhánh từ develop mới nhất
git checkout develop
git pull origin develop
git checkout -b feat/<ten-nhanh-cua-ban>

# Sau khi code và tự test xong:
git status
git add .
git commit -m "feat(profile): [DATE-6] implement GET /profiles/{userId}"
git push -u origin feat/<ten-nhanh-cua-ban>
```
Sau đó lên GitHub bấm **Compare & pull request** → chọn **base: `develop`** ← **compare: `feat/...`** → điền đầy đủ mẫu mô tả Pull Request (tự hiện sẵn) và gửi Nhóm trưởng review.

---

## 3. Tóm tắt 5 điểm giải trình Kiến trúc & Khung Boilerplate (Báo cáo Giảng viên)

1. **Kiến trúc Client–Server tách biệt hiện đại:** Backend viết bằng **PHP 8+ thuần theo chuẩn PSR-4** (tổ chức rõ 3 tầng `Controllers → Services → Repositories` với **100% PDO Prepared Statements** chống SQL Injection), Frontend là SPA dùng **React 18 + Vite + Tailwind CSS + Axios**, giao tiếp qua **RESTful API chuẩn JSON** và xác thực bằng **JWT (HS256)**.
2. **Tách riêng tiến trình Real-time WebSocket:** Chat 1-1 thời gian thực dùng thư viện **`cboden/ratchet`** chạy trên PHP CLI độc lập (`port 8080`) tách khỏi HTTP server, có xác thực JWT ngay khi mở kết nối, cơ chế `Database::reconnectIfGone()` chống ngắt kết nối MySQL khi chạy dài và heartbeat `ping/pong` phía client.
3. **Thiết kế CSDL MySQL chuẩn hóa & chống trùng lặp:** 8 bảng (`users`, `profiles`, `user_photos`, `swipes`, `matches`, `messages`, `blocks`, `reports`) dùng `InnoDB` + `utf8mb4_unicode_ci` (hỗ trợ tiếng Việt & emoji), khóa ngoại `ON DELETE CASCADE`, index tối ưu lọc gợi ý và quy ước `user_one_id < user_two_id` (`UNIQUE`) ngăn trùng cặp Match.
4. **Hạ tầng nền sạch lỗi, hỗ trợ làm việc nhóm song song 6 người:** Nhóm trưởng chỉ xây dựng phần khung dùng chung (~25–30%: kết nối DB, Auth mẫu, CORS, Router 404/405, `api.js` xử lý `FormData` & đồng bộ `401`), đăng ký sẵn toàn bộ route (`501 NOT_IMPLEMENTED`) và trang giữ chỗ (`ComingSoon`) để 6 thành viên **không đụng chạm file của nhau** khi phát triển tính năng nghiệp vụ.
5. **Quy trình quản lý dự án chuyên nghiệp:** Theo dõi tiến độ 4 tuần (4 Sprint) với **38 đầu việc trên Jira Cloud (Scrum Board)** gắn mã `DATE-1`–`DATE-38`, áp dụng **Gitflow (`main` / `develop` / `feat/...`)** kèm **Pull Request Template** và kiểm tra cú pháp (`php -l`) + đóng gói (`npm run build`) trước khi merge.
