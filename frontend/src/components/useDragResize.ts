import { useCallback, useEffect, useRef, useState, type PointerEvent as ReactPointerEvent } from 'react';

export type Rect = { x: number; y: number; w: number; h: number };
export type Edge = 'n' | 's' | 'e' | 'w' | 'ne' | 'nw' | 'se' | 'sw';

const KEY = 'rt-chat-window-rect-v2';
const MIN_W = 560;
const MIN_H = 420;
const GAP = 8;
const DOCK = 40; // keep the chat tabs at the bottom visible

function load(): Rect | null {
  try {
    const raw = localStorage.getItem(KEY);
    return raw ? (JSON.parse(raw) as Rect) : null;
  } catch {
    return null;
  }
}

function save(r: Rect | null) {
  try {
    if (r) localStorage.setItem(KEY, JSON.stringify(r));
    else localStorage.removeItem(KEY);
  } catch {
    /* storage unavailable */
  }
}

/** Keeps the window fully usable inside the viewport. */
function clamp(r: Rect): Rect {
  const vw = window.innerWidth;
  const vh = window.innerHeight;
  const w = Math.min(Math.max(r.w, MIN_W), vw - GAP * 2);
  const h = Math.min(Math.max(r.h, MIN_H), vh - GAP - DOCK);
  const x = Math.min(Math.max(r.x, GAP), vw - w - GAP);
  const y = Math.min(Math.max(r.y, GAP), vh - h - DOCK);
  return { x, y, w, h };
}

/** Drag a window by its title bar and resize it from any edge or corner. Position is remembered. */
export function useDragResize() {
  const ref = useRef<HTMLElement>(null);
  const [rect, setRect] = useState<Rect | null>(() => {
    const r = load();
    return r ? clamp(r) : null;
  });
  const [active, setActive] = useState(false);

  useEffect(() => {
    const onResize = () => setRect((r) => (r ? clamp(r) : r));
    window.addEventListener('resize', onResize);
    return () => window.removeEventListener('resize', onResize);
  }, []);

  const begin = useCallback((e: ReactPointerEvent, apply: (start: Rect, dx: number, dy: number) => Rect) => {
    if (e.button !== 0 || !ref.current || window.innerWidth <= 900) return;
    e.preventDefault();
    const b = ref.current.getBoundingClientRect();
    const start: Rect = { x: b.left, y: b.top, w: b.width, h: b.height };
    const sx = e.clientX;
    const sy = e.clientY;
    let last = start;
    setActive(true);

    const move = (ev: PointerEvent) => {
      last = clamp(apply(start, ev.clientX - sx, ev.clientY - sy));
      setRect(last);
    };
    const up = () => {
      window.removeEventListener('pointermove', move);
      window.removeEventListener('pointerup', up);
      setActive(false);
      save(last);
    };
    window.addEventListener('pointermove', move);
    window.addEventListener('pointerup', up);
  }, []);

  /** Title bar: drag unless the press started on a button or menu. */
  const onBarPointerDown = useCallback((e: ReactPointerEvent) => {
    if ((e.target as HTMLElement).closest('button, a, input, select, [role="menu"]')) return;
    begin(e, (s, dx, dy) => ({ ...s, x: s.x + dx, y: s.y + dy }));
  }, [begin]);

  const onEdgePointerDown = useCallback((edge: Edge) => (e: ReactPointerEvent) => {
    e.stopPropagation();
    begin(e, (s, dx, dy) => {
      let { x, y, w, h } = s;
      if (edge.includes('e')) w = s.w + dx;
      if (edge.includes('s')) h = s.h + dy;
      if (edge.includes('w')) { w = Math.max(MIN_W, s.w - dx); x = s.x + s.w - w; }
      if (edge.includes('n')) { h = Math.max(MIN_H, s.h - dy); y = s.y + s.h - h; }
      return { x, y, w, h };
    });
  }, [begin]);

  /** Double-click the title bar to put the window back where it started. */
  const reset = useCallback(() => {
    setRect(null);
    save(null);
  }, []);

  const style = rect
    ? { left: rect.x, top: rect.y, width: rect.w, height: rect.h, right: 'auto', maxWidth: 'none', maxHeight: 'none' }
    : undefined;

  return { ref, style, sized: rect !== null, active, onBarPointerDown, onEdgePointerDown, reset };
}

export const EDGES: Edge[] = ['n', 's', 'e', 'w', 'ne', 'nw', 'se', 'sw'];
