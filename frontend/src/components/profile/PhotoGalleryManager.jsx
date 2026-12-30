import { useRef, useState } from 'react';
import { ImagePlus, Loader2, Star, Trash2 } from 'lucide-react';
import { profileApi } from '../../services/api';

const MAX_PHOTOS = 6;
const MAX_FILE_SIZE = 5 * 1024 * 1024;
const ALLOWED_MIME = ['image/jpeg', 'image/png', 'image/webp'];

function sortPhotos(list) {
  return [...list].sort((a, b) => {
    if (Boolean(a.is_primary) !== Boolean(b.is_primary)) {
      return a.is_primary ? -1 : 1;
    }
    return (a.sort_order ?? 0) - (b.sort_order ?? 0) || a.id - b.id;
  });
}

export default function PhotoGalleryManager({ photos = [], onPhotosChange, onReloadMe }) {
  const fileInputRef = useRef(null);
  const [uploading, setUploading] = useState(false);
  const [uploadProgress, setUploadProgress] = useState(0);
  const [busyPhotoId, setBusyPhotoId] = useState(null);
  const [confirmDeleteId, setConfirmDeleteId] = useState(null);
  const [error, setError] = useState('');
  const [successMessage, setSuccessMessage] = useState('');

  const isMaxPhotos = photos.length >= MAX_PHOTOS;
  const isBusy = uploading || busyPhotoId !== null;

  const resetMessages = () => {
    setError('');
    setSuccessMessage('');
  };

  const handleFileChange = async (e) => {
    const file = e.target.files?.[0];
    e.target.value = '';
    if (!file) {
      return;
    }

    resetMessages();

    if (isMaxPhotos) {
      setError(`Bạn chỉ được tải lên tối đa ${MAX_PHOTOS} ảnh.`);
      return;
    }

    if (!ALLOWED_MIME.includes(file.type)) {
      setError('Chỉ chấp nhận ảnh định dạng JPG, PNG hoặc WEBP.');
      return;
    }

    if (file.size > MAX_FILE_SIZE) {
      setError('Dung lượng ảnh tối đa là 5MB.');
      return;
    }

    const formData = new FormData();
    formData.append('photo', file);
    formData.append('is_primary', photos.length === 0 ? '1' : '0');

    setUploading(true);
    setUploadProgress(0);

    try {
      const res = await profileApi.uploadPhoto(formData, (progressEvent) => {
        const total = progressEvent.total || 0;
        const percent = total > 0
          ? Math.min(100, Math.round((progressEvent.loaded * 100) / total))
          : Math.min(100, Math.round((progressEvent.progress || 0) * 100));
        setUploadProgress(percent);
      });

      const newPhoto = res.data?.photo;
      if (newPhoto) {
        const merged = newPhoto.is_primary
          ? [...photos.map((p) => ({ ...p, is_primary: false })), newPhoto]
          : [...photos, newPhoto];
        onPhotosChange(sortPhotos(merged));
      } else if (onReloadMe) {
        await onReloadMe();
      }
      setSuccessMessage(res.message || 'Tải ảnh lên thành công');
    } catch (err) {
      setError(err?.details?.photo || err?.message || 'Tải ảnh lên thất bại.');
    } finally {
      setUploading(false);
      setUploadProgress(0);
    }
  };

  const handleSetPrimary = async (photoId) => {
    if (isBusy) {
      return;
    }
    resetMessages();
    setConfirmDeleteId(null);
    setBusyPhotoId(photoId);

    try {
      const res = await profileApi.setPrimaryPhoto(photoId);
      const updatedList = Array.isArray(res.data?.photos)
        ? res.data.photos
        : photos.map((p) => ({ ...p, is_primary: p.id === photoId }));
      onPhotosChange(sortPhotos(updatedList));
      setSuccessMessage(res.message || 'Đã đặt làm ảnh chính');
    } catch (err) {
      setError(err?.message || 'Không thể đặt ảnh đại diện chính.');
    } finally {
      setBusyPhotoId(null);
    }
  };

  const handleDelete = async (photo) => {
    if (isBusy) {
      return;
    }
    resetMessages();
    setBusyPhotoId(photo.id);

    try {
      const res = await profileApi.deletePhoto(photo.id);
      setConfirmDeleteId(null);

      const responsePhotos = res.data?.photos;
      if (Array.isArray(responsePhotos)) {
        const missingPromotedPrimary =
          photo.is_primary &&
          responsePhotos.length > 0 &&
          !responsePhotos.some((p) => Boolean(p.is_primary));

        if (missingPromotedPrimary && onReloadMe) {
          await onReloadMe();
        } else {
          onPhotosChange(sortPhotos(responsePhotos));
        }
      } else if (photo.is_primary && photos.length > 1 && onReloadMe) {
        await onReloadMe();
      } else {
        onPhotosChange(photos.filter((p) => p.id !== photo.id));
      }

      setSuccessMessage(res.message || 'Xóa ảnh thành công');
    } catch (err) {
      setError(err?.message || 'Không thể xóa ảnh.');
    } finally {
      setBusyPhotoId(null);
    }
  };

  return (
    <section className="space-y-4 rounded-2xl border border-rose-100 bg-white p-6 shadow-sm">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-lg font-bold text-slate-900">
            Album ảnh ({photos.length}/{MAX_PHOTOS})
          </h2>
          <p className="mt-1 text-sm text-slate-500">
            Tải tối đa {MAX_PHOTOS} ảnh JPG, PNG hoặc WEBP (tối đa 5MB/ảnh).
          </p>
        </div>

        <div>
          <input
            ref={fileInputRef}
            type="file"
            accept="image/jpeg,image/png,image/webp"
            disabled={isMaxPhotos || isBusy}
            onChange={handleFileChange}
            className="hidden"
          />
          <button
            type="button"
            disabled={isMaxPhotos || isBusy}
            onClick={() => fileInputRef.current?.click()}
            className="inline-flex items-center gap-2 rounded-xl bg-rose-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-rose-700 disabled:cursor-not-allowed disabled:opacity-50"
          >
            {uploading ? (
              <>
                <Loader2 className="h-4 w-4 animate-spin" />
                <span>Đang tải {uploadProgress}%</span>
              </>
            ) : (
              <>
                <ImagePlus className="h-4 w-4" />
                <span>{isMaxPhotos ? 'Đã đủ 6/6 ảnh' : 'Tải ảnh lên'}</span>
              </>
            )}
          </button>
        </div>
      </div>

      {uploading && (
        <div className="space-y-1.5">
          <div className="flex justify-between text-xs font-medium text-slate-600">
            <span>Đang tải ảnh lên Cloudinary...</span>
            <span>{uploadProgress}%</span>
          </div>
          <div className="h-2 w-full overflow-hidden rounded-full bg-rose-100">
            <div
              className="h-full rounded-full bg-rose-600 transition-all duration-150"
              style={{ width: `${uploadProgress}%` }}
            />
          </div>
        </div>
      )}

      {error && (
        <div className="rounded-xl border border-rose-200 bg-rose-50 px-4 py-2.5 text-sm text-rose-700">
          {error}
        </div>
      )}

      {successMessage && (
        <div className="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-sm text-emerald-700">
          {successMessage}
        </div>
      )}

      {photos.length === 0 ? (
        <div className="rounded-xl border border-dashed border-rose-200 bg-rose-50/40 p-8 text-center">
          <p className="text-sm font-medium text-slate-700">
            Bạn chưa có ảnh nào trong album.
          </p>
          <p className="mt-1 text-xs text-slate-500">
            Hãy tải lên ít nhất 1 ảnh đại diện để hồ sơ nổi bật hơn.
          </p>
        </div>
      ) : (
        <div className="grid grid-cols-2 gap-4 sm:grid-cols-3">
          {photos.map((photo) => {
            const isPhotoBusy = busyPhotoId === photo.id;
            const isConfirming = confirmDeleteId === photo.id;

            return (
              <div
                key={photo.id}
                className="group relative flex flex-col overflow-hidden rounded-xl border border-slate-200 bg-slate-50"
              >
                <div className="relative aspect-[4/5] w-full overflow-hidden bg-slate-200">
                  <img
                    src={photo.image_url}
                    alt="Ảnh hồ sơ"
                    className="h-full w-full object-cover"
                  />
                  {photo.is_primary && (
                    <span className="absolute left-2 top-2 inline-flex items-center gap-1 rounded-full bg-rose-600 px-2.5 py-1 text-xs font-semibold text-white shadow">
                      <Star className="h-3 w-3 fill-current" />
                      <span>Ảnh chính</span>
                    </span>
                  )}
                </div>

                <div className="flex flex-col gap-1.5 p-2.5">
                  {isConfirming ? (
                    <div className="space-y-1.5">
                      <p className="text-center text-xs font-medium text-slate-700">
                        Xác nhận xóa ảnh này?
                      </p>
                      <div className="flex gap-1.5">
                        <button
                          type="button"
                          disabled={isBusy}
                          onClick={() => handleDelete(photo)}
                          className="flex-1 rounded-lg bg-rose-600 px-2 py-1.5 text-xs font-semibold text-white hover:bg-rose-700 disabled:opacity-50"
                        >
                          {isPhotoBusy ? 'Đang xóa...' : 'Xác nhận'}
                        </button>
                        <button
                          type="button"
                          disabled={isBusy}
                          onClick={() => setConfirmDeleteId(null)}
                          className="flex-1 rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-100 disabled:opacity-50"
                        >
                          Hủy
                        </button>
                      </div>
                    </div>
                  ) : (
                    <div className="flex items-center gap-1.5">
                      {!photo.is_primary && (
                        <button
                          type="button"
                          disabled={isBusy}
                          onClick={() => handleSetPrimary(photo.id)}
                          className="flex-1 rounded-lg border border-rose-200 bg-white px-2 py-1.5 text-xs font-medium text-rose-700 transition hover:bg-rose-50 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                          {isPhotoBusy ? 'Đang xử lý...' : 'Đặt ảnh chính'}
                        </button>
                      )}
                      <button
                        type="button"
                        disabled={isBusy}
                        onClick={() => {
                          resetMessages();
                          setConfirmDeleteId(photo.id);
                        }}
                        aria-label="Xóa ảnh"
                        className={`inline-flex items-center justify-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-medium text-slate-600 transition hover:border-rose-200 hover:bg-rose-50 hover:text-rose-700 disabled:cursor-not-allowed disabled:opacity-50 ${
                          photo.is_primary ? 'w-full' : ''
                        }`}
                      >
                        <Trash2 className="h-3.5 w-3.5" />
                        <span>Xóa</span>
                      </button>
                    </div>
                  )}
                </div>
              </div>
            );
          })}
        </div>
      )}
    </section>
  );
}
