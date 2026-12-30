
import { useCallback, useEffect, useRef, useState } from 'react';
import { AlertCircle, MessageCircle } from 'lucide-react';

import { useAuth } from '../context/AuthContext';
import { discoveryApi, chatApi } from '../services/api';
import { useWebSocket } from '../hooks/useWebSocket';

import MatchListSidebar from '../components/chat/MatchListSidebar';
import ChatWindow from '../components/chat/ChatWindow';

const PAGE_SIZE = 50;

export default function ChatPage() {
  const { user, token } = useAuth();

  const [matches, setMatches] = useState([]);
  const [selectedMatch, setSelectedMatch] = useState(null);
  const [messages, setMessages] = useState([]);

  const [search, setSearch] = useState('');
  const [draft, setDraft] = useState('');

  const [loadingMatches, setLoadingMatches] = useState(true);
  const [loadingMessages, setLoadingMessages] = useState(false);
  const [loadingOlder, setLoadingOlder] = useState(false);
  const [hasOlder, setHasOlder] = useState(false);

  const [typing, setTyping] = useState(false);
  const [notice, setNotice] = useState('');

  const typingTimerRef = useRef(null);
  const selectedMatchRef = useRef(null);

  const selectedMatchId = selectedMatch?.match_id;

  useEffect(() => {
    selectedMatchRef.current = selectedMatch;
  }, [selectedMatch]);

  // Nhận sự kiện từ WebSocket server.
  const handleWebSocketEvent = useCallback((event, payload) => {
    const currentMatch = selectedMatchRef.current;

    if (event === 'chat:message') {
      const incoming = payload;

      if (
        String(incoming.match_id) !==
        String(currentMatch?.match_id)
      ) {
        setMatches((prev) =>
          prev.map((match) =>
            String(match.match_id) === String(incoming.match_id)
              ? {
                  ...match,
                  unread_count:
                    String(incoming.sender_id) === String(user?.id)
                      ? match.unread_count
                      : Number(match.unread_count || 0) + 1,
                  last_message: incoming,
                }
              : match
          )
        );
        return;
      }

      setMessages((prev) => {
        const existingIndex = prev.findIndex(
          (message) =>
            (incoming.id && String(message.id) === String(incoming.id)) ||
            (incoming.client_temp_id &&
              message.client_temp_id === incoming.client_temp_id)
        );

        if (existingIndex !== -1) {
          return prev.map((message, index) =>
            index === existingIndex
              ? { ...incoming, pending: false, failed: false }
              : message
          );
        }

        return [...prev, { ...incoming, pending: false }];
      });

      setMatches((prev) =>
        prev.map((match) =>
          String(match.match_id) === String(incoming.match_id)
            ? { ...match, last_message: incoming }
            : match
        )
      );
    }

    if (event === 'chat:typing') {
      if (
        currentMatch &&
        String(payload.match_id) === String(currentMatch.match_id) &&
        String(payload.user_id) !== String(user?.id)
      ) {
        setTyping(Boolean(payload.is_typing));
      }
    }

    if (event === 'chat:read_receipt') {
      if (
        currentMatch &&
        String(payload.match_id) === String(currentMatch.match_id)
      ) {
        setMessages((prev) =>
          prev.map((message) =>
            String(message.sender_id) === String(user?.id)
              ? { ...message, is_read: true }
              : message
          )
        );
      }
    }

    if (event === 'error') {
      setNotice(payload.message || 'Có lỗi xảy ra khi gửi tin nhắn.');
    }
  }, [user?.id]);

  const { status: wsStatus, sendEvent } = useWebSocket(
    token,
    handleWebSocketEvent
  );

  // Tải danh sách Match.
  const loadMatches = useCallback(async () => {
    try {
      setLoadingMatches(true);

      const response = await discoveryApi.getMatches();
      const list = response.data?.matches || [];

      setMatches(list);

      // Nếu Match đang chọn không còn trong danh sách,
      // đóng cuộc trò chuyện đó.
      setSelectedMatch((current) => {
        if (!current) return null;

        const updated = list.find(
          (item) =>
            String(item.match_id) === String(current.match_id)
        );

        return updated || null;
      });
    } catch (error) {
      setNotice(error.message || 'Không thể tải danh sách Match.');
    } finally {
      setLoadingMatches(false);
    }
  }, []);

  useEffect(() => {
    loadMatches();
  }, [loadMatches]);

  // Tải lịch sử tin nhắn của Match đang chọn.
  const loadMessages = useCallback(async (matchId) => {
    if (!matchId) return;

    try {
      setLoadingMessages(true);
      setMessages([]);
      setHasOlder(false);
      setNotice('');

      const response = await chatApi.getMessages(matchId, {
        limit: PAGE_SIZE,
      });

      const list = response.data?.messages || [];

      setMessages(list);
      setHasOlder(list.length >= PAGE_SIZE);

      // Đánh dấu tin nhắn đã đọc.
      sendEvent('chat:read', {
        match_id: matchId,
      });

      if (wsStatus !== 'connected') {
        await chatApi.markRead(matchId);
      }

      setMatches((prev) =>
        prev.map((match) =>
          String(match.match_id) === String(matchId)
            ? { ...match, unread_count: 0 }
            : match
        )
      );
    } catch (error) {
      setNotice(error.message || 'Không thể tải lịch sử tin nhắn.');
    } finally {
      setLoadingMessages(false);
    }
  }, [sendEvent, wsStatus]);

  useEffect(() => {
    if (selectedMatchId) {
      setDraft('');
      setTyping(false);
      loadMessages(selectedMatchId);
    } else {
      setMessages([]);
    }
  }, [selectedMatchId, loadMessages]);

  // Tải các tin nhắn cũ hơn.
  const loadOlderMessages = async () => {
    if (!selectedMatchId || !messages.length || loadingOlder) return;

    const oldestMessage = messages[0];

    if (!oldestMessage.id) return;

    try {
      setLoadingOlder(true);

      const response = await chatApi.getMessages(selectedMatchId, {
        limit: PAGE_SIZE,
        before_id: oldestMessage.id,
      });

      const olderMessages = response.data?.messages || [];

      setMessages((prev) => {
        const existingIds = new Set(
          prev.map((message) => String(message.id))
        );

        const uniqueOlder = olderMessages.filter(
          (message) => !existingIds.has(String(message.id))
        );

        return [...uniqueOlder, ...prev];
      });

      setHasOlder(olderMessages.length >= PAGE_SIZE);
    } catch (error) {
      setNotice(error.message || 'Không thể tải tin nhắn cũ.');
    } finally {
      setLoadingOlder(false);
    }
  };

  // Gửi trạng thái đang nhập.
  const handleTyping = (isTyping) => {
    if (!selectedMatchId) return;

    if (typingTimerRef.current) {
      clearTimeout(typingTimerRef.current);
    }

    if (isTyping) {
      sendEvent('chat:typing', {
        match_id: selectedMatchId,
        is_typing: true,
      });

      typingTimerRef.current = setTimeout(() => {
        sendEvent('chat:typing', {
          match_id: selectedMatchId,
          is_typing: false,
        });
      }, 1000);
    } else {
      sendEvent('chat:typing', {
        match_id: selectedMatchId,
        is_typing: false,
      });
    }
  };

  // Gửi tin nhắn: ưu tiên WebSocket, dùng REST nếu mất kết nối.
  const handleSendMessage = async (event) => {
    event?.preventDefault();

    const content = draft.trim();

    if (!content || !selectedMatchId) return;

    const tempId = `tmp_${Date.now()}_${Math.random()
      .toString(36)
      .slice(2, 8)}`;

    const optimisticMessage = {
      client_temp_id: tempId,
      match_id: selectedMatchId,
      sender_id: user?.id,
      content,
      message_type: 'text',
      created_at: new Date().toISOString(),
      pending: true,
      is_read: false,
    };

    setMessages((prev) => [...prev, optimisticMessage]);
    setDraft('');
    handleTyping(false);

    setMatches((prev) =>
      prev.map((match) =>
        String(match.match_id) === String(selectedMatchId)
          ? { ...match, last_message: optimisticMessage }
          : match
      )
    );

    const sent = sendEvent('chat:send', {
      match_id: selectedMatchId,
      content,
      message_type: 'text',
      client_temp_id: tempId,
    });

    if (!sent) {
      try {
        await chatApi.sendMessage(selectedMatchId, {
          content,
          message_type: 'text',
        });

        setMessages((prev) =>
          prev.map((message) =>
            message.client_temp_id === tempId
              ? { ...message, pending: false }
              : message
          )
        );

        // Đồng bộ ID và thời gian thực tế từ server.
        const response = await chatApi.getMessages(selectedMatchId, {
          limit: PAGE_SIZE,
        });

        setMessages(response.data?.messages || []);
      } catch (error) {
        setMessages((prev) =>
          prev.map((message) =>
            message.client_temp_id === tempId
              ? { ...message, pending: false, failed: true }
              : message
          )
        );

        setNotice(error.message || 'Gửi tin nhắn thất bại.');
      }
    }
  };

  const handleSelectMatch = (match) => {
    setSelectedMatch(match);
  };

  const handleBack = () => {
    setSelectedMatch(null);
  };

  useEffect(() => {
    return () => {
      if (typingTimerRef.current) {
        clearTimeout(typingTimerRef.current);
      }
    };
  }, []);

  return (
    <main className="mx-auto flex h-[calc(100vh-64px)] max-w-7xl overflow-hidden bg-white shadow-sm">
      <div
        className={`${
          selectedMatch ? 'hidden md:flex' : 'flex'
        } w-full md:w-auto`}
      >
        <MatchListSidebar
          matches={matches}
          selectedId={selectedMatchId}
          onSelect={handleSelectMatch}
          loading={loadingMatches}
          search={search}
          onSearch={setSearch}
        />
      </div>

      <div
        className={`${
          selectedMatch ? 'flex' : 'hidden md:flex'
        } min-w-0 flex-1`}
      >
        <ChatWindow
          match={selectedMatch}
          messages={messages}
          currentUserId={user?.id}
          draft={draft}
          onDraftChange={setDraft}
          onSend={handleSendMessage}
          onTyping={handleTyping}
          typing={typing}
          loading={loadingMessages}
          loadingOlder={loadingOlder}
          hasOlder={hasOlder}
          onLoadOlder={loadOlderMessages}
          wsStatus={wsStatus}
          onBack={handleBack}
          onSafety={() =>
            setNotice('Chức năng báo cáo và chặn sẽ được kết nối ở bước 6.')
          }
        />
      </div>

      {notice && (
        <div
          role="alert"
          className="fixed bottom-5 left-1/2 z-50 flex max-w-[90%] -translate-x-1/2 items-center gap-2 rounded-xl bg-slate-900 px-4 py-3 text-sm text-white shadow-lg"
        >
          <AlertCircle className="h-4 w-4 shrink-0" />
          <span>{notice}</span>
          <button
            type="button"
            onClick={() => setNotice('')}
            className="ml-2 font-bold"
            aria-label="Đóng thông báo"
          >
            ×
          </button>
        </div>
      )}
    </main>
  );
}
