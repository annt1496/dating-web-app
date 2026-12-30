
import { Check, CheckCheck, Clock } from 'lucide-react';

function formatTime(value) {
  if (!value) return '';

  const date = new Date(value);

  if (Number.isNaN(date.getTime())) return '';

  return date.toLocaleTimeString('vi-VN', {
    hour: '2-digit',
    minute: '2-digit',
  });
}

export default function MessageBubble({
  message,
  isMine = false,
}) {
  const isPending = Boolean(message.pending);
  const isRead = Boolean(message.is_read);
  const isFailed = Boolean(message.failed);

  return (
    <div
      className={`flex w-full ${
        isMine ? 'justify-end' : 'justify-start'
      }`}
    >
      <div
        className={`max-w-[80%] rounded-2xl px-4 py-2.5 shadow-sm sm:max-w-[70%] ${
          isMine
            ? 'rounded-br-sm bg-rose-600 text-white'
            : 'rounded-bl-sm border border-slate-200 bg-white text-slate-800'
        }`}
      >
        <p className="whitespace-pre-wrap break-words text-sm leading-relaxed">
          {message.content || ''}
        </p>

        <div
          className={`mt-1 flex items-center justify-end gap-1.5 text-[10px] ${
            isMine ? 'text-rose-100' : 'text-slate-400'
          }`}
        >
          <span>{formatTime(message.created_at)}</span>

          {isMine && (
            <>
              {isFailed ? (
                <span className="font-semibold text-red-200">
                  Gửi thất bại
                </span>
              ) : isPending ? (
                <span className="inline-flex items-center gap-1">
                  <Clock className="h-3 w-3" />
                  Đang gửi
                </span>
              ) : isRead ? (
                <CheckCheck
                  className="h-3.5 w-3.5"
                  aria-label="Đã đọc"
                  title="Đã đọc"
                />
              ) : (
                <Check
                  className="h-3.5 w-3.5"
                  aria-label="Đã gửi"
                  title="Đã gửi"
                />
              )}
            </>
          )}
        </div>
      </div>
    </div>
  );
}
