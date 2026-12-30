
import { useMemo, useState } from "react";
import { Heart, Sparkles, Users } from "lucide-react";

import SwipeCard from "../components/discovery/SwipeCard";
import FilterPanel from "../components/discovery/FilterPanel";

const mockUsers = [
  {
    id: 1,
    name: "Minh Anh",
    age: 22,
    gender: "female",
    job: "Sinh viên",
    city: "TP. Hồ Chí Minh",
    bio: "Mình thích du lịch, nghe nhạc và khám phá những quán cà phê mới.",
    interests: ["Du lịch", "Âm nhạc", "Cà phê"],
    images: [
      "https://images.unsplash.com/photo-1534528741775-53994a69daeb?w=800",
      "https://images.unsplash.com/photo-1524504388940-b1c1722653e1?w=800",
    ],
  },
  {
    id: 2,
    name: "Hoàng Nam",
    age: 24,
    gender: "male",
    job: "Nhân viên văn phòng",
    city: "Hà Nội",
    bio: "Yêu thể thao, thích đọc sách và đi du lịch vào cuối tuần.",
    interests: ["Thể thao", "Đọc sách", "Du lịch"],
    images: [
      "https://images.unsplash.com/photo-1500648767791-00dcc994a43e?w=800",
      "https://images.unsplash.com/photo-1506794778202-cad84cf45f1d?w=800",
    ],
  },
  {
    id: 3,
    name: "Thu Hà",
    age: 21,
    gender: "female",
    job: "Thiết kế đồ họa",
    city: "Đà Nẵng",
    bio: "Mình thích nghệ thuật, chụp ảnh và những chuyến đi khám phá.",
    interests: ["Nghệ thuật", "Chụp ảnh", "Âm nhạc"],
    images: [
      "https://images.unsplash.com/photo-1529139574466-a303027c1d8b?w=800",
      "https://images.unsplash.com/photo-1524250502761-1ac6f2e30d43?w=800",
    ],
  },
];

const initialFilters = {
  minAge: 18,
  maxAge: 35,
  gender: "all",
  city: "",
};

function DiscoveryPage() {
  const [filters, setFilters] = useState(initialFilters);
  const [seenUsers, setSeenUsers] = useState([]);
  const [message, setMessage] = useState("");

  const filteredUsers = useMemo(() => {
    return mockUsers.filter((user) => {
      const matchesAge =
        user.age >= filters.minAge && user.age <= filters.maxAge;

      const matchesGender =
        filters.gender === "all" || user.gender === filters.gender;

      const matchesCity =
        !filters.city ||
        user.city.toLowerCase().includes(filters.city.toLowerCase());

      const notSeen = !seenUsers.includes(user.id);

      return matchesAge && matchesGender && matchesCity && notSeen;
    });
  }, [filters, seenUsers]);

  const currentUser = filteredUsers[0];

  const handleAction = (action) => {
    if (!currentUser) return;

    setMessage(
      action === "like"
        ? `Bạn đã thích ${currentUser.name}!`
        : action === "superlike"
        ? `Bạn đã siêu thích ${currentUser.name}!`
        : `Bạn đã bỏ qua ${currentUser.name}.`
    );

    setSeenUsers((prev) => [...prev, currentUser.id]);
  };

  const handleReset = () => {
    setFilters(initialFilters);
    setSeenUsers([]);
    setMessage("");
  };

  return (
    <div className="min-h-screen bg-gray-50">
      {/* Header */}
      <header className="border-b border-gray-200 bg-white">
        <div className="mx-auto flex max-w-7xl items-center justify-between px-4 py-4">
          <div className="flex items-center gap-2">
            <Heart className="fill-pink-500 text-pink-500" size={28} />
            <h1 className="text-2xl font-bold text-gray-800">
              Dating App
            </h1>
          </div>

          <div className="flex items-center gap-2 text-sm text-gray-500">
            <Users size={18} />
            <span>Khám phá</span>
          </div>
        </div>
      </header>

      {/* Main content */}
      <main className="mx-auto max-w-7xl px-4 py-8">
        <div className="mb-8 text-center">
          <div className="mb-2 flex items-center justify-center gap-2">
            <Sparkles className="text-pink-500" size={24} />
            <h2 className="text-3xl font-bold text-gray-800">
              Khám phá
            </h2>
          </div>

          <p className="text-gray-500">
            Tìm kiếm và kết nối với những người phù hợp với bạn.
          </p>
        </div>

        <div className="grid grid-cols-1 gap-8 lg:grid-cols-3">
          {/* Filter panel */}
          <aside className="lg:col-span-1">
            <FilterPanel
              filters={filters}
              onChange={setFilters}
              onReset={handleReset}
            />
          </aside>

          {/* Discovery cards */}
          <section className="lg:col-span-2">
            {message && (
              <div className="mb-4 rounded-xl bg-pink-50 p-3 text-center text-sm text-pink-600">
                {message}
              </div>
            )}

            {currentUser ? (
              <SwipeCard
                user={currentUser}
                onPass={() => handleAction("pass")}
                onLike={() => handleAction("like")}
                onSuperLike={() => handleAction("superlike")}
              />
            ) : (
              <div className="rounded-2xl border border-gray-200 bg-white px-6 py-16 text-center shadow-sm">
                <Users className="mx-auto mb-4 text-gray-300" size={48} />

                <h3 className="mb-2 text-xl font-bold text-gray-700">
                  Không còn hồ sơ phù hợp
                </h3>

                <p className="mb-5 text-gray-500">
                  Hãy thay đổi bộ lọc hoặc đặt lại để khám phá thêm.
                </p>

                <button
                  onClick={handleReset}
                  className="rounded-full bg-pink-500 px-6 py-2 font-semibold text-white hover:bg-pink-600"
                >
                  Đặt lại bộ lọc
                </button>
              </div>
            )}
          </section>
        </div>
      </main>
    </div>
  );
}

export default DiscoveryPage;
