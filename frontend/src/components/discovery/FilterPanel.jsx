
import { SlidersHorizontal, RotateCcw } from "lucide-react";

function FilterPanel({ filters, onChange, onReset }) {
  const handleChange = (field, value) => {
    onChange?.({
      ...filters,
      [field]: value,
    });
  };

  return (
    <div className="w-full rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
      <div className="mb-5 flex items-center justify-between">
        <div className="flex items-center gap-2">
          <SlidersHorizontal size={20} className="text-pink-500" />
          <h2 className="text-lg font-bold text-gray-800">
            Bộ lọc tìm kiếm
          </h2>
        </div>

        <button
          type="button"
          onClick={onReset}
          className="flex items-center gap-1 text-sm text-gray-500 hover:text-pink-500"
        >
          <RotateCcw size={15} />
          Đặt lại
        </button>
      </div>

      {/* Độ tuổi */}
      <div className="mb-5">
        <label className="mb-2 block text-sm font-semibold text-gray-700">
          Độ tuổi: {filters.minAge} - {filters.maxAge}
        </label>

        <div className="flex gap-3">
          <input
            type="number"
            min="18"
            max={filters.maxAge}
            value={filters.minAge}
            onChange={(e) =>
              handleChange("minAge", Number(e.target.value))
            }
            className="w-1/2 rounded-lg border border-gray-300 p-2 outline-none focus:border-pink-500"
            placeholder="Tuổi nhỏ nhất"
          />

          <input
            type="number"
            min={filters.minAge}
            max="100"
            value={filters.maxAge}
            onChange={(e) =>
              handleChange("maxAge", Number(e.target.value))
            }
            className="w-1/2 rounded-lg border border-gray-300 p-2 outline-none focus:border-pink-500"
            placeholder="Tuổi lớn nhất"
          />
        </div>
      </div>

      {/* Giới tính */}
      <div className="mb-5">
        <label className="mb-2 block text-sm font-semibold text-gray-700">
          Giới tính
        </label>

        <select
          value={filters.gender}
          onChange={(e) => handleChange("gender", e.target.value)}
          className="w-full rounded-lg border border-gray-300 bg-white p-2 outline-none focus:border-pink-500"
        >
          <option value="all">Tất cả</option>
          <option value="male">Nam</option>
          <option value="female">Nữ</option>
          <option value="other">Khác</option>
        </select>
      </div>

      {/* Thành phố */}
      <div className="mb-2">
        <label className="mb-2 block text-sm font-semibold text-gray-700">
          Thành phố
        </label>

        <input
          type="text"
          value={filters.city}
          onChange={(e) => handleChange("city", e.target.value)}
          placeholder="Nhập thành phố..."
          className="w-full rounded-lg border border-gray-300 p-2 outline-none focus:border-pink-500"
        />
      </div>
    </div>
  );
}

export default FilterPanel;
