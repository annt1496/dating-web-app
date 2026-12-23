import ComingSoon from '../components/ComingSoon';

// TV1: thay nội dung file này bằng trang quản trị xử lý tố cáo (chỉ role = admin).
export default function AdminReportsPage() {
  return (
    <ComingSoon
      title="Quản trị — Xử lý tố cáo"
      owner="TV1"
      description="Duyệt danh sách tố cáo, cập nhật trạng thái và khóa tài khoản vi phạm."
      endpoints={['GET /admin/reports', 'PATCH /admin/reports/{reportId}']}
    />
  );
}
