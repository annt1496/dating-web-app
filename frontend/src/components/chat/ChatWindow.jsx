
import { useEffect, useRef } from 'react';
import {
  ArrowLeft,
  ArrowUp,
  MoreVertical,
  ShieldAlert,
  Wifi,
  WifiOff,
} from 'lucide-react';
import MessageBubble from './MessageBubble';

export default function ChatWindow({
  match,
  messages = [],
  currentUserId,
  draft,
  onDraftChange,
  onSend,
  onTyping,
  typing = false,
  loading = false,
  loadingOlder = false,
  hasOlder = false,
  onLoadOlder,
  wsStatus = 'disconnected',
  onSafety,
  onBack,
}) {
  const bottomRef = useRef(null);
  const messagesRef = useRef(null);

  const partner = match?.partner;

  useEffect(() => {
    bottomRef.current?.scrollIntoView({ behavior: 'smooth' });
  }, [messages, typing]);

  if (!match) {
    return (
      <div className="flex flex-1 flex-col items-center justify-center bg-slate-50 p-6 text-center">
        <div className="flex h-16 w-16 items-center justify-center rounded-full bg-rose-100">
          <ShieldAlert className="h-8 w-8 text-rose-500" />
        </div>
        <h2 className="mt-4 font-semibold text-slate-800">
          Chọn một cuộc trò chuyện
        </h2>
        <p className="mt-1 text-sm text-slate-500">
          Chọn người bạn đã kết đôi để bắt đầu nhắn tin.
        </p>
      </div>
    );
  }

  const handleSubmit = (event) => {
    event.preventDefault();
    if (!draft.trim()) return;
    onSend?.(event);
  };

  return (
    <section className="flex min-h-0 flex-1 flex-col bg-slate-50">
      <header className="flex items-center justify-between border-b border-slate-200 bg-white px-4 py-3">
        <div className="flex min-w-0 items-center gap-2">
          <button
            type="button"
            onClick={onBack}
            className="rounded-full p-2 text-slate-500 hover:bg-slate-100 md:hidden"
            aria-label="Quay lại danh sách"
          >
            <ArrowLeft className="h-5 w-5" />
          </button>

          <div className="flex min-w-0 items-center gap-3">
            {partner?.avatar_url ? (
              <img
                src={partner.avatar_url}
                alt=""
                className="h-10 w-10 rounded-full object-cover"
              />
            ) : (
              <div className="flex h-10 w-10 items-center justify-center rounded-full bg-rose-100 font-bold text-rose-600">
                {(partner?.display_name || '?').charAt(0)}
              </div>
            )}

            <div className="min-w-0">
              <h2 className="truncate text-sm font-bold text-slate-900">
                {partner?.display_name || 'Người dùng'}
              </h2>
              <div className="flex items-center gap-1 text-xs text-slate-400">
                {typing ? (
                  <span className="text-rose-500">Đang nhập...</span>
                ) : wsStatus === 'connected' ? (
                  <>
                    <Wifi className="h-3 w-3 text-emerald-500" />
                    Đã kết nối
                  </>
                ) : (
                  <>
                    <WifiOff className="h-3 w-3" />
                    Đang kết nối lại...
                  </>
                )}
              </div>
            </div>
          </div>
        </div>

        <button
          type="button"
          onClick={onSafety}
          className="rounded-full p-2 text-slate-500 transition hover:bg-rose-50 hover:text-rose-600"
          aria-label="Tùy chọn an toàn"
          title="Báo cáo hoặc chặn"
        >
          <MoreVertical className="h-5 w-5" />
        </button>
      </header>

      <div
        ref={messagesRef}
        className="flex min-h-0 flex-1 flex-col overflow-y-auto p-4"
      >
        {hasOlder && (
          <button
            type="button"
            onClick={onLoadOlder}
            disabled={loadingOlder}
            className="mx-auto mb-4 rounded-full border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-500 hover:bg-slate-100 disabled:opacity-50"
          >
            {loadingOlder ? 'Đang tải...' : 'Tải tin nhắn cũ hơn'}
          </button>
        )}

        {loading ? (
          <div className="py-10 text-center text-sm text-slate-400">
            Đang tải tin nhắn...
          </div>
        ) : messages.length === 0 ? (
          <div className="m-auto py-10 text-center">
            <p className="text-sm font-medium text-slate-600">
              Chưa có tin nhắn nào.
            </p>
            <p className="mt-1 text-xs text-slate-400">
              Hãy gửi lời chào đầu tiên nhé!
            </p>
          </div>
        ) : (
          <div className="mt-auto space-y-3">
            {messages.map((message, index) => {
              const isMine =
                String(message.sender_id) === String(currentUserId);

              return (
                <MessageBubble
                  key={
                    message.id ||
                    message.client_temp_id ||
                    `${message.created_at}-${index}`
                  }
                  message={message}
                  isMine={isMine}
                />
              );
            })}
          </div>
        )}

        {typing && (
          <p className="mt-3 text-xs italic text-slate-400">
            {partner?.display_name || 'Đối phương'} đang nhập...
          </p>
        )}

        <div ref={bottomRef} />
      </div>

      <form
        onSubmit={handleSubmit}
        className="flex items-center gap-2 border-t border-slate-200 bg-white p-3"
      >
        <input
          type="text"
          value={draft}
          onChange={(event) => {
            onDraftChange?.(event.target.value);
            onTyping?.(Boolean(event.target.value.trim()));
          }}
          placeholder="Nhập tin nhắn..."
          maxLength={2000}
          className="min-w-0 flex-1 rounded-full border border-slate-200 bg-slate-50 px-4 py-3 text-sm outline-none transition focus:border-rose-300 focus:bg-white"
          aria-label="Nội dung tin nhắn"
        />

        <button
          type="submit"
          disabled={!draft.trim()}
          className="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-rose-600 text-white transition hover:bg-rose-700 disabled:cursor-not-allowed disabled:opacity-40"
          aria-label="Gửi tin nhắn"
        >
          <ArrowUp className="h-5 w-5" />
        </button>
      </form>
    </section>
  );
}
