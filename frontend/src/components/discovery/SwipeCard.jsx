
import { useState } from "react";
import {
  Heart,
  X,
  Star,
  MapPin,
  BriefcaseBusiness,
  ChevronLeft,
  ChevronRight,
} from "lucide-react";

function SwipeCard({ user, onPass, onLike, onSuperLike }) {
  const [currentImage, setCurrentImage] = useState(0);

  if (!user) return null;

  const images = user.images || [];

  const nextImage = () => {
    setCurrentImage((prev) =>
      prev === images.length - 1 ? 0 : prev + 1
    );
  };

  const previousImage = () => {
    setCurrentImage((prev) =>
      prev === 0 ? images.length - 1 : prev - 1
    );
  };

  return (
    <div className="w-full max-w-md mx-auto overflow-hidden rounded-3xl bg-white shadow-xl border border-gray-100">
      
      {/* Khu vực hình ảnh */}
      <div className="relative h-[420px] sm:h-[480px] bg-gray-200">
        {images.length > 0 && (
          <img
            src={images[currentImage]}
            alt={user.name}
            className="w-full h-full object-cover"
          />
        )}

        {/* Nút chuyển ảnh */}
        {images.length > 1 && (
          <>
            <button
              onClick={previousImage}
              className="absolute left-3 top-1/2 -translate-y-1/2 p-2 rounded-full bg-black/40 text-white"
              aria-label="Ảnh trước"
            >
              <ChevronLeft size={24} />
            </button>

            <button
              onClick={nextImage}
              className="absolute right-3 top-1/2 -translate-y-1/2 p-2 rounded-full bg-black/40 text-white"
              aria-label="Ảnh tiếp theo"
            >
              <ChevronRight size={24} />
            </button>
          </>
        )}

        {/* Chỉ báo số ảnh */}
        <div className="absolute top-3 left-0 right-0 flex justify-center gap-1 px-3">
          {images.map((_, index) => (
            <div
              key={index}
              className={`h-1 flex-1 rounded-full ${
                index === currentImage ? "bg-white" : "bg-white/40"
              }`}
            />
          ))}
        </div>

        {/* Tên và tuổi */}
        <div className="absolute bottom-0 left-0 right-0 p-5 text-white bg-gradient-to-t from-black/80 to-transparent">
          <h2 className="text-3xl font-bold">
            {user.name}, {user.age}
          </h2>

          <div className="flex items-center gap-2 mt-2 text-sm">
            <BriefcaseBusiness size={16} />
            <span>{user.job}</span>
          </div>

          <div className="flex items-center gap-2 mt-1 text-sm">
            <MapPin size={16} />
            <span>{user.city}</span>
          </div>
        </div>
      </div>

      {/* Thông tin cá nhân */}
      <div className="p-5">
        <h3 className="font-semibold text-gray-800 mb-2">
          Giới thiệu
        </h3>

        <p className="text-gray-600 text-sm leading-relaxed">
          {user.bio}
        </p>

        {/* Sở thích */}
        <div className="flex flex-wrap gap-2 mt-4">
          {(user.interests || []).map((interest, index) => (
            <span
              key={index}
              className="px-3 py-1 rounded-full bg-pink-50 text-pink-600 text-sm"
            >
              {interest}
            </span>
          ))}
        </div>

        {/* Ba nút tương tác */}
        <div className="flex items-center justify-center gap-5 mt-6">
          <button
            onClick={() => onPass?.(user)}
            className="w-14 h-14 rounded-full border border-gray-200 text-gray-500 hover:bg-gray-100 flex items-center justify-center"
            aria-label="Bỏ qua"
          >
            <X size={26} />
          </button>

          <button
            onClick={() => onSuperLike?.(user)}
            className="w-14 h-14 rounded-full bg-blue-500 text-white hover:bg-blue-600 flex items-center justify-center shadow-md"
            aria-label="Siêu thích"
          >
            <Star size={26} />
          </button>

          <button
            onClick={() => onLike?.(user)}
            className="w-14 h-14 rounded-full bg-pink-500 text-white hover:bg-pink-600 flex items-center justify-center shadow-md"
            aria-label="Thích"
          >
            <Heart size={26} />
          </button>
        </div>
      </div>
    </div>
  );
}

export default SwipeCard;
