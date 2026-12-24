import { createContext, useContext, useEffect, useRef, type ReactNode } from 'react';
import { useApi } from '../api/useApi';
import type { HomeData, SettingsData, VisitorsData } from '../api/types';

/** Data many screens share (sidebar, home, visitors), refreshed in the background. */
interface LiveState {
  home: HomeData | null;
  visitors: VisitorsData | null;
  settings: SettingsData | null;
  reloadHome: () => Promise<void>;
  reloadVisitors: () => Promise<void>;
  reloadSettings: () => Promise<void>;
}

const LiveContext = createContext<LiveState | null>(null);

export function LiveProvider({ children }: { children: ReactNode }) {
  const home = useApi<HomeData>('/home', 10000);
  const visitors = useApi<VisitorsData>('/visitors', 8000);
  const settings = useApi<SettingsData>('/settings', 60000);
  useAttentionAlerts(home.data);

  return (
    <LiveContext.Provider value={{
      home: home.data, visitors: visitors.data, settings: settings.data,
      reloadHome: home.reload, reloadVisitors: visitors.reload, reloadSettings: settings.reload,
    }}>
      {children}
    </LiveContext.Provider>
  );
}

export function useLive() {
  const ctx = useContext(LiveContext);
  if (!ctx) throw new Error('useLive must be used inside LiveProvider');
  return ctx;
}

/** Beep and show a desktop notification when a new chat needs a rep (hot lead, approval, ready to pay). */
function useAttentionAlerts(home: HomeData | null) {
  const seen = useRef<Set<string> | null>(null);

  useEffect(() => {
    if (!home) return;
    const keys = home.attention.map((a) => `${a.conversation_id}:${a.kind}`);
    if (seen.current === null) { seen.current = new Set(keys); return; } // don't alert for what was already there on load
    const fresh = home.attention.filter((a) => !seen.current!.has(`${a.conversation_id}:${a.kind}`));
    keys.forEach((k) => seen.current!.add(k));
    if (!fresh.length) return;

    try {
      const ctx = new AudioContext();
      [880, 1175].forEach((f, i) => {
        const o = ctx.createOscillator(); const g = ctx.createGain();
        o.frequency.value = f; o.connect(g); g.connect(ctx.destination);
        const t = ctx.currentTime + i * 0.16;
        g.gain.setValueAtTime(0.0001, t); g.gain.exponentialRampToValueAtTime(0.15, t + 0.02); g.gain.exponentialRampToValueAtTime(0.0001, t + 0.14);
        o.start(t); o.stop(t + 0.15);
      });
    } catch { /* sound blocked until the page is clicked */ }

    if ('Notification' in window && Notification.permission === 'granted') {
      const a = fresh[0]!;
      new Notification(`${a.visitor} · ${a.brand}`, { body: a.why, tag: `rt-${a.conversation_id}` });
    }
  }, [home]);

  useEffect(() => {
    if (!('Notification' in window) || Notification.permission !== 'default') return;
    const ask = () => { void Notification.requestPermission(); window.removeEventListener('click', ask); };
    window.addEventListener('click', ask);
    return () => window.removeEventListener('click', ask);
  }, []);
}
