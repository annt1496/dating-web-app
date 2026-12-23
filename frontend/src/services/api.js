import axios from 'axios';

/*
 * Axios client dùng chung cho toàn bộ frontend.
 * QUY ƯỚC NHÓM: File này do Nhóm trưởng (TV1) quản lý. Tất cả hàm gọi API trong docs/API_SPEC.md
 * đã được khai báo sẵn bên dưới -> các thành viên chỉ import và dùng, không cần sửa file này.
 */

const API_BASE_URL = import.meta.env.VITE_API_URL || 'http://localhost:8000/api/v1';

export const TOKEN_STORAGE_KEY = 'dating_jwt_token';
export const AUTH_UNAUTHORIZED_EVENT = 'auth:unauthorized';

// Không đặt Content-Type mặc định: Axios tự dùng application/json cho object,
// và để trình duyệt tự sinh "multipart/form-data; boundary=..." khi body là FormData.
const api = axios.create({
  baseURL: API_BASE_URL,
  timeout: 15000,
});

api.interceptors.request.use((config) => {
  const token = localStorage.getItem(TOKEN_STORAGE_KEY);
  if (token) {
    config.headers.Authorization = `Bearer ${token}`;
  }
  return config;
});

const AUTH_ENDPOINTS_WITHOUT_SESSION = ['/auth/login', '/auth/register'];

// Chuẩn hóa lỗi để UI luôn nhận { status, code, message, details }
api.interceptors.response.use(
  (response) => response.data,
  (error) => {
    const status = error.response?.status || 0;
    const serverError = error.response?.data?.error;
    const url = error.config?.url || '';

    // Token hết hạn/không hợp lệ -> xóa token và báo cho AuthContext cập nhật UI ngay (không cần F5)
    if (status === 401 && !AUTH_ENDPOINTS_WITHOUT_SESSION.some((path) => url.includes(path))) {
      localStorage.removeItem(TOKEN_STORAGE_KEY);
      window.dispatchEvent(new Event(AUTH_UNAUTHORIZED_EVENT));
    }

    return Promise.reject({
      status,
      code: serverError?.code || (status ? 'UNKNOWN_ERROR' : 'NETWORK_ERROR'),
      message:
        serverError?.message ||
        (status ? `Yêu cầu thất bại (HTTP ${status})` : 'Không thể kết nối tới máy chủ API. Hãy kiểm tra PHP server (port 8000).'),
      details: serverError?.details || {},
    });
  }
);

export const authApi = {
  register: (payload) => api.post('/auth/register', payload),
  login: (payload) => api.post('/auth/login', payload),
  me: () => api.get('/auth/me'),
};

// TV2
export const profileApi = {
  getMe: () => api.get('/profiles/me'),
  updateMe: (payload) => api.put('/profiles/me', payload),
  getById: (userId) => api.get(`/profiles/${userId}`),
  /** @param {FormData} formData field `photo` (File) và `is_primary` ('0' | '1') */
  uploadPhoto: (formData, onUploadProgress) => api.post('/photos', formData, { onUploadProgress }),
  setPrimaryPhoto: (photoId) => api.patch(`/photos/${photoId}/primary`),
  deletePhoto: (photoId) => api.delete(`/photos/${photoId}`),
};

// TV3 / TV4
export const discoveryApi = {
  getCandidates: (params) => api.get('/discovery', { params }),
  swipe: (payload) => api.post('/swipes', payload),
  getMatches: () => api.get('/matches'),
  unmatch: (matchId) => api.delete(`/matches/${matchId}`),
};

// TV5 / TV6
export const chatApi = {
  getMessages: (matchId, params) => api.get(`/matches/${matchId}/messages`, { params }),
  sendMessage: (matchId, payload) => api.post(`/matches/${matchId}/messages`, payload),
  markRead: (matchId) => api.patch(`/matches/${matchId}/messages/read`),
};

// TV1 (Backend) / TV6 (UI)
export const safetyApi = {
  getBlocks: () => api.get('/blocks'),
  blockUser: (payload) => api.post('/blocks', payload),
  unblockUser: (blockedId) => api.delete(`/blocks/${blockedId}`),
  reportUser: (payload) => api.post('/reports', payload),
};

// TV1
export const adminApi = {
  getReports: (params) => api.get('/admin/reports', { params }),
  updateReport: (reportId, payload) => api.patch(`/admin/reports/${reportId}`, payload),
};

export default api;
