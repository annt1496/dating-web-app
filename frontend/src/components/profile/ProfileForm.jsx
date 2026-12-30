import { useEffect, useState } from 'react';
import { CheckCircle2, Loader2, Save } from 'lucide-react';
import { profileApi } from '../../services/api';
import InterestsSelector from './InterestsSelector';

const LOOKING_FOR_OPTIONS = [
  { value: 'female', label: 'Nữ' },
  { value: 'male', label: 'Nam' },
  { value: 'everyone', label: 'Tất cả' },
];

function buildInitialForm(profile) {
  return {
    display_name: profile?.display_name ?? '',
    occupation: profile?.occupation ?? '',
    city: profile?.city ?? '',
    looking_for: profile?.looking_for ?? 'everyone',
    min_age_pref: profile?.min_age_pref ?? 18,
    max_age_pref: profile?.max_age_pref ?? 45,
    max_distance_km: profile?.max_distance_km ?? 50,
    bio: profile?.bio ?? '',
    interests: Array.isArray(profile?.interests) ? profile.interests : [],
  };
}

export default function ProfileForm({ profile, onProfileUpdated }) {
  const [form, setForm] = useState(() => buildInitialForm(profile));
  const [fieldErrors, setFieldErrors] = useState({});
  const [generalError, setGeneralError] = useState('');
  const [successMessage, setSuccessMessage] = useState('');
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    setForm(buildInitialForm(profile));
  }, [profile]);

  const handleFieldChange = (field, value) => {
    setForm((prev) => ({ ...prev, [field]: value }));
    setFieldErrors((prev) => {
      if (!prev[field]) {
        return prev;
      }
      const next = { ...prev };
      delete next[field];
      return next;
    });
    if (generalError) {
      setGeneralError('');
    }
    if (successMessage) {
      setSuccessMessage('');
    }
  };

  const handleSubmit = async (e) => {
    e.preventDefault();
    setSaving(true);
    setFieldErrors({});
    setGeneralError('');
    setSuccessMessage('');

    const payload = {
      display_name: form.display_name.trim(),
      occupation: form.occupation.trim() || null,
      city: form.city.trim(),
      looking_for: form.looking_for,
      min_age_pref: Number(form.min_age_pref),
      max_age_pref: Number(form.max_age_pref),
      max_distance_km: Number(form.max_distance_km),
      bio: form.bio.trim() || null,
      interests: form.interests.map((tag) => tag.trim()).filter(Boolean),
    };

    try {
      const res = await profileApi.updateMe(payload);
      const updatedUser = res.data?.user;
      if (updatedUser && onProfileUpdated) {
        onProfileUpdated(updatedUser);
      }
      setSuccessMessage(res.message || 'Cập nhật hồ sơ thành công');
    } catch (err) {
      const details = err?.details && typeof err.details === 'object' ? err.details : {};
      if (Object.keys(details).length > 0) {
        setFieldErrors(details);
      } else {
        setGeneralError(err?.message || 'Không thể cập nhật hồ sơ. Vui lòng thử lại.');
      }
    } finally {
      setSaving(false);
    }
  };

  const inputClass = (field) =>
    `w-full rounded-lg border px-3 py-2 text-sm text-slate-900 placeholder-slate-400 focus:outline-none focus:ring-2 ${
      fieldErrors[field]
        ? 'border-rose-400 focus:border-rose-500 focus:ring-rose-200'
        : 'border-slate-300 focus:border-rose-500 focus:ring-rose-200'
    }`;

  return (
    <form
      onSubmit={handleSubmit}
      className="space-y-5 rounded-2xl border border-rose-100 bg-white p-6 shadow-sm"
    >
      <div>
        <h2 className="text-lg font-bold text-slate-900">Thông tin cá nhân & Tiêu chí</h2>
        <p className="mt-1 text-sm text-slate-500">
          Cập nhật hồ sơ để nhận gợi ý ghép đôi phù hợp hơn.
        </p>
      </div>

      {generalError && (
        <div className="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">
          {generalError}
        </div>
      )}

      {successMessage && (
        <div className="flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-700">
          <CheckCircle2 className="h-4 w-4 shrink-0" />
          <span>{successMessage}</span>
        </div>
      )}

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <div>
          <label htmlFor="display_name" className="mb-1.5 block text-sm font-medium text-slate-700">
            Tên hiển thị <span className="text-rose-500">*</span>
          </label>
          <input
            id="display_name"
            type="text"
            value={form.display_name}
            onChange={(e) => handleFieldChange('display_name', e.target.value)}
            placeholder="Nhập tên hiển thị"
            className={inputClass('display_name')}
          />
          {fieldErrors.display_name && (
            <p className="mt-1 text-xs font-medium text-rose-600">{fieldErrors.display_name}</p>
          )}
        </div>

        <div>
          <label htmlFor="occupation" className="mb-1.5 block text-sm font-medium text-slate-700">
            Nghề nghiệp
          </label>
          <input
            id="occupation"
            type="text"
            value={form.occupation}
            onChange={(e) => handleFieldChange('occupation', e.target.value)}
            placeholder="VD: Kỹ sư phần mềm"
            className={inputClass('occupation')}
          />
          {fieldErrors.occupation && (
            <p className="mt-1 text-xs font-medium text-rose-600">{fieldErrors.occupation}</p>
          )}
        </div>

        <div>
          <label htmlFor="city" className="mb-1.5 block text-sm font-medium text-slate-700">
            Thành phố / Khu vực
          </label>
          <input
            id="city"
            type="text"
            value={form.city}
            onChange={(e) => handleFieldChange('city', e.target.value)}
            placeholder="VD: TP. Hồ Chí Minh"
            className={inputClass('city')}
          />
          {fieldErrors.city && (
            <p className="mt-1 text-xs font-medium text-rose-600">{fieldErrors.city}</p>
          )}
        </div>

        <div>
          <label htmlFor="looking_for" className="mb-1.5 block text-sm font-medium text-slate-700">
            Đối tượng tìm kiếm
          </label>
          <select
            id="looking_for"
            value={form.looking_for}
            onChange={(e) => handleFieldChange('looking_for', e.target.value)}
            className={inputClass('looking_for')}
          >
            {LOOKING_FOR_OPTIONS.map((opt) => (
              <option key={opt.value} value={opt.value}>
                {opt.label}
              </option>
            ))}
          </select>
          {fieldErrors.looking_for && (
            <p className="mt-1 text-xs font-medium text-rose-600">{fieldErrors.looking_for}</p>
          )}
        </div>
      </div>

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div>
          <label htmlFor="min_age_pref" className="mb-1.5 block text-sm font-medium text-slate-700">
            Tuổi tối thiểu
          </label>
          <input
            id="min_age_pref"
            type="number"
            min={18}
            max={100}
            value={form.min_age_pref}
            onChange={(e) => handleFieldChange('min_age_pref', e.target.value)}
            className={inputClass('min_age_pref')}
          />
          {fieldErrors.min_age_pref && (
            <p className="mt-1 text-xs font-medium text-rose-600">{fieldErrors.min_age_pref}</p>
          )}
        </div>

        <div>
          <label htmlFor="max_age_pref" className="mb-1.5 block text-sm font-medium text-slate-700">
            Tuổi tối đa
          </label>
          <input
            id="max_age_pref"
            type="number"
            min={18}
            max={100}
            value={form.max_age_pref}
            onChange={(e) => handleFieldChange('max_age_pref', e.target.value)}
            className={inputClass('max_age_pref')}
          />
          {fieldErrors.max_age_pref && (
            <p className="mt-1 text-xs font-medium text-rose-600">{fieldErrors.max_age_pref}</p>
          )}
        </div>

        <div>
          <label htmlFor="max_distance_km" className="mb-1.5 block text-sm font-medium text-slate-700">
            Bán kính (km)
          </label>
          <input
            id="max_distance_km"
            type="number"
            min={1}
            max={500}
            value={form.max_distance_km}
            onChange={(e) => handleFieldChange('max_distance_km', e.target.value)}
            className={inputClass('max_distance_km')}
          />
          {fieldErrors.max_distance_km && (
            <p className="mt-1 text-xs font-medium text-rose-600">{fieldErrors.max_distance_km}</p>
          )}
        </div>
      </div>

      <div>
        <div className="mb-1.5 flex items-center justify-between">
          <label htmlFor="bio" className="block text-sm font-medium text-slate-700">
            Giới thiệu bản thân
          </label>
          <span className="text-xs text-slate-400">{form.bio.length}/500</span>
        </div>
        <textarea
          id="bio"
          rows={4}
          value={form.bio}
          onChange={(e) => handleFieldChange('bio', e.target.value)}
          placeholder="Chia sẻ một chút về tính cách, thói quen hoặc điều bạn đang tìm kiếm..."
          className={inputClass('bio')}
        />
        {fieldErrors.bio && (
          <p className="mt-1 text-xs font-medium text-rose-600">{fieldErrors.bio}</p>
        )}
      </div>

      <InterestsSelector
        value={form.interests}
        onChange={(nextTags) => handleFieldChange('interests', nextTags)}
        error={fieldErrors.interests}
      />

      <div className="flex justify-end border-t border-slate-100 pt-4">
        <button
          type="submit"
          disabled={saving}
          className="inline-flex items-center gap-2 rounded-xl bg-rose-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-rose-700 disabled:cursor-not-allowed disabled:opacity-60"
        >
          {saving ? (
            <>
              <Loader2 className="h-4 w-4 animate-spin" />
              <span>Đang lưu...</span>
            </>
          ) : (
            <>
              <Save className="h-4 w-4" />
              <span>Lưu thay đổi</span>
            </>
          )}
        </button>
      </div>
    </form>
  );
}
