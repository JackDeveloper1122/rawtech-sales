import { useEffect, useRef, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import type { ApiVisitor } from '../api/types';
import { useChats } from '../state/chats';
import { useLive } from '../state/live';
import { placeName } from './VisitorDetails';

export interface NotifyPrefs { visitor: boolean; chat: boolean; sound: boolean; desktop: boolean }
const KEY = 'rt-notify';
export const defaultPrefs: NotifyPrefs = { visitor: true, chat: true, sound: true, desktop: true };

export function loadPrefs(): NotifyPrefs {
  try { return { ...defaultPrefs, ...JSON.parse(localStorage.getItem(KEY) ?? '{}') }; } catch { return defaultPrefs; }
}
export function savePrefs(p: NotifyPrefs) {
  try { localStorage.setItem(KEY, JSON.stringify(p)); } catch { /* private mode */ }
  window.dispatchEvent(new Event('rt-notify-prefs'));
}

/** A short tone: soft for a new visitor, a double ring for an incoming chat. */
function ring(kind: 'visitor' | 'chat') {
  try {
    const ctx = new AudioContext();
    const notes = kind === 'chat' ? [988, 1319, 988, 1319] : [660];
    notes.forEach((f, i) => {
      const o = ctx.createOscillator(); const g = ctx.createGain();
      o.type = 'sine'; o.frequency.value = f; o.connect(g); g.connect(ctx.destination);
      const t = ctx.currentTime + i * 0.17;
      g.gain.setValueAtTime(0.0001, t); g.gain.exponentialRampToValueAtTime(kind === 'chat' ? 0.18 : 0.08, t + 0.02); g.gain.exponentialRampToValueAtTime(0.0001, t + 0.15);
      o.start(t); o.stop(t + 0.16);
    });
  } catch { /* sound needs one click on the page first */ }
}

interface Toast { id: string; kind: 'visitor' | 'chat'; title: string; body: string; conversationId: number | null }

/** Zendesk-style alerts: a visitor arrives, or a visitor starts a chat. */
export function Notifier() {
  const { visitors } = useLive();
  const { openChat } = useChats();
  const navigate = useNavigate();
  const [toasts, setToasts] = useState<Toast[]>([]);
  const [prefs, setPrefs] = useState(loadPrefs);
  const seenVisitors = useRef<Set<string> | null>(null);
  const seenChats = useRef<Set<number> | null>(null);

  useEffect(() => {
    const onChange = () => setPrefs(loadPrefs());
    window.addEventListener('rt-notify-prefs', onChange);
    return () => window.removeEventListener('rt-notify-prefs', onChange);
  }, []);

  useEffect(() => {
    if (!visitors) return;
    const all: ApiVisitor[] = [...visitors.served, ...visitors.browsing];
    const chatIds = all.map((v) => v.conversation_id).filter((x): x is number => !!x);

    // First load: remember who's already here, don't alert for them.
    if (seenVisitors.current === null || seenChats.current === null) {
      seenVisitors.current = new Set(all.map((v) => v.id));
      seenChats.current = new Set(chatIds);
      return;
    }

    const fresh: Toast[] = [];
    for (const v of all) {
      if (v.conversation_id && !seenChats.current.has(v.conversation_id)) {
        seenChats.current.add(v.conversation_id);
        seenVisitors.current.add(v.id);
        if (prefs.chat) fresh.push({ id: `c${v.conversation_id}`, kind: 'chat', title: `Incoming chat · ${v.name}`, body: `${v.brand} · ${v.viewing ?? 'on the site'}`, conversationId: v.conversation_id });
      } else if (!seenVisitors.current.has(v.id)) {
        seenVisitors.current.add(v.id);
        if (prefs.visitor) fresh.push({ id: `v${v.id}`, kind: 'visitor', title: `New visitor · ${v.brand}`, body: `${placeName(v)} · viewing ${v.viewing ?? 'the site'}`, conversationId: null });
      }
    }
    if (!fresh.length) return;

    setToasts((t) => [...fresh, ...t].slice(0, 4));
    if (prefs.sound) ring(fresh.some((f) => f.kind === 'chat') ? 'chat' : 'visitor');
    if (prefs.desktop && 'Notification' in window && Notification.permission === 'granted' && document.hidden) {
      const f = fresh[0]!;
      const n = new Notification(f.title, { body: f.body, tag: f.id, icon: '/notify-icon.png', badge: '/notify-icon.png' });
      n.onclick = () => { window.focus(); if (f.conversationId) openChat(f.conversationId); else navigate('/visitors'); };
    }
    fresh.forEach((f) => window.setTimeout(() => setToasts((t) => t.filter((x) => x.id !== f.id)), f.kind === 'chat' ? 15000 : 7000));
  }, [visitors, prefs, openChat, navigate]);

  if (!toasts.length) return null;
  return (
    <div className="toasts" role="status" aria-live="polite">
      {toasts.map((t) => (
        <button
          key={t.id}
          type="button"
          className={`toast${t.kind === 'chat' ? ' toast--chat' : ''}`}
          style={{ textAlign: 'left', border: 0 }}
          onClick={() => { setToasts((x) => x.filter((y) => y.id !== t.id)); if (t.conversationId) openChat(t.conversationId); else navigate('/visitors'); }}
        >
          <b>{t.title}</b>
          <span>{t.body}</span>
        </button>
      ))}
    </div>
  );
}
