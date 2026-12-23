import { useCallback, useEffect, useRef, useState } from 'react';

const WS_BASE_URL = import.meta.env.VITE_WS_URL || 'ws://localhost:8080';
const HEARTBEAT_INTERVAL_MS = 25000;
const RECONNECT_DELAY_MS = 4000;
const WS_CLOSE_UNAUTHORIZED = 4001;

/**
 * Kết nối Ratchet WebSocket Server bằng JWT (xem docs/API_SPEC.md mục WebSocket).
 * Phụ trách mở rộng: TV6.
 *
 * @param {string|null} token JWT
 * @param {(event: string, payload: any) => void} onEvent callback cho mọi event server gửi về
 * @returns {{ status: 'disconnected'|'connecting'|'connected'|'unauthorized', sendEvent: (event: string, payload?: object) => boolean }}
 */
export function useWebSocket(token, onEvent) {
  const socketRef = useRef(null);
  const onEventRef = useRef(onEvent);
  const [status, setStatus] = useState('disconnected');

  useEffect(() => {
    onEventRef.current = onEvent;
  }, [onEvent]);

  useEffect(() => {
    if (!token) {
      setStatus('disconnected');
      return undefined;
    }

    let disposed = false;
    let reconnectTimer = null;
    let heartbeatTimer = null;

    const stopHeartbeat = () => {
      if (heartbeatTimer) clearInterval(heartbeatTimer);
      heartbeatTimer = null;
    };

    const connect = () => {
      if (disposed) return;
      setStatus('connecting');

      const ws = new WebSocket(`${WS_BASE_URL}?token=${encodeURIComponent(token)}`);
      socketRef.current = ws;

      ws.onopen = () => {
        if (disposed) return;
        setStatus('connected');
        // Heartbeat giữ kết nối, tránh proxy/OS đóng socket idle
        heartbeatTimer = setInterval(() => {
          if (ws.readyState === WebSocket.OPEN) {
            ws.send(JSON.stringify({ event: 'ping', payload: {} }));
          }
        }, HEARTBEAT_INTERVAL_MS);
      };

      ws.onmessage = (msgEvent) => {
        let parsed;
        try {
          parsed = JSON.parse(msgEvent.data);
        } catch {
          return; // bỏ qua frame không phải JSON
        }
        if (parsed?.event && parsed.event !== 'pong' && onEventRef.current) {
          onEventRef.current(parsed.event, parsed.payload || {});
        }
      };

      ws.onclose = (closeEvent) => {
        stopHeartbeat();
        if (disposed) return;

        // Token sai/hết hạn: không reconnect vô hạn
        if (closeEvent.code === WS_CLOSE_UNAUTHORIZED) {
          setStatus('unauthorized');
          return;
        }

        setStatus('disconnected');
        reconnectTimer = setTimeout(connect, RECONNECT_DELAY_MS);
      };

      ws.onerror = () => {
        // onclose sẽ được gọi ngay sau đó và xử lý reconnect
      };
    };

    connect();

    return () => {
      disposed = true;
      stopHeartbeat();
      if (reconnectTimer) clearTimeout(reconnectTimer);
      if (socketRef.current) {
        socketRef.current.close();
        socketRef.current = null;
      }
    };
  }, [token]);

  const sendEvent = useCallback((event, payload = {}) => {
    const ws = socketRef.current;
    if (ws && ws.readyState === WebSocket.OPEN) {
      ws.send(JSON.stringify({ event, payload }));
      return true;
    }
    return false;
  }, []);

  return { status, sendEvent };
}
