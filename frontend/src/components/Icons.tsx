type P = { className?: string };

export const HomeIcon = (p: P) => (
  <svg aria-hidden="true" className={p.className} viewBox="0 0 24 24" fill="currentColor"><path d="M12 3l9 8h-3v9h-5v-6h-2v6H6v-9H3z" /></svg>
);
export const VisitorsIcon = (p: P) => (
  <svg aria-hidden="true" className={p.className} viewBox="0 0 24 24" fill="currentColor"><circle cx="9" cy="8" r="4" /><path d="M1 21c0-4 4-7 8-7s8 3 8 7z" /><path d="M18 7h5v2h-5zM18 11h5v2h-5z" /></svg>
);
export const HistoryIcon = (p: P) => (
  <svg aria-hidden="true" className={p.className} viewBox="0 0 24 24" fill="currentColor"><path d="M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20zm1 10V6h-2v8h6v-2z" /></svg>
);
export const MonitorIcon = (p: P) => (
  <svg aria-hidden="true" className={p.className} viewBox="0 0 24 24" fill="currentColor"><path d="M3 3h18v18H3zm3 13l4-4 3 3 5-6v-2l-5 6-3-3-4 4z" /></svg>
);
export const BrandsIcon = (p: P) => (
  <svg aria-hidden="true" className={p.className} viewBox="0 0 24 24" fill="currentColor"><path d="M4 4h16v4H4zm0 6h16v4H4zm0 6h10v4H4z" /></svg>
);
export const SettingsIcon = (p: P) => (
  <svg aria-hidden="true" className={p.className} viewBox="0 0 24 24" fill="currentColor"><path d="M19.4 13a7.5 7.5 0 0 0 0-2l2.1-1.6-2-3.5-2.5 1a7 7 0 0 0-1.7-1L15 3h-4l-.4 2.9a7 7 0 0 0-1.7 1l-2.5-1-2 3.5L6.6 11a7.5 7.5 0 0 0 0 2l-2.1 1.6 2 3.5 2.5-1a7 7 0 0 0 1.7 1L11 21h4l.4-2.9a7 7 0 0 0 1.7-1l2.5 1 2-3.5zM13 15a3 3 0 1 1 0-6 3 3 0 0 1 0 6z" /></svg>
);
export const NeedsIcon = (p: P) => (
  <svg aria-hidden="true" className={p.className} viewBox="0 0 24 24" fill="currentColor"><path d="M12 2a7 7 0 0 0-7 7v4l-2 3v1h18v-1l-2-3V9a7 7 0 0 0-7-7zm0 20a3 3 0 0 0 3-3H9a3 3 0 0 0 3 3z" /></svg>
);
export const TeamIcon = (p: P) => (
  <svg aria-hidden="true" className={p.className} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2"><circle cx="8" cy="12" r="5" /><circle cx="16" cy="12" r="5" /></svg>
);

export function PlaybookIcon() {
  return (
    <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.5" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      <path d="M3 2.5h7.5L13 5v8.5H3z" />
      <path d="M5.5 7h5M5.5 9.5h5M5.5 12h3" />
    </svg>
  );
}
