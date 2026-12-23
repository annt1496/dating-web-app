import { Hammer } from 'lucide-react';

/**
 * Trang giữ chỗ cho các màn hình đang được thành viên phát triển.
 * Thành viên phụ trách chỉ cần thay toàn bộ nội dung file Page của mình, không cần sửa App.jsx.
 */
export default function ComingSoon({ title, owner, description, endpoints = [] }) {
  return (
    <main className="mx-auto max-w-3xl px-4 py-10">
      <div className="rounded-2xl border border-dashed border-rose-200 bg-white p-8 text-center shadow-sm">
        <div className="mx-auto mb-4 flex h-12 w-12 items-center justify-center rounded-2xl bg-rose-50 text-rose-600">
          <Hammer className="h-6 w-6" />
        </div>
        <h1 className="text-2xl font-bold text-slate-900">{title}</h1>
        <p className="mt-2 text-sm text-slate-500">{description}</p>
        <p className="mt-4 inline-block rounded-full bg-rose-50 px-3 py-1 text-xs font-semibold text-rose-700">
          Phụ trách: {owner} — xem docs/TASKS.md
        </p>

        {endpoints.length > 0 && (
          <ul className="mx-auto mt-6 max-w-md space-y-1.5 text-left">
            {endpoints.map((endpoint) => (
              <li key={endpoint} className="rounded-lg bg-slate-50 px-3 py-1.5 font-mono text-xs text-slate-700">
                {endpoint}
              </li>
            ))}
          </ul>
        )}
      </div>
    </main>
  );
}
