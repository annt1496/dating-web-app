import ComingSoon from '../components/ComingSoon';

// TV6: thay nội dung file này bằng trang danh sách người đã chặn (bỏ chặn).
export default function BlockedUsersPage() {
  return (
    <ComingSoon
      title="Người dùng đã chặn"
      owner="TV6 (UI) & TV1 (API)"
      description="Xem danh sách những người bạn đã chặn và bỏ chặn khi cần."
      endpoints={['GET /blocks', 'DELETE /blocks/{blockedId}']}
    />
  );
}
