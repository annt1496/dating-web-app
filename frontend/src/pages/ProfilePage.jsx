import ComingSoon from '../components/ComingSoon';

// TV2: thay nội dung file này bằng trang Hồ sơ (ProfileForm, InterestsSelector, PhotoGalleryManager).
export default function ProfilePage() {
  return (
    <ComingSoon
      title="Hồ sơ của tôi"
      owner="TV2"
      description="Chỉnh sửa thông tin cá nhân, sở thích, tiêu chí tìm kiếm và quản lý tối đa 6 ảnh trên Cloudinary."
      endpoints={[
        'GET /profiles/me',
        'PUT /profiles/me',
        'POST /photos',
        'PATCH /photos/{photoId}/primary',
        'DELETE /photos/{photoId}',
      ]}
    />
  );
}
