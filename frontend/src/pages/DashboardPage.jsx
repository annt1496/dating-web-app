import { useCallback, useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { Flame, MapPin, MessageCircle, ShieldCheck, UserCheck, Wifi, WifiOff } from 'lucide-react';
import { useAuth } from '../context/AuthContext';
import { useWebSocket } from '../hooks/useWebSocket';
import { discoveryApi } from '../services/api';

const WS_LABELS = {
  connected: { text: 'WebSocket: Connected', color: 'text-emerald-700', ok: true },
  connecting: { text: 'WebSocket: Đang kết nối...', color: 'text-amber-700', ok: false },
  unauthorized: { text: 'WebSocket: Token không hợp lệ', color: 'text-red-700', ok: false },
  disconnected: { text: 'WebSocket: Chưa bật server.php', color: 'text-amber-700', ok: false },
};

export default function DashboardPage() {
  const { user, token } = useAuth();
  const [matches, setMatches] = useState([]);
  const [matchesError, setMatchesError] = useState('');
  const [wsNotice, setWsNotice] = useState('');

  const handleWsEvent = useCallback((event, payload) => {
    if (event === 'auth:connected') {
      setWsNotice(`Đã kết nối WebSocket (User #${payload.user_id})`);
    } else if (event === 'chat:message') {
      setWsNotice(`Tin nhắn mới từ User #${payload.sender_id}: "${payload.content}"`);
    }
  }, []);

  const { status: wsStatus } = useWebSocket(token, handleWsEvent);

  useEffect(() => {
    let active = true;
    discoveryApi
      .getMatches()
      .then((res) => {
        if (active) {
          setMatches(res.data?.matches || []);
          setMatchesError('');
        }
      })
      .catch((err) => {
        if (active) {
          setMatchesError(err.message || 'Không tải được danh sách Match');
        }
      });
    return () => {
      active = false;
    };
  }, []);

  const profile = user?.profile || {};
  const primaryPhoto = user?.photos?.find((p) => p.is_primary) || user?.photos?.[0];
  const wsMeta = WS_LABELS[wsStatus] || WS_LABELS.disconnected;

  return (
    <main className="mx-auto max-w-6xl px-4 py-8">
      {/* Status Banner */}
      <div className="mb-6 flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-rose-100 bg-white p-5 shadow-sm">
        <div>
          <h1 className="text-xl font-bold text-slate-900">
            Xin chào, {profile.display_name || user?.email}!
          </h1>
          <p className="mt-1 text-sm text-slate-500">
            Nền tảng Auth, Database & WebSocket đã sẵn sàng cho 6 thành viên phát triển song song.
          </p>
        </div>

        <div className="flex items-center gap-2 rounded-full border border-slate-200 bg-slate-50 px-3.5 py-1.5 text-xs font-medium">
          {wsMeta.ok ? (
            <Wifi className="h-4 w-4 text-emerald-600" />
          ) : (
            <WifiOff className="h-4 w-4 text-amber-600" />
          )}
          <span className={wsMeta.color}>{wsMeta.text}</span>
        </div>
      </div>

      {wsNotice && (
        <div className="mb-6 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-sm text-emerald-800">
          {wsNotice}
        </div>
      )}

      <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
        {/* Profile Card */}
        <section className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
          <div className="flex items-center gap-4">
            <img
              src={
                primaryPhoto?.image_url ||
                'https://images.unsplash.com/photo-1535713875002-d1d0cf377fde?w=300&auto=format&fit=crop'
              }
              alt={profile.display_name || 'Avatar'}
              className="h-20 w-20 rounded-2xl object-cover ring-2 ring-rose-100"
            />
            <div>
              <h2 className="text-lg font-bold text-slate-900">
                {profile.display_name} {profile.age ? `(${profile.age})` : ''}
              </h2>
              <p className="flex items-center gap-1 text-sm text-slate-500">
                <MapPin className="h-3.5 w-3.5" />
                {profile.city || 'Chưa cập nhật khu vực'}
              </p>
              <span className="mt-1 inline-block rounded-full bg-rose-50 px-2.5 py-0.5 text-xs font-medium text-rose-700">
                Tìm kiếm: {profile.looking_for}
              </span>
            </div>
          </div>

          <p className="mt-4 text-sm text-slate-600">
            {profile.bio || 'Chưa có mô tả bản thân. Cập nhật tại trang Hồ sơ (PUT /api/v1/profiles/me).'}
          </p>

          {Array.isArray(profile.interests) && profile.interests.length > 0 && (
            <div className="mt-4 flex flex-wrap gap-2">
              {profile.interests.map((tag) => (
                <span
                  key={tag}
                  className="rounded-lg bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-700"
                >
                  {tag}
                </span>
              ))}
            </div>
          )}

          <Link
            to="/profile"
            className="mt-5 inline-flex items-center text-xs font-semibold text-rose-600 hover:underline"
          >
            Chỉnh sửa hồ sơ & ảnh →
          </Link>
        </section>

        {/* Matches List (API_SPEC.md format: partner + last_message + unread_count) */}
        <section className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
          <div className="mb-4 flex items-center justify-between">
            <h2 className="flex items-center gap-2 text-base font-bold text-slate-900">
              <MessageCircle className="h-5 w-5 text-rose-500" />
              <span>Danh sách Match ({matches.length})</span>
            </h2>
            <Link to="/chat" className="text-xs font-semibold text-rose-600 hover:underline">
              Mở Chat →
            </Link>
          </div>

          {matchesError ? (
            <p className="rounded-xl bg-red-50 p-4 text-sm text-red-700">{matchesError}</p>
          ) : matches.length === 0 ? (
            <p className="rounded-xl bg-slate-50 p-4 text-sm text-slate-500">
              Bạn chưa có Match nào. Hãy quẹt thẻ ở mục Khám phá hoặc đăng nhập tài khoản mẫu{' '}
              <code>minh.nguyen@example.com</code> để xem 2 Match có sẵn.
            </p>
          ) : (
            <ul className="space-y-3">
              {matches.map((m) => (
                <li
                  key={m.match_id}
                  className="flex items-center gap-3 rounded-xl border border-slate-100 p-3 transition hover:bg-rose-50/50"
                >
                  <img
                    src={
                      m.partner?.avatar_url ||
                      'https://images.unsplash.com/photo-1494790108377-be9c29b29330?w=200&auto=format&fit=crop'
                    }
                    alt={m.partner?.display_name || 'Partner'}
                    className="h-11 w-11 shrink-0 rounded-full object-cover"
                  />
                  <div className="min-w-0 flex-1">
                    <div className="flex items-center justify-between gap-2">
                      <p className="truncate text-sm font-semibold text-slate-900">
                        {m.partner?.display_name}
                      </p>
                      {m.unread_count > 0 && (
                        <span className="inline-flex h-5 min-w-[20px] items-center justify-center rounded-full bg-rose-600 px-1.5 text-[11px] font-bold text-white">
                          {m.unread_count}
                        </span>
                      )}
                    </div>
                    <p className="truncate text-xs text-slate-500">
                      {m.last_message?.content || `Match #${m.match_id} — Hãy gửi lời chào!`}
                    </p>
                  </div>
                </li>
              ))}
            </ul>
          )}
        </section>

        {/* MVP Roadmap Cards for 6-member Team */}
        <section className="space-y-3 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
          <h2 className="text-base font-bold text-slate-900">Lối tắt 4 phân hệ MVP (6 thành viên)</h2>
          <Link to="/profile" className="block rounded-xl bg-rose-50 p-3.5 text-xs text-rose-900 transition hover:bg-rose-100/70">
            <p className="flex items-center gap-1.5 font-semibold">
              <UserCheck className="h-4 w-4" /> TV2 — Profile & Cloudinary
            </p>
            <p className="mt-1 text-rose-700">
              Hoàn thiện form chỉnh sửa hồ sơ & quản lý album ảnh (tối đa 6 ảnh Cloudinary).
            </p>
          </Link>
          <Link to="/discover" className="block rounded-xl bg-amber-50 p-3.5 text-xs text-amber-900 transition hover:bg-amber-100/70">
            <p className="flex items-center gap-1.5 font-semibold">
              <Flame className="h-4 w-4" /> TV3 (BE) & TV4 (FE) — Discovery & Matching
            </p>
            <p className="mt-1 text-amber-700">
              Bộ lọc gợi ý, quẹt thẻ Like/Pass/Super Like và tự động tạo Match khi thích nhau.
            </p>
          </Link>
          <Link to="/chat" className="block rounded-xl bg-sky-50 p-3.5 text-xs text-sky-900 transition hover:bg-sky-100/70">
            <p className="flex items-center gap-1.5 font-semibold">
              <MessageCircle className="h-4 w-4" /> TV5 (BE) & TV6 (FE) — Chat Real-time & Safety UI
            </p>
            <p className="mt-1 text-sky-700">
              Phòng chat 2 cột WebSocket, typing/đã xem, cùng Modal chặn & tố cáo.
            </p>
          </Link>
          <Link to="/blocked" className="block rounded-xl bg-slate-100 p-3.5 text-xs text-slate-800 transition hover:bg-slate-200/70">
            <p className="flex items-center gap-1.5 font-semibold">
              <ShieldCheck className="h-4 w-4" /> TV1 (Nhóm trưởng) — Core, Safety BE & Admin
            </p>
            <p className="mt-1 text-slate-600">
              API Block/Report, trang duyệt tố cáo Admin và giữ cổng merge nhánh <code>develop</code>.
            </p>
          </Link>
        </section>
      </div>
    </main>
  );
}
