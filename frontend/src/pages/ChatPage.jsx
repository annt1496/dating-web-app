import ComingSoon from '../components/ComingSoon';

// TV6: thay nội dung file này bằng trang Chat 2 cột (MatchListSidebar, ChatWindow, MessageBubble) dùng useWebSocket.
export default function ChatPage() {
  return (
    <ComingSoon
      title="Tin nhắn"
      owner="TV6 (UI) & TV5 (API/WebSocket)"
      description="Danh sách người đã Match và phòng chat real-time qua WebSocket (typing, đã xem, tải tin cũ)."
      endpoints={[
        'GET /matches',
        'GET /matches/{matchId}/messages',
        'PATCH /matches/{matchId}/messages/read',
        'WS chat:send | chat:typing | chat:read',
      ]}
    />
  );
}
