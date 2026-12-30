import { useState } from 'react';
import { Plus, X } from 'lucide-react';

const MAX_INTERESTS = 10;
const MAX_TAG_LENGTH = 30;

const SUGGESTED_INTERESTS = [
  'Cà phê',
  'Du lịch',
  'Chạy bộ',
  'Nhiếp ảnh',
  'Đọc sách',
  'Âm nhạc',
  'Nấu ăn',
  'Phim ảnh',
  'Thể thao',
  'Leo núi',
  'Bơi lội',
  'Thú cưng',
  'Nghệ thuật',
  'Công nghệ',
  'Yoga',
  'Trà sữa',
];

export default function InterestsSelector({ value = [], onChange, error }) {
  const [customTag, setCustomTag] = useState('');
  const [localError, setLocalError] = useState('');

  const selected = Array.isArray(value) ? value : [];
  const isAtLimit = selected.length >= MAX_INTERESTS;

  const hasTag = (tag) =>
    selected.some((item) => item.toLowerCase() === tag.toLowerCase());

  const handleToggleTag = (tag) => {
    setLocalError('');
    if (hasTag(tag)) {
      onChange(selected.filter((item) => item.toLowerCase() !== tag.toLowerCase()));
      return;
    }
    if (isAtLimit) {
      return;
    }
    onChange([...selected, tag]);
  };

  const handleAddCustom = () => {
    const trimmed = customTag.trim();
    if (!trimmed) {
      return;
    }
    if (trimmed.length > MAX_TAG_LENGTH) {
      setLocalError(`Mỗi sở thích tối đa ${MAX_TAG_LENGTH} ký tự.`);
      return;
    }
    if (isAtLimit) {
      return;
    }
    if (hasTag(trimmed)) {
      setLocalError('Sở thích này đã được chọn.');
      return;
    }
    setLocalError('');
    onChange([...selected, trimmed]);
    setCustomTag('');
  };

  const handleKeyDown = (e) => {
    if (e.key === 'Enter') {
      e.preventDefault();
      handleAddCustom();
    }
  };

  const displayError = error || localError;

  return (
    <div className="space-y-3">
      <div className="flex items-center justify-between gap-2">
        <label className="block text-sm font-medium text-slate-700">
          Sở thích
        </label>
        <span
          className={`text-xs font-semibold ${
            isAtLimit ? 'text-rose-600' : 'text-slate-500'
          }`}
        >
          {selected.length}/{MAX_INTERESTS}
        </span>
      </div>

      {selected.length > 0 && (
        <div className="flex flex-wrap gap-2">
          {selected.map((tag) => (
            <span
              key={tag}
              className="inline-flex items-center gap-1.5 rounded-full bg-rose-600 px-3 py-1 text-xs font-medium text-white shadow-sm"
            >
              <span>{tag}</span>
              <button
                type="button"
                onClick={() => handleToggleTag(tag)}
                aria-label={`Xóa sở thích ${tag}`}
                className="rounded-full p-0.5 hover:bg-rose-700"
              >
                <X className="h-3 w-3" />
              </button>
            </span>
          ))}
        </div>
      )}

      <div className="flex gap-2">
        <input
          type="text"
          value={customTag}
          maxLength={MAX_TAG_LENGTH + 1}
          disabled={isAtLimit}
          onChange={(e) => {
            setLocalError('');
            setCustomTag(e.target.value);
          }}
          onKeyDown={handleKeyDown}
          placeholder={
            isAtLimit
              ? 'Đã đạt tối đa 10 sở thích'
              : 'Nhập sở thích khác (tối đa 30 ký tự)...'
          }
          className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 placeholder-slate-400 focus:border-rose-500 focus:outline-none focus:ring-2 focus:ring-rose-200 disabled:cursor-not-allowed disabled:bg-slate-100"
        />
        <button
          type="button"
          onClick={handleAddCustom}
          disabled={isAtLimit || !customTag.trim()}
          className="inline-flex shrink-0 items-center gap-1 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-sm font-medium text-rose-700 transition hover:bg-rose-100 disabled:cursor-not-allowed disabled:opacity-50"
        >
          <Plus className="h-4 w-4" />
          <span>Thêm</span>
        </button>
      </div>

      <div>
        <p className="mb-2 text-xs text-slate-500">
          Gợi ý nhanh (tối đa {MAX_INTERESTS} sở thích):
        </p>
        <div className="flex flex-wrap gap-1.5">
          {SUGGESTED_INTERESTS.map((tag) => {
            const active = hasTag(tag);
            const disabled = !active && isAtLimit;
            return (
              <button
                key={tag}
                type="button"
                disabled={disabled}
                onClick={() => handleToggleTag(tag)}
                className={`rounded-full border px-3 py-1 text-xs font-medium transition ${
                  active
                    ? 'border-rose-500 bg-rose-50 text-rose-700'
                    : 'border-slate-200 bg-white text-slate-600 hover:border-rose-300 hover:text-rose-600'
                } disabled:cursor-not-allowed disabled:opacity-40`}
              >
                {active ? `✓ ${tag}` : `+ ${tag}`}
              </button>
            );
          })}
        </div>
      </div>

      {displayError && (
        <p className="text-xs font-medium text-rose-600">{displayError}</p>
      )}
    </div>
  );
}
