import { useCallback, useEffect, useState } from 'react';
import { Loader2, MapPin, RefreshCw, User } from 'lucide-react';
import { useAuth } from '../context/AuthContext';
import { profileApi } from '../services/api';
import PhotoGalleryManager from '../components/profile/PhotoGalleryManager';
import ProfileForm from '../components/profile/ProfileForm';

const GENDER_LABELS = {
  male: 'Nam',
  female: 'Nữ',
  non_binary: 'Phi nhị nguyên',
  other: 'Khác',
};

export default function ProfilePage() {
  const { setUser } = useAuth();
  const [profileUser, setProfileUser] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  const loadProfile = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      const res = await profileApi.getMe();
      const fetchedUser = res.data?.user || null;
      setProfileUser(fetchedUser);
      if (fetchedUser) {
        setUser(fetchedUser);
      }
    } catch (err) {
      setError(err?.message || 'Không thể tải thông tin hồ sơ.');
    } finally {
      setLoading(false);
    }
  }, [setUser]);

  useEffect(() => {
    loadProfile();
  }, [loadProfile]);

  const handleProfileUpdated = (updatedUser) => {
    setProfileUser(updatedUser);
    setUser(updatedUser);
  };

  const handlePhotosChange = (nextPhotos) => {
    setProfileUser((prev) => (prev ? { ...prev, photos: nextPhotos } : prev));
    setUser((prev) => (prev ? { ...prev, photos: nextPhotos } : prev));
  };

  const handleReloadMe = async () => {
    const res = await profileApi.getMe();
    const fetchedUser = res.data?.user || null;
    if (fetchedUser) {
      setProfileUser(fetchedUser);
      setUser(fetchedUser);
    }
  };

  if (loading) {
    return (
      <main className="mx-auto max-w-5xl px-4 py-10">
        <div className="flex flex-col items-center justify-center gap-3 rounded-2xl border border-rose-100 bg-white py-16 shadow-sm">
          <Loader2 className="h-8 w-8 animate-spin text-rose-500" />
          <p className="text-sm font-medium text-slate-600">Đang tải hồ sơ của bạn...</p>
        </div>
      </main>
    );
  }

  if (error || !profileUser) {
    return (
      <main className="mx-auto max-w-3xl px-4 py-10">
        <div className="rounded-2xl border border-rose-200 bg-white p-8 text-center shadow-sm">
          <p className="text-sm font-medium text-rose-700">
            {error || 'Không tìm thấy dữ liệu hồ sơ.'}
          </p>
          <button
            type="button"
            onClick={loadProfile}
            className="mt-4 inline-flex items-center gap-2 rounded-xl bg-rose-600 px-4 py-2 text-sm font-semibold text-white hover:bg-rose-700"
          >
            <RefreshCw className="h-4 w-4" />
            <span>Thử lại</span>
          </button>
        </div>
      </main>
    );
  }

  const photos = Array.isArray(profileUser.photos) ? profileUser.photos : [];
  const primaryPhoto = photos.find((p) => p.is_primary) || photos[0] || null;
  const profile = profileUser.profile || {};

  return (
    <main className="mx-auto max-w-5xl space-y-6 px-4 py-8">
      <section className="flex flex-wrap items-center gap-4 rounded-2xl border border-rose-100 bg-white p-6 shadow-sm">
        <div className="h-20 w-20 shrink-0 overflow-hidden rounded-2xl border border-rose-100 bg-rose-50">
          {primaryPhoto ? (
            <img
              src={primaryPhoto.image_url}
              alt={profile.display_name || 'Ảnh đại diện'}
              className="h-full w-full object-cover"
            />
          ) : (
            <div className="flex h-full w-full items-center justify-center text-rose-400">
              <User className="h-9 w-9" />
            </div>
          )}
        </div>

        <div className="min-w-0 flex-1">
          <h1 className="truncate text-2xl font-bold text-slate-900">
            {profile.display_name || profileUser.email}
            {profile.age ? `, ${profile.age}` : ''}
          </h1>
          <div className="mt-1 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-slate-500">
            <span>{GENDER_LABELS[profile.gender] || 'Chưa cập nhật'}</span>
            {profile.city && (
              <span className="inline-flex items-center gap-1">
                <MapPin className="h-4 w-4 text-rose-500" />
                <span>{profile.city}</span>
              </span>
            )}
            <span className="truncate">{profileUser.email}</span>
          </div>
        </div>
      </section>

      <PhotoGalleryManager
        photos={photos}
        onPhotosChange={handlePhotosChange}
        onReloadMe={handleReloadMe}
      />

      <ProfileForm
        profile={profile}
        onProfileUpdated={handleProfileUpdated}
      />
    </main>
  );
}
