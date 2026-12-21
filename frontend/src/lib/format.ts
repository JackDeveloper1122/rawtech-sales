/** "2 mins", "1 hr", "just now" from an ISO date. */
export function ago(iso: string | null | undefined): string {
  if (!iso) return '-';
  const s = Math.max(0, Math.round((Date.now() - new Date(iso).getTime()) / 1000));
  if (s < 45) return 'just now';
  const m = Math.round(s / 60);
  if (m < 60) return `${m} min${m === 1 ? '' : 's'}`;
  const h = Math.round(m / 60);
  if (h < 24) return `${h} hr${h === 1 ? '' : 's'}`;
  const d = Math.round(h / 24);
  return `${d} day${d === 1 ? '' : 's'}`;
}

/** 420 -> "7 mins" */
export function duration(seconds: number): string {
  const m = Math.round(seconds / 60);
  return m < 1 ? `${seconds} sec` : `${m} min${m === 1 ? '' : 's'}`;
}

export function initials(name: string): string {
  if (name.startsWith('Visitor ')) return '#';
  return name.split(/\s+/).filter(Boolean).slice(0, 2).map((p) => p[0]!.toUpperCase()).join('');
}

export const categoryLabel = (c: string | null | undefined) => (c === 'ebook' ? 'E-book' : c === 'website' ? 'Website' : '-');

export function shiftLabel(start: string | null, end: string | null): string {
  if (!start || !end) return '-';
  const fmt = (t: string) => {
    const [h, m] = t.split(':').map(Number);
    const hh = ((h! + 11) % 12) + 1;
    return `${hh}${m ? `:${String(m).padStart(2, '0')}` : ''} ${h! < 12 ? 'am' : 'pm'}`;
  };
  return `${fmt(start)} – ${fmt(end)}`;
}

/** "just now" or "5 mins ago" */
export function since(iso: string | null | undefined): string {
  const a = ago(iso);
  return a === 'just now' || a === '-' ? a : `${a} ago`;
}
