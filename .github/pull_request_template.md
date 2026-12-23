## Mã task Jira
- Jira Issue: `DATE-___` *(điền mã task tương ứng trên Jira Scrum Board, ví dụ `DATE-6`)*
- Thành viên thực hiện: `TV_` *(TV1–TV6)*

## Mô tả thay đổi
<!-- Mô tả ngắn gọn chức năng bạn vừa hoàn thiện hoặc lỗi đã sửa -->
- 

## Danh sách file đã thêm / chỉnh sửa
<!-- Liệt kê các file trong backend/ hoặc frontend/ bạn đã thao tác -->
- 

## Cách kiểm thử (API / UI)
<!-- Mô tả nhanh các bước test bằng Postman hoặc trên trình duyệt -->
- 

## Checklist tự kiểm tra (Bắt buộc trước khi gửi review)
- [ ] Đã chạy kiểm tra cú pháp PHP (`php -l`) không có lỗi *(nếu có sửa Backend)*
- [ ] Đã chạy `npm run build` thành công và không lỗi đỏ trên DevTools Console *(nếu có sửa Frontend)*
- [ ] Đã test thực tế API/UI đúng với đặc tả trong `docs/API_SPEC.md`
- [ ] Chỉ chỉnh sửa các file thuộc phạm vi sở hữu trong `docs/TASKS.md` (không sửa nhầm `backend/public/index.php`, `frontend/src/App.jsx`, `frontend/src/services/api.js`, `database/init.sql`)
- [ ] Không commit file nhạy cảm (`.env`, `vendor/`, `node_modules/`, `composer.phar`)
