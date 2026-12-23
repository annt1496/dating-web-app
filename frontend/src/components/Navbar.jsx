import { Link, NavLink, useNavigate } from 'react-router-dom';
import { Flame, Heart, Home, LogOut, MessageCircle, Shield, ShieldBan, User } from 'lucide-react';
import { useAuth } from '../context/AuthContext';

const NAV_ITEMS = [
  { to: '/', label: 'Trang chủ', icon: Home, end: true },
  { to: '/discover', label: 'Khám phá', icon: Flame },
  { to: '/chat', label: 'Tin nhắn', icon: MessageCircle },
  { to: '/profile', label: 'Hồ sơ', icon: User },
  { to: '/blocked', label: 'Đã chặn', icon: ShieldBan },
];

const linkClass = ({ isActive }) =>
  `inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium transition ${
    isActive ? 'bg-rose-50 text-rose-700' : 'text-slate-600 hover:bg-slate-100'
  }`;

export default function Navbar() {
  const { user, isAuthenticated, isAdmin, logout } = useAuth();
  const navigate = useNavigate();

  const handleLogout = () => {
    logout();
    navigate('/login');
  };

  const items = isAdmin ? [...NAV_ITEMS, { to: '/admin/reports', label: 'Quản trị', icon: Shield }] : NAV_ITEMS;

  return (
    <header className="sticky top-0 z-30 border-b border-rose-100 bg-white/90 backdrop-blur">
      <div className="mx-auto flex max-w-6xl items-center justify-between gap-3 px-4 py-3">
        <Link to="/" className="flex shrink-0 items-center gap-2 text-lg font-bold text-rose-600">
          <span className="flex h-9 w-9 items-center justify-center rounded-xl bg-rose-500 text-white shadow-sm">
            <Heart className="h-5 w-5 fill-current" />
          </span>
          <span>HeartSync</span>
        </Link>

        {isAuthenticated && (
          <nav className="hidden items-center gap-1 lg:flex">
            {items.map(({ to, label, icon: Icon, end }) => (
              <NavLink key={to} to={to} end={end} className={linkClass}>
                <Icon className="h-4 w-4" />
                <span>{label}</span>
              </NavLink>
            ))}
          </nav>
        )}

        <div className="flex items-center gap-2">
          {isAuthenticated ? (
            <>
              <span className="hidden max-w-[160px] truncate text-sm font-medium text-slate-700 sm:block">
                {user?.profile?.display_name || user?.email}
              </span>
              <button
                type="button"
                onClick={handleLogout}
                className="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 px-3 py-1.5 text-sm font-medium text-slate-700 transition hover:bg-slate-100"
              >
                <LogOut className="h-4 w-4" />
                <span className="hidden sm:inline">Đăng xuất</span>
              </button>
            </>
          ) : (
            <>
              <Link to="/login" className="rounded-lg px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-100">
                Đăng nhập
              </Link>
              <Link
                to="/register"
                className="rounded-lg bg-rose-600 px-4 py-1.5 text-sm font-semibold text-white shadow-sm hover:bg-rose-700"
              >
                Đăng ký
              </Link>
            </>
          )}
        </div>
      </div>

      {/* Thanh điều hướng cuộn ngang cho mobile/tablet */}
      {isAuthenticated && (
        <nav className="flex gap-1 overflow-x-auto border-t border-rose-50 px-3 py-2 lg:hidden">
          {items.map(({ to, label, icon: Icon, end }) => (
            <NavLink key={to} to={to} end={end} className={(state) => `${linkClass(state)} shrink-0`}>
              <Icon className="h-4 w-4" />
              <span>{label}</span>
            </NavLink>
          ))}
        </nav>
      )}
    </header>
  );
}
