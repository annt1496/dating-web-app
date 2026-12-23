import ComingSoon from '../components/ComingSoon';

// TV4: thay nội dung file này bằng trang quẹt thẻ (SwipeCard, FilterPanel, MatchCelebrationModal, UserProfileModal).
export default function DiscoveryPage() {
  return (
    <ComingSoon
      title="Khám phá"
      owner="TV4 (UI) & TV3 (API)"
      description="Quẹt thẻ Like / Pass / Super Like theo bộ lọc độ tuổi, giới tính, khu vực và nhận thông báo khi Match."
      endpoints={['GET /discovery', 'POST /swipes', 'GET /profiles/{userId}']}
    />
  );
}
