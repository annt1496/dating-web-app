# HeartSync — Ứng Dụng Web Hẹn Hò (Dating Web App)

> **Đồ án môn Lập trình Web** — Nhóm 6 thành viên | Kiến trúc Client–Server tách biệt với **PHP 8+ REST API**, **React + Tailwind CSS**, **MySQL/MariaDB**, **Ratchet WebSocket** và **Cloudinary**.

---

## 1. Tổng quan đề tài & Phạm vi MVP

**HeartSync** là ứng dụng web hẹn hò hiện đại hỗ trợ đầy đủ 4 luồng nghiệp vụ cốt lõi:
1. **Xác thực & Hồ sơ cá nhân (Auth & Profile):** Đăng ký, đăng nhập bằng JWT (`HS256`), cập nhật thông tin cá nhân, sở thích, tiêu chí tìm kiếm và quản lý album ảnh (tối đa 6 ảnh lưu trữ trên Cloudinary).
2. **Khám phá & Ghép đôi (Discovery & Matching):** Lọc hồ sơ gợi ý theo độ tuổi, giới tính, khu vực; thao tác `Like` / `Pass` / `Super Like`; tự động tạo Match trong transaction khi hai người cùng thích nhau.
3. **Nhắn tin thời gian thực (Real-time Chat):** Danh sách người đã Match, gửi/nhận tin nhắn tức thời qua WebSocket (trạng thái đang nhập, đã xem), lưu lịch sử vào MySQL và phân trang tin cũ.
4. **An toàn & Kiểm duyệt (Safety & Admin):** Chặn/bỏ chặn người dùng (tự động hủy Match), tố cáo vi phạm và trang quản trị duyệt tố cáo / khóa tài khoản.

---

## 2. Công nghệ sử dụng (Tech Stack)

| Thành phần | Công nghệ | Vai trò |
|---|---|---|
| **Backend REST API** | PHP 8+ (PSR-4, Composer, PDO `pdo_mysql`, `firebase/php-jwt`, `vlucas/phpdotenv`) | Xác thực JWT, xử lý nghiệp vụ, truy vấn MySQL chuẩn Prepared Statements |
| **Real-time Chat** | PHP CLI + `cboden/ratchet` (WebSocket) | Nhắn tin real-time, typing indicator, read receipt, tự reconnect PDO |
| **Frontend SPA** | React 18 + Vite + Tailwind CSS + Axios + React Router v6 | Giao diện người dùng responsive Desktop & Mobile |
| **Database** | MySQL 8.0+ / MariaDB 10.4+ (`InnoDB`, `utf8mb4_unicode_ci`) | Lưu trữ 8 bảng dữ liệu quan hệ & 12 tài khoản mẫu |
| **Media Storage** | Cloudinary (`cloudinary/cloudinary_php`) | Upload, tối ưu và xóa ảnh đại diện / album |

---

## 3. Thành viên nhóm & Phân công (6 thành viên)

| Mã | Họ và tên | MSSV | Vai trò & Phân hệ phụ trách | Nhánh Git |
|---|---|---|---|---|
| **TV1** | **Nguyễn Trường An** *(Nhóm trưởng)* | `086206011067` | Core Gatekeeper, Safety Backend (`blocks`, `reports`) & Admin Moderation | `feat/core-safety-admin` |
| **TV2** | **Đào Nguyễn Thiện Hiếu** | `062206000126` | Profile & Cloudinary Media (Full-stack) | `feat/profile-cloudinary` |
| **TV3** | **Nguyễn Trần Đình Hiệu** | `064206000109` | Discovery & Matching Engine (Backend) | `feat/discovery-matching-be` |
| **TV4** | **Nguyễn Huy Long Hồ** | `089206020755` | Discovery & Swipe UI (Frontend) | `feat/discovery-ui` |
| **TV5** | **Phạm Trung Hiếu** | `051205011247` | Real-time Chat REST & WebSocket (Backend) | `feat/chat-websocket-be` |
| **TV6** | **Nguyễn Vũ Bảo Minh** | `060206000198` | Real-time Chat UI & Safety UI (Frontend) | `feat/chat-safety-ui` |

---

## 4. Tài liệu dự án (`docs/`)

- **[`docs/HANDOVER.md`](./docs/HANDOVER.md)** — **Đọc đầu tiên:** Phân tách phần khung có sẵn vs. file cần code cho từng thành viên, hướng dẫn bắt đầu từng bước & tóm tắt giải trình kiến trúc.
- **[`docs/TASKS.md`](./docs/TASKS.md)** — Kế hoạch 4 tuần (4 Sprint), bảng File Ownership chi tiết và tiêu chí nghiệm thu (DoD).
- **[`docs/SCHEMA.md`](./docs/SCHEMA.md)** — Thiết kế chi tiết 8 bảng MySQL, khóa chính, khóa ngoại và index.
- **[`docs/API_SPEC.md`](./docs/API_SPEC.md)** — Đặc tả toàn bộ REST API (`/api/v1/*`), mã lỗi chuẩn và giao thức sự kiện WebSocket.

---

## 5. Cấu trúc thư mục

```text
dating-web-app/
├── .github/
│   └── pull_request_template.md  # Mẫu mô tả Pull Request chuẩn gắn mã Jira DATE-x
├── backend/
│   ├── Config/                   # Database.php (PDO + reconnectIfGone), Env.php (+07:00), CloudinaryConfig.php
│   ├── Controllers/              # Auth, Profile, Discovery, Chat, Safety, Admin, Health
│   ├── Middleware/               # AuthMiddleware (JWT + requireAdmin), CorsMiddleware
│   ├── Repositories/             # Truy vấn SQL thuần qua PDO Prepared Statements
│   ├── Services/                 # Business logic (AuthService, JwtService, CloudinaryService, ...)
│   ├── Utils/                    # Router (404/405), Response, ApiException (501), Request, DateFormatter, UserFormatter
│   ├── WebSocket/                # Ratchet WebSocket Server (server.php, ChatServer.php)
│   ├── public/                   # Entry point HTTP (index.php, .htaccess)
│   ├── storage/logs/             # Log ứng dụng
│   ├── .env.example
│   └── composer.json
├── frontend/
│   ├── src/
│   │   ├── components/           # Navbar, ProtectedRoute, ComingSoon, và thư mục con theo module
│   │   ├── context/              # AuthContext (JWT, user, đồng bộ 401 tự động)
│   │   ├── hooks/                # useWebSocket.js (heartbeat ping + reconnect)
│   │   ├── pages/                # Login, Register, Dashboard, Profile, Discovery, Chat, BlockedUsers, AdminReports
│   │   └── services/             # api.js (Axios instance + interceptors + hàm API đủ mọi module)
│   ├── .env.example
│   ├── index.html
│   ├── package.json
│   └── vite.config.js
├── database/
│   └── init.sql                  # Schema MySQL (8 bảng) + 12 tài khoản mẫu tiếng Việt
├── docs/                         # HANDOVER.md, TASKS.md, SCHEMA.md, API_SPEC.md
├── .gitignore
└── README.md
```

---

## 6. Hướng dẫn cài đặt & chạy dự án (XAMPP / Laragon)

### Yêu cầu môi trường
- **XAMPP** (PHP >= 8.0, MariaDB/MySQL, Apache) hoặc **Laragon**
- **Composer** (https://getcomposer.org/) & **Node.js >= 18** (`npm`)
- Bật các extension trong `php.ini`: `pdo_mysql`, `openssl`, `curl`, `mbstring`, `fileinfo`, `zip`

### Bước 1: Clone & Import Database
```bash
git clone <repo-url> dating-web-app
cd dating-web-app
```
- Bật **Apache** & **MySQL** trong XAMPP/Laragon *(nếu máy có service `MySQL80` chiếm cổng `3306`, chạy `net stop MySQL80` bằng PowerShell Admin trước)*.
- Import `database/init.sql` qua **phpMyAdmin** (`http://localhost/phpmyadmin` → **Import** → chọn `database/init.sql` → **Go**) hoặc CLI:
  ```cmd
  C:\xampp\mysql\bin\mysql.exe -h 127.0.0.1 -P 3306 -u root --default-character-set=utf8mb4 < database\init.sql
  ```
- Tài khoản mẫu sẵn sàng test: `minh.nguyen@example.com` / `Password@123` (tổng cộng 12 user mẫu tiếng Việt).

### Bước 2: Cấu hình & chạy Backend REST API (Terminal 1)
```powershell
cd backend
Copy-Item .env.example .env
composer install
C:\xampp\php\php.exe -S localhost:8000 -t public
```
Kiểm tra: `http://localhost:8000/api/v1/health` → `{"success":true,"data":{"status":"ok","database":"connected",...}}`.

### Bước 3: Chạy WebSocket Server (Terminal 2)
```powershell
cd backend
C:\xampp\php\php.exe WebSocket/server.php
```
Thành công: `[WebSocket] Ratchet Chat Server đang lắng nghe tại ws://0.0.0.0:8080`.

### Bước 4: Cấu hình & chạy React Frontend (Terminal 3)
```powershell
cd frontend
Copy-Item .env.example .env
npm install
npm run dev
```
Truy cập ứng dụng tại: **http://localhost:5173**

---

## 7. Quy ước làm việc & Git Workflow
- Nhánh chính: `main` (bản ổn định) và `develop` (nhánh tích hợp chung).
- Mỗi thành viên tách nhánh từ `develop` (`feat/<ten-tinh-nang>`), commit kèm mã task Jira (VD: `feat(discovery): [DATE-8] implement GET /discovery`), rồi tạo **Pull Request** vào `develop` theo mẫu `.github/pull_request_template.md`.
- Chi tiết quy trình từng bước xem tại [`docs/HANDOVER.md`](./docs/HANDOVER.md).
