import type { ReactNode } from 'react';
import { currentUser } from '../data/mock';

export function PageHeader({ title }: { title: string }) {
  return (
    <header className="page-header">
      <h1>{title}</h1>
      <button type="button" className="avatar-btn" aria-label={`Signed in as ${currentUser.name}`}>{currentUser.initials}</button>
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

export function PresenceDot({ kind, presence }: { kind: 'ai' | 'rep'; presence: string }) {
  const cls = presence !== 'online' ? 'dot--offline' : kind === 'ai' ? 'dot--ai' : 'dot--online';
  return <span className={`dot ${cls}`} style={{ marginRight: 6 }} />;
}
