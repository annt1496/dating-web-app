import { BrowserRouter, Navigate, Route, Routes } from 'react-router-dom';
import Navbar from './components/Navbar';
import ProtectedRoute from './components/ProtectedRoute';
import { ToastProvider } from './components/Toast';
import { AuthProvider } from './context/AuthContext';
import AdminReportsPage from './pages/AdminReportsPage';
import BlockedUsersPage from './pages/BlockedUsersPage';
import ChatPage from './pages/ChatPage';
import DashboardPage from './pages/DashboardPage';
import DiscoveryPage from './pages/DiscoveryPage';
import LoginPage from './pages/LoginPage';
import ProfilePage from './pages/ProfilePage';
import RegisterPage from './pages/RegisterPage';

/*
 * QUY ƯỚC NHÓM: File này do Nhóm trưởng (TV1) quản lý. Mọi route đã được khai báo sẵn,
 * thành viên chỉ cần phát triển file Page tương ứng (xem docs/TASKS.md).
 */
const protectedRoutes = [
  { path: '/', element: <DashboardPage /> },
  { path: '/discover', element: <DiscoveryPage /> },
  { path: '/chat', element: <ChatPage /> },
  { path: '/profile', element: <ProfilePage /> },
  { path: '/blocked', element: <BlockedUsersPage /> },
];

export default function App() {
  return (
    <ToastProvider>
      <AuthProvider>
        <BrowserRouter>
          <div className="min-h-screen bg-slate-50">
            <Navbar />
            <Routes>
              {protectedRoutes.map(({ path, element }) => (
                <Route key={path} path={path} element={<ProtectedRoute>{element}</ProtectedRoute>} />
              ))}
              <Route
                path="/admin/reports"
                element={
                  <ProtectedRoute adminOnly>
                    <AdminReportsPage />
                  </ProtectedRoute>
                }
              />
              <Route path="/login" element={<LoginPage />} />
              <Route path="/register" element={<RegisterPage />} />
              <Route path="*" element={<Navigate to="/" replace />} />
            </Routes>
          </div>
        </BrowserRouter>
      </AuthProvider>
    </ToastProvider>
  );
}
