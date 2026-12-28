import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState } from 'react';
import { AlertCircle, CheckCircle2, Info, X } from 'lucide-react';

const ToastContext = createContext(null);

const DEFAULT_DURATION_MS = 3500;
const MAX_VISIBLE_TOASTS = 5;

const VARIANT_STYLES = {
  success: {
    container: 'border-emerald-200 bg-emerald-50 text-emerald-900',
    icon: CheckCircle2,
    iconClass: 'text-emerald-600',
  },
  error: {
    container: 'border-red-200 bg-red-50 text-red-900',
    icon: AlertCircle,
    iconClass: 'text-red-600',
  },
  info: {
    container: 'border-sky-200 bg-sky-50 text-sky-900',
    icon: Info,
    iconClass: 'text-sky-600',
  },
};

/**
 * Hệ thống thông báo Toast dùng chung toàn ứng dụng (DATE-4).
 * Các thành viên gọi `const toast = useToast();` rồi dùng `toast.success(...)`, `toast.error(...)`, `toast.info(...)`.
 */
export function ToastProvider({ children }) {
  const [toasts, setToasts] = useState([]);
  const timersRef = useRef(new Map());
  const counterRef = useRef(0);

  const dismiss = useCallback((id) => {
    const timer = timersRef.current.get(id);
    if (timer) {
      clearTimeout(timer);
      timersRef.current.delete(id);
    }
    setToasts((prev) => prev.filter((item) => item.id !== id));
  }, []);

  const show = useCallback(
    (type, message, options = {}) => {
      if (!message) return null;

      const id = `toast_${Date.now()}_${++counterRef.current}`;
      const duration = typeof options.duration === 'number' ? options.duration : DEFAULT_DURATION_MS;
      const variant = VARIANT_STYLES[type] ? type : 'info';

      setToasts((prev) => {
        const next = [...prev, { id, type: variant, message: String(message) }];
        if (next.length > MAX_VISIBLE_TOASTS) {
          const removed = next.shift();
          const oldTimer = timersRef.current.get(removed.id);
          if (oldTimer) {
            clearTimeout(oldTimer);
            timersRef.current.delete(removed.id);
          }
        }
        return next;
      });

      if (duration > 0) {
        const timer = setTimeout(() => dismiss(id), duration);
        timersRef.current.set(id, timer);
      }

      return id;
    },
    [dismiss]
  );

  useEffect(() => {
    const timers = timersRef.current;
    return () => {
      timers.forEach((timer) => clearTimeout(timer));
      timers.clear();
    };
  }, []);

  const api = useMemo(
    () => ({
      show,
      dismiss,
      success: (message, options) => show('success', message, options),
      error: (message, options) => show('error', message, options),
      info: (message, options) => show('info', message, options),
    }),
    [show, dismiss]
  );

  return (
    <ToastContext.Provider value={api}>
      {children}

      {toasts.length > 0 && (
        <div
          aria-live="polite"
          aria-atomic="false"
          className="pointer-events-none fixed inset-x-4 top-4 z-50 flex flex-col gap-2.5 sm:left-auto sm:right-4 sm:w-96"
        >
          {toasts.map((item) => {
            const style = VARIANT_STYLES[item.type] || VARIANT_STYLES.info;
            const Icon = style.icon;
            return (
              <div
                key={item.id}
                role={item.type === 'error' ? 'alert' : 'status'}
                className={`pointer-events-auto flex items-start gap-3 rounded-xl border px-4 py-3 text-sm shadow-lg transition-all ${style.container}`}
              >
                <Icon className={`mt-0.5 h-5 w-5 shrink-0 ${style.iconClass}`} />
                <p className="min-w-0 flex-1 break-words font-medium leading-snug">{item.message}</p>
                <button
                  type="button"
                  onClick={() => dismiss(item.id)}
                  aria-label="Đóng thông báo"
                  className="shrink-0 rounded-md p-0.5 opacity-60 transition hover:bg-black/5 hover:opacity-100"
                >
                  <X className="h-4 w-4" />
                </button>
              </div>
            );
          })}
        </div>
      )}
    </ToastContext.Provider>
  );
}

export function useToast() {
  const ctx = useContext(ToastContext);
  if (!ctx) {
    throw new Error('useToast must be used inside <ToastProvider>');
  }
  return ctx;
}

export default ToastProvider;
