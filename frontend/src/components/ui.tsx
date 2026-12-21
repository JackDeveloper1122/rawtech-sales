import { useEffect, useRef, useState, type ReactNode } from 'react';
import { initials } from '../lib/format';
import { useAuth } from '../state/auth';

export function PageHeader({ title, right }: { title: string; right?: ReactNode }) {
  const { user, logout } = useAuth();
  const [open, setOpen] = useState(false);
  const ref = useRef<HTMLDivElement>(null);

  useEffect(() => {
    if (!open) return;
    const close = (e: MouseEvent) => { if (!ref.current?.contains(e.target as Node)) setOpen(false); };
    document.addEventListener('mousedown', close);
    return () => document.removeEventListener('mousedown', close);
  }, [open]);

  return (
    <header className="page-header">
      <h1>{title}</h1>
      <div className="page-header__right">
        {right}
        <div className="user-menu" ref={ref}>
          <button type="button" className="avatar-btn" aria-haspopup="menu" aria-expanded={open} aria-label={`Signed in as ${user?.name ?? ''}`} onClick={() => setOpen((o) => !o)}>
            {initials(user?.name ?? '?')}
          </button>
          {open && (
            <div className="user-menu__pop" role="menu">
              <div className="user-menu__who"><b>{user?.name}</b><span className="muted">{user?.email}</span></div>
              <button type="button" role="menuitem" onClick={() => { void logout(); }}>Sign out</button>
            </div>
          )}
        </div>
      </div>
    </header>
  );
}

export function Segmented<T extends string>({ options, value, onChange, label }: {
  options: { value: T; label: string }[];
  value: T;
  onChange: (v: T) => void;
  label: string;
}) {
  return (
    <div className="segmented" role="group" aria-label={label}>
      {options.map((o) => (
        <button key={o.value} type="button" className={o.value === value ? 'on' : ''} aria-pressed={o.value === value} onClick={() => onChange(o.value)}>
          {o.label}
        </button>
      ))}
    </div>
  );
}

export function Stats({ items }: { items: { value: ReactNode; label: string }[] }) {
  return (
    <div className="stats">
      {items.map((s) => (
        <div key={s.label} className="stat">
          <div className="stat__value">{s.value}</div>
          <div className="stat__label">{s.label}</div>
        </div>
      ))}
    </div>
  );
}

export function Section({ title, right, children }: { title: string; right?: ReactNode; children: ReactNode }) {
  return (
    <section className="section">
      <div className="section__head"><h2>{title}</h2><span className="muted">{right}</span></div>
      {children}
    </section>
  );
}

export function PresenceDot({ kind, presence }: { kind: 'agent' | 'rep'; presence: string }) {
  const cls = presence !== 'online' ? 'dot--offline' : kind === 'agent' ? 'dot--ai' : 'dot--online';
  return <span className={`dot ${cls}`} style={{ marginRight: 6 }} />;
}

/** Row shown while a table's data is loading or empty. */
export function TableNote({ cols, children }: { cols: number; children: ReactNode }) {
  return <tr><td colSpan={cols} className="muted table-note">{children}</td></tr>;
}

export function ErrorBar({ message }: { message: string | null }) {
  if (!message) return null;
  return <div className="error-bar" role="alert">{message}</div>;
}
