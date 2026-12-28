import { useEffect, useRef, useState } from 'react';
import type { HomeData } from '../api/types';
import { useChats } from '../state/chats';
import { useLive } from '../state/live';
import logo from '../assets/logo-mark.svg';
import { loadPrefs } from './Notifier';

type Item = HomeData['attention'][number];

const TITLES: Record<string, string> = {
  ready_to_pay: 'Ready to pay: send the payment link',
  approval: 'Price needs your approval',
  custom_quote: 'Custom price quoted: please review',
  callback: 'Callback booked',
  send_details: 'Email the plans and pricing',
  asked_for_human: 'Customer asked for a person',
  complaint: 'Customer needs help',
  out_of_scope: 'Question for a rep',
  no_ai: 'AI is off: please reply',
  budget: 'AI budget reached: please reply',
  error: 'AI could not reply: please take over',
  hot: 'Hot lead: ready to buy',
};
const URGENT = new Set(['ready_to_pay', 'asked_for_human', 'complaint', 'no_ai', 'budget', 'error', 'approval']);

/** Urgent ring: three rising notes. */
function ring() {
  try {
    const ctx = new AudioContext();
    [784, 988, 1319, 988, 1319].forEach((f, i) => {
      const o = ctx.createOscillator(); const g = ctx.createGain();
      o.type = 'triangle'; o.frequency.value = f; o.connect(g); g.connect(ctx.destination);
      const t = ctx.currentTime + i * 0.16;
      g.gain.setValueAtTime(0.0001, t); g.gain.exponentialRampToValueAtTime(0.22, t + 0.02); g.gain.exponentialRampToValueAtTime(0.0001, t + 0.15);
      o.start(t); o.stop(t + 0.16);
    });
  } catch { /* sound needs one click on the page first */ }
}

/**
 * When the AI hands a chat to the team, a large pop-up appears, rings every 20 seconds until someone
 * responds, flashes the tab title, and sends a branded desktop notification.
 */
export function AttentionAlert() {
  const { home } = useLive();
  const { openChat, takeOver } = useChats();
  const [queue, setQueue] = useState<Item[]>([]);
  const [busy, setBusy] = useState(false);
  const seen = useRef<Set<string> | null>(null);
  const baseTitle = useRef(document.title);
  const current = queue[0] ?? null;

  // New hand-offs join the queue (items already there when the page opened don't pop up).
  useEffect(() => {
    if (!home) return;
    const key = (a: Item) => `${a.conversation_id}:${a.kind}`;
    if (seen.current === null) { seen.current = new Set(home.attention.map(key)); return; }
    const live = new Set(home.attention.map(key));
    const fresh = home.attention.filter((a) => !seen.current!.has(key(a)));
    fresh.forEach((a) => seen.current!.add(key(a)));
    setQueue((q) => [...q.filter((a) => live.has(key(a))), ...fresh]); // drop ones someone already handled

    const prefs = loadPrefs();
    if (fresh.length && prefs.desktop && 'Notification' in window && Notification.permission === 'granted') {
      const a = fresh[0]!;
      const n = new Notification(`${TITLES[a.kind] ?? 'A chat needs you'} · ${a.visitor}`, {
        body: `${a.brand}: ${a.why}`,
        icon: '/notify-icon.png',
        badge: '/notify-icon.png',
        tag: `rt-need-${a.conversation_id}`,
        requireInteraction: URGENT.has(a.kind),
      });
      n.onclick = () => { window.focus(); openChat(a.conversation_id); n.close(); };
    }
  }, [home, openChat]);

  // Ring now and every 20s while something is waiting; flash the tab title.
  useEffect(() => {
    if (!current) { document.title = baseTitle.current; return; }
    const prefs = loadPrefs();
    if (prefs.sound) ring();
    const soundTimer = window.setInterval(() => { if (loadPrefs().sound) ring(); }, 20000);
    let on = false;
    const titleTimer = window.setInterval(() => {
      on = !on;
      document.title = on ? `(!) ${current.visitor} needs you` : baseTitle.current;
    }, 1000);
    return () => { window.clearInterval(soundTimer); window.clearInterval(titleTimer); document.title = baseTitle.current; };
  }, [current?.conversation_id, current?.kind]); // eslint-disable-line react-hooks/exhaustive-deps

  if (!current) return null;
  const dismiss = () => setQueue((q) => q.slice(1));
  const urgent = URGENT.has(current.kind);

  return (
    <div className="attn-backdrop" role="alertdialog" aria-modal="true" aria-labelledby="attn-title" aria-describedby="attn-why">
      <div className={`attn-card${urgent ? ' attn-card--urgent' : ''}`}>
        <div className="attn-head">
          <img src={logo} alt="" width={28} height={30} />
          <span>{(current.served_by || 'Emily').replace(' (AI)', '')} needs you</span>
          {queue.length > 1 && <span className="attn-more">+{queue.length - 1} more</span>}
        </div>
        <h2 id="attn-title">{TITLES[current.kind] ?? 'A chat needs you'}</h2>
        <p id="attn-why">{current.why}</p>
        <dl className="attn-meta">
          <div><dt>Visitor</dt><dd>{current.visitor}</dd></div>
          <div><dt>Brand</dt><dd>{current.brand}</dd></div>
        </dl>
        <div className="attn-actions">
          <button
            type="button"
            className="btn btn--primary"
            disabled={busy}
            autoFocus
            onClick={async () => {
              setBusy(true);
              try { openChat(current.conversation_id); await takeOver(current.conversation_id); } catch { /* the chat window shows the error */ } finally { setBusy(false); dismiss(); }
            }}
          >
            Take over now
          </button>
          <button type="button" className="btn" onClick={() => { openChat(current.conversation_id); dismiss(); }}>Open chat</button>
          <button type="button" className="btn btn--link" onClick={dismiss}>Later</button>
        </div>
      </div>
    </div>
  );
}
