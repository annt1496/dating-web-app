
import { useEffect, useState } from "react";
import {
  SlidersHorizontal,
  RotateCcw,
  ChevronDown,
  ChevronUp,
} from "lucide-react";

function FilterPanel({ filters, onChange, onReset, onApply }) {
  const [isOpen, setIsOpen] = useState(true);
  const [draft, setDraft] = useState(filters);

  useEffect(() => {
    setDraft(filters);
  }, [filters]);

  const handleChange = (field, value) => {
    setDraft((prev) => ({
      ...prev,
      [field]: value,
    }));
  };

  const handleApply = () => {
    const params = {
      min_age: Number(draft.minAge),
      max_age: Number(draft.maxAge),
      gender: draft.gender,
      city: draft.city.trim(),
    };

    onChange?.(draft);
    onApply?.(params);
  };

  const handleReset = () => {
    onReset?.();
  };

  return (
    <div className="w-full rounded-2xl border border-gray-200 bg-white p-4 shadow-sm sm:p-5">
      <button
        type="button"
        onClick={() => setIsOpen((prev) => !prev)}
        className="flex w-full items-center justify-between"
        aria-expanded={isOpen}
      >
        <div className="flex items-center gap-2">
          <SlidersHorizontal size={20} className="text-pink-500" />
          <h2 className="text-lg font-bold text-gray-800">
            Bộ lọc tìm kiếm
          </h2>
        </div>

        {isOpen ? <ChevronUp size={20} /> : <ChevronDown size={20} />}
      </button>

      {isOpen && (
        <div className="mt-5">
          <div className="mb-5">
            <label className="mb-2 block text-sm font-semibold text-gray-700">
              Độ tuổi
            </label>

            <div className="flex gap-3">
              <input
                type="number"
                min="18"
                max={draft.maxAge}
                value={draft.minAge}
                onChange={(e) =>
                  handleChange("minAge", Number(e.target.value))
                }
                className="w-1/2 min-w-0 rounded-lg border border-gray-300 p-2 outline-none focus:border-pink-500"
                placeholder="Tuổi nhỏ nhất"
              />

              <input
                type="number"
                min={draft.minAge}
                max="100"
                value={draft.maxAge}
                onChange={(e) =>
                  handleChange("maxAge", Number(e.target.value))
                }
                className="w-1/2 min-w-0 rounded-lg border border-gray-300 p-2 outline-none focus:border-pink-500"
                placeholder="Tuổi lớn nhất"
              />
            </div>
          </div>

          <div className="mb-5">
            <label className="mb-2 block text-sm font-semibold text-gray-700">
              Giới tính
            </label>

            <select
              value={draft.gender}
              onChange={(e) => handleChange("gender", e.target.value)}
              className="w-full rounded-lg border border-gray-300 bg-white p-2 outline-none focus:border-pink-500"
            >
              <option value="all">Tất cả</option>
              <option value="male">Nam</option>
              <option value="female">Nữ</option>
              <option value="non_binary">Non-binary</option>
              <option value="other">Khác</option>
            </select>
          </div>

          <div className="mb-5">
            <label className="mb-2 block text-sm font-semibold text-gray-700">
              Thành phố
            </label>

            <input
              type="text"
              value={draft.city}
              onChange={(e) => handleChange("city", e.target.value)}
              placeholder="Nhập thành phố..."
              className="w-full rounded-lg border border-gray-300 p-2 outline-none focus:border-pink-500"
            />
          </div>

          <div className="flex flex-col gap-2 sm:flex-row">
            <button
              type="button"
              onClick={handleApply}
              className="flex-1 rounded-lg bg-pink-500 px-4 py-2 font-semibold text-white hover:bg-pink-600"
            >
              Áp dụng
            </button>

            <button
              type="button"
              onClick={handleReset}
              className="flex items-center justify-center gap-2 rounded-lg border border-gray-300 px-4 py-2 text-gray-600 hover:bg-gray-50"
            >
              <RotateCcw size={15} />
              Đặt lại
            </button>
          </div>
        </div>
      )}
    </div>
  );
}

export default FilterPanel;
