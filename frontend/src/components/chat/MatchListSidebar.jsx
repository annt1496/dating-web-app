
import { useMemo } from 'react';
import { MessageCircle, Search } from 'lucide-react';

function formatMessageTime(value) {
  if (!value) return '';

  const date = new Date(value);

  if (Number.isNaN(date.getTime())) return '';

  const now = new Date();
  const isToday = date.toDateString() === now.toDateString();

  if (isToday) {
    return date.toLocaleTimeString('vi-VN', {
      hour: '2-digit',
      minute: '2-digit',
    });
  }

  return date.toLocaleDateString('vi-VN', {
    day: '2-digit',
    month: '2-digit',
  });
}

function MatchItem({ match, selected, onSelect }) {
  const partner = match.partner || {};
  const lastMessage = match.last_message;
  const unreadCount = Number(match.unread_count || 0);

  return (
    <button
      type="button"
      onClick={() => onSelect(match)}
      aria-pressed={selected}
      className={`flex w-full items-center gap-3 border-b border-slate-100 px-4 py-3 text-left transition hover:bg-rose-50 ${
        selected ? 'bg-rose-50' : 'bg-white'
      }`}
    >
      <div className="relative shrink-0">
        {partner.avatar_url ? (
          <img
            src={partner.avatar_url}
            alt={partner.display_name || 'Ảnh đại diện'}
            className="h-12 w-12 rounded-full bg-slate-100 object-cover"
            onError={(event) => {
              event.currentTarget.style.display = 'none';
            }}
          />
        ) : (
          <div className="flex h-12 w-12 items-center justify-center rounded-full bg-rose-100 text-lg font-bold text-rose-600">
            {(partner.display_name || '?').charAt(0).toUpperCase()}
          </div>
        )}
        {partner.last_active_at &&
          Date.now() - new Date(partner.last_active_at).getTime() < 300000 && (
            <span
              className="absolute bottom-0 right-0 h-3 w-3 rounded-full border-2 border-white bg-emerald-500"
              title="Hoạt động gần đây"
            />
          )}
      </div>

      <div className="min-w-0 flex-1">
        <div className="flex items-center justify-between gap-2">
          <h3 className="truncate text-sm font-semibold text-slate-900">
            {partner.display_name || 'Người dùng'}
          </h3>

          <span className="shrink-0 text-xs text-slate-400">
            {formatMessageTime(lastMessage?.created_at || match.matched_at)}
          </span>
        </div>

        <div className="mt-1 flex items-center justify-between gap-2">
          <p className="truncate text-xs text-slate-500">
            {lastMessage?.content || 'Hai bạn đã kết đôi! Hãy bắt đầu trò chuyện.'}
          </p>

          {unreadCount > 0 && (
            <span className="flex h-5 min-w-5 shrink-0 items-center justify-center rounded-full bg-rose-600 px-1.5 text-[10px] font-bold text-white">
              {unreadCount > 99 ? '99+' : unreadCount}
            </span>
          )}
        </div>
      </div>
    </button>
  );
}

export default function MatchListSidebar({
  matches = [],
  selectedId,
  onSelect,
  loading = false,
  search = '',
  onSearch,
}) {
  const filteredMatches = useMemo(() => {
    const keyword = search.trim().toLocaleLowerCase('vi');

    if (!keyword) return matches;

    return matches.filter((match) =>
      (match.partner?.display_name || '')
        .toLocaleLowerCase('vi')
        .includes(keyword)
    );
  }, [matches, search]);

  return (
    <aside className="flex h-full w-full flex-col border-r border-slate-200 bg-white md:w-80 lg:w-96">
      <div className="border-b border-slate-200 p-4">
        <div className="mb-4 flex items-center justify-between">
          <div>
            <h2 className="text-xl font-bold text-slate-900">
              Tin nhắn
            </h2>
            <p className="mt-1 text-xs text-slate-500">
              Những người bạn đã kết đôi
            </p>
          </div>

          <MessageCircle className="h-6 w-6 text-rose-500" />
        </div>

        <div className="relative">
          <Search className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />

          <input
            type="search"
            value={search}
            onChange={(event) => onSearch?.(event.target.value)}
            placeholder="Tìm kiếm cuộc trò chuyện..."
            aria-label="Tìm kiếm cuộc trò chuyện"
            className="w-full rounded-xl border border-slate-200 bg-slate-50 py-2.5 pl-9 pr-3 text-sm outline-none transition focus:border-rose-300 focus:bg-white"
          />
        </div>
      </div>

      <div className="min-h-0 flex-1 overflow-y-auto">
        {loading ? (
          <div className="space-y-4 p-4">
            {[1, 2, 3, 4].map((item) => (
              <div key={item} className="flex animate-pulse items-center gap-3">
                <div className="h-12 w-12 rounded-full bg-slate-200" />
                <div className="flex-1 space-y-2">
                  <div className="h-3 w-2/3 rounded bg-slate-200" />
                  <div className="h-3 w-full rounded bg-slate-100" />
                </div>
              </div>
            ))}
          </div>
        ) : filteredMatches.length === 0 ? (
          <div className="flex flex-col items-center px-5 py-12 text-center">
            <div className="flex h-14 w-14 items-center justify-center rounded-full bg-rose-50">
              <MessageCircle className="h-7 w-7 text-rose-400" />
            </div>

            <p className="mt-4 text-sm font-semibold text-slate-700">
              {matches.length === 0
                ? 'Bạn chưa có cuộc trò chuyện nào'
                : 'Không tìm thấy kết quả'}
            </p>

            <p className="mt-1 text-xs text-slate-400">
              {matches.length === 0
                ? 'Hãy khám phá và kết đôi để bắt đầu trò chuyện nhé!'
                : 'Thử tìm kiếm bằng tên khác.'}
            </p>
          </div>
        ) : (
          filteredMatches.map((match) => (
            <MatchItem
              key={match.match_id}
              match={match}
              selected={String(selectedId) === String(match.match_id)}
              onSelect={onSelect}
            />
          ))
        )}
      </div>
    </aside>
  );
}
