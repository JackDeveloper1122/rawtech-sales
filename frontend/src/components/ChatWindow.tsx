import { VisitorDetails } from './VisitorDetails';
import { useEffect, useRef, useState, type FormEvent, type KeyboardEvent } from 'react';
import type { MessageAuthor } from '../api/types';
import { duration, initials } from '../lib/format';
import { useAuth } from '../state/auth';
import { useChats } from '../state/chats';
import { useLive } from '../state/live';
import { EDGES, useDragResize } from './useDragResize';

const nameClass: Record<MessageAuthor, string> = {
  visitor: 'name-visitor', agent: 'name-agent', human: 'name-human', note: 'name-note',
};

/** Shows **bold** and ~~struck~~ (plan cards) the way the visitor sees them. Plain text only, no HTML. */
function richText(text: string) {
  return text.split(/(\*\*[^*\n]+\*\*|~~[^~\n]+~~)/g).map((p, i) => {
    if (/^\*\*[^*]+\*\*$/.test(p)) return <b key={i}>{p.slice(2, -2)}</b>;
    if (/^~~[^~]+~~$/.test(p)) return <s key={i} style={{ opacity: 0.6 }}>{p.slice(2, -2)}</s>;
    return p;
  });
}

export default function ChatWindow() {
  const chats = useChats();
  const { user } = useAuth();
  const { settings, reloadHome, reloadVisitors } = useLive();
  const { activeId, conversations } = chats;
  const [draft, setDraft] = useState('');
  const [mode, setMode] = useState<'reply' | 'note'>('reply');
  const [menuOpen, setMenuOpen] = useState(false);
  const [shortcutsOpen, setShortcutsOpen] = useState(false);
  const [wonOpen, setWonOpen] = useState(false);
  const [wonAmount, setWonAmount] = useState('');
  const [tab, setTab] = useState<'current' | 'past'>('current');
  const [busy, setBusy] = useState(false);
  const transcriptRef = useRef<HTMLDivElement>(null);
  const win = useDragResize();

  const convo = activeId ? conversations[activeId] : undefined;

  useEffect(() => {
    setDraft('');
    setMode('reply');
    setMenuOpen(false);
    setShortcutsOpen(false);
    setWonOpen(false);
    setTab('current');
  }, [activeId]);

  useEffect(() => {
    const el = transcriptRef.current;
    if (el) el.scrollTop = el.scrollHeight;
  }, [convo?.messages.length, activeId]);

  if (!activeId) return null;
  if (!convo) {
    const S = ({ w, h = 12, r = 6 }: { w: number | string; h?: number; r?: number }) => <span className="skel" style={{ width: w, height: h, borderRadius: r }} />;
    return (
      <section className="chat-window" aria-busy="true" aria-label="Loading chat">
        <div className="chat-window__bar"><S w={110} h={12} /><span style={{ marginLeft: 'auto' }} /><S w={80} h={26} r={4} /></div>
        <div className="chat-window__body">
          <div className="chat-main">
            <div className="brief"><S w="40%" /><S w="70%" h={10} /></div>
            <div className="transcript">
              {[['in', '45%'], ['out', '60%'], ['out', '38%'], ['in', '52%'], ['out', '66%']].map(([side, w], i) => (
                <div key={i} className={`bub-row bub-row--${side} bub-row--first`} style={{ width: '78%' }}><S w={w!} h={34} r={14} /></div>
              ))}
            </div>
            <div className="composer" style={{ height: 96 }} />
          </div>
          <aside className="chat-side cw-side">
            <div className="cw-card"><div className="cw-person"><S w={40} h={40} r={20} /><span style={{ flex: 1, display: 'flex', flexDirection: 'column', gap: 6 }}><S w="70%" /><S w="50%" h={9} /></span></div><S w="100%" h={28} /><S w="100%" h={28} /></div>
            <div className="cw-card"><S w="30%" h={9} /><S w="90%" /><S w="70%" /><S w="80%" /></div>
          </aside>
        </div>
      </section>
    );
  }

  const visitor = convo.visitor;
  const isOpen = convo.status === 'open';
  const isAgent = convo.owner === 'agent';
  const mine = convo.owner === 'human' && convo.rep === user?.name;
  const canType = isOpen && (mode === 'note' || mine);

  /** Run an action, then refresh the lists it affects. */
  const run = async (fn: () => Promise<void>) => {
    setBusy(true);
    try {
      await fn();
      void reloadHome();
      void reloadVisitors();
    } catch { /* message shown from chats.error */ } finally {
      setBusy(false);
    }
  };

  const submit = () => {
    const text = draft.trim();
    if (!text || !canType || busy) return;
    void run(async () => {
      if (mode === 'note') await chats.addNote(activeId, text);
      else await chats.sendReply(activeId, text);
      setDraft('');
    });
  };

  const onKey = (e: KeyboardEvent<HTMLTextAreaElement>) => {
    if (e.key === 'Enter' && !e.shiftKey) {
      e.preventDefault();
      submit();
    }
    if (e.key === '/' && draft === '') setShortcutsOpen(true);
  };

  const submitWon = (e: FormEvent) => {
    e.preventDefault();
    const minor = Math.round(parseFloat(wonAmount.replace(/[^0-9.]/g, '')) * 100);
    if (!Number.isFinite(minor) || minor <= 0) return;
    void run(async () => { await chats.markOutcome(activeId, 'won', minor); setWonOpen(false); });
  };

  const save = (field: 'name' | 'email' | 'phone' | 'notes', value: string) => {
    const current = field === 'name' ? (visitor.name.startsWith('Visitor ') ? '' : visitor.name) : (visitor[field] ?? '');
    if (value.trim() === current) return;
    void chats.saveVisitor(activeId, { [field]: value.trim() || null } as Record<string, string>);
  };

  const menu = isOpen ? [
    mine || isAgent
      ? { label: isAgent ? `Take over from ${convo.ai_agent}` : `Hand back to ${convo.ai_agent}`, run: () => run(() => (isAgent ? chats.takeOver(activeId) : chats.handBack(activeId))) }
      : { label: `Take over from ${convo.rep}`, run: () => run(() => chats.takeOver(activeId)) },
    { label: 'Add internal note', run: () => setMode('note') },
    { label: 'Mark as won', run: () => setWonOpen(true) },
    { label: 'Mark as lost', run: () => run(() => chats.markOutcome(activeId, 'lost')) },
    { label: 'End chat', run: () => run(() => chats.markOutcome(activeId, 'closed')) },
  ] : [];

  const status = !isOpen
    ? `Chat ended · ${convo.status === 'won' ? `Won ${convo.won_amount ?? ''}` : convo.status === 'lost' ? 'Lost' : 'Closed'}`
    : isAgent ? `${convo.ai_agent} (AI) is replying`
      : mine ? `You are replying · ${visitor.name} sees ${convo.ai_agent}`
        : `${convo.rep} is replying`;

  return (
    <section
      ref={win.ref}
      className={`chat-window${win.sized ? ' chat-window--sized' : ''}${win.active ? ' chat-window--moving' : ''}`}
      style={win.style}
      aria-label={`Chat with ${visitor.name}`}
    >
      {EDGES.map((edge) => (
        <div key={edge} className={`resize resize--${edge}`} onPointerDown={win.onEdgePointerDown(edge)} aria-hidden="true" />
      ))}
      <div className="chat-window__bar" onPointerDown={win.onBarPointerDown} onDoubleClick={win.reset} title="Drag to move · double-click to reset">
        <span className="dock__swatch" style={{ background: visitor.color }} />
        <span className="chat-window__title">{visitor.name}</span>
        <span className="chat-window__sub">{convo.brand.region} · {convo.brand.name}</span>
        <span className={`cw-status${!isOpen ? ' cw-status--ended' : mine ? ' cw-status--you' : ''}`}>{status}</span>
        {isOpen && !mine && (
          <button type="button" className="cw-take" disabled={busy} onPointerDown={(e) => e.stopPropagation()} onClick={() => run(() => chats.takeOver(activeId))}>Take over</button>
        )}
        {menu.length > 0 && (
          <div className="actions">
            <button type="button" className="actions__btn" aria-expanded={menuOpen} onClick={() => setMenuOpen((o) => !o)}>Actions ▾</button>
            {menuOpen && (
              <div className="actions__menu" role="menu">
                {menu.map((m) => (
                  <button key={m.label} type="button" role="menuitem" disabled={busy} onClick={() => { void m.run(); setMenuOpen(false); }}>{m.label}</button>
                ))}
              </div>
            )}
          </div>
        )}
        <button type="button" className="round-btn round-btn--min" aria-label="Minimize chat" onClick={chats.minimize}>–</button>
        <button type="button" className="round-btn round-btn--close" aria-label="Close chat window" onClick={() => chats.closeChat(activeId)}>×</button>
      </div>

      <div className="chat-window__body">
        <div className="chat-main">
          <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 8, flexWrap: 'wrap' }}>
            <div className="segmented" role="group" aria-label="Chat view">
              <button type="button" className={tab === 'current' ? 'on' : ''} onClick={() => setTab('current')}>{isOpen ? 'Current chat' : 'This chat'}</button>
              <button type="button" className={tab === 'past' ? 'on' : ''} onClick={() => setTab('past')}>Past chats ({convo.past_chats.length})</button>
            </div>
          </div>

          {chats.error && <div className="error-bar" role="alert">{chats.error}</div>}

          {tab === 'current' && convo.summary && convo.summary.length > 0 && (
            <div className="brief" aria-label="Chat summary">
              {convo.summary.map((line, i) => <span key={i} className={i === 0 ? 'brief__who' : ''}>{line}</span>)}
            </div>
          )}

          {tab === 'current' ? (
            <div className="transcript" ref={transcriptRef} aria-live="polite">
              {convo.messages.map((m, i) => {
                const prev = convo.messages[i - 1];
                const first = !prev || prev.name !== m.name || prev.author !== m.author;
                const side = m.author === 'visitor' ? 'in' : m.author === 'note' ? 'note' : 'out';
                return (
                  <div key={m.id} className={`bub-row bub-row--${side}${first ? ' bub-row--first' : ''}${m.queued ? ' bub-row--queued' : ''}`}>
                    {first && (
                      <div className="bub-meta">
                        <span className={nameClass[m.author]}>{m.author === 'note' ? `Note · ${m.name}` : m.name}</span>
                        <span className="bub-time">{m.queued ? 'sending in a few seconds…' : m.time}</span>
                      </div>
                    )}
                    <div className={`bub bub--${side}${m.author === 'human' ? ' bub--human' : ''}`} title={m.time}>{richText(m.text)}</div>
                  </div>
                );
              })}
            </div>
          ) : (
            <div className="transcript past-list">
              {convo.past_chats.length === 0 && <span className="muted">No past chats with this visitor.</span>}
              {convo.past_chats.map((p) => (
                <button key={p.id} type="button" className="past-list__row" onClick={() => chats.openChat(p.id)}>
                  <span>{new Date(p.date).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' })}</span>
                  <span className={p.status === 'won' ? 'tone-won' : p.status === 'lost' ? 'tone-lost' : 'muted'}>
                    {p.status === 'won' ? `Won ${p.won_amount ?? ''}` : p.status[0]!.toUpperCase() + p.status.slice(1)}
                  </span>
                </button>
              ))}
            </div>
          )}

          {convo.needs_rep && !convo.approval && isOpen && (
            <div className="approval" role="status">
              <span><b>{convo.ai_agent} needs you:</b> {convo.needs_rep_note ?? 'Please take over.'}</span>
              {isAgent && <button type="button" className="btn btn--green" disabled={busy} onClick={() => run(() => chats.takeOver(activeId))}>Take over</button>}
            </div>
          )}

          {convo.approval && isOpen && (
            <div className="approval">
              <span>
                {convo.ai_agent} wants to offer <b>{convo.approval.formatted}</b> ({convo.approval.breakdown}). {convo.approval.rule ?? convo.approval.reason}
              </span>
              <div style={{ display: 'flex', gap: 6 }}>
                <button type="button" className="btn btn--green" disabled={busy} onClick={() => run(() => chats.approve(activeId))}>Approve</button>
                <button type="button" className="btn" disabled={busy} onClick={() => run(() => chats.decline(activeId))}>Decline</button>
                {isAgent && <button type="button" className="btn" disabled={busy} onClick={() => run(() => chats.takeOver(activeId))}>Take over</button>}
              </div>
            </div>
          )}

          {wonOpen && (
            <form className="approval" onSubmit={submitWon}>
              <label htmlFor="won-amount">Amount paid ({convo.brand.region === 'UK' ? '£' : convo.brand.region === 'AU' ? 'A$' : '$'})</label>
              <input id="won-amount" className="field" style={{ width: 120 }} inputMode="decimal" value={wonAmount} onChange={(e) => setWonAmount(e.target.value)} autoFocus />
              <button type="submit" className="btn btn--green" disabled={busy || !wonAmount}>Mark as won</button>
              <button type="button" className="btn" onClick={() => setWonOpen(false)}>Cancel</button>
            </form>
          )}

          {isOpen && (
            <div className={`composer${mode === 'note' ? ' note' : mine ? ' live' : ''}`}>
              <label htmlFor="reply" className="sr-only">{mode === 'note' ? 'Internal note' : 'Message'}</label>
              <textarea
                id="reply"
                value={draft}
                disabled={!canType || busy}
                onChange={(e) => setDraft(e.target.value)}
                onKeyDown={onKey}
                placeholder={mode === 'note' ? 'Write a note only your team can see. Enter to save.' : isAgent ? `${convo.ai_agent} is handling this chat. Take over to type.` : mine ? 'Type a message and press Enter' : `${convo.rep} is handling this chat.`}
              />
              <div className="composer__bar">
                <div className="mode">
                  <button type="button" className={mode === 'reply' ? 'on' : ''} onClick={() => setMode('reply')}>Reply</button>
                  <button type="button" className={mode === 'note' ? 'on' : ''} onClick={() => setMode('note')}>Internal note</button>
                </div>
                <button type="button" onClick={() => setShortcutsOpen((o) => !o)}>Shortcuts</button>
              </div>
            </div>
          )}

          {shortcutsOpen && (
            <div className="shortcut-list">
              {(settings?.shortcuts ?? []).map((s) => (
                <button key={s.id} type="button" onClick={() => { setDraft(s.body); setShortcutsOpen(false); }}>
                  <b>{s.trigger}</b> <span className="faint">{s.body}</span>
                </button>
              ))}
            </div>
          )}
        </div>

        <aside className="chat-side cw-side" aria-label="Visitor details" key={visitor.id}>
          <div className="cw-card">
            <div className="cw-person">
              <div className="big-avatar" style={{ background: visitor.color }}>{initials(visitor.name)}</div>
              <div style={{ minWidth: 0, flex: 1 }}>
                <label className="sr-only" htmlFor="v-name">Name</label>
                <input id="v-name" className="cw-name" defaultValue={visitor.name.startsWith('Visitor ') ? '' : visitor.name} placeholder="Add name" onBlur={(e) => save('name', e.target.value)} />
                <div className="cw-sub">{convo.brand.name}</div>
              </div>
            </div>
            <ContactRow id="v-email" label="Email" type="email" value={visitor.email ?? ''} onSave={(v) => save('email', v)} />
            <ContactRow id="v-phone" label="Phone" value={visitor.phone ?? ''} onSave={(v) => save('phone', v)} />
          </div>

          <div className="cw-stats">
            <div><b>{visitor.lead_score || '-'}</b><span>Lead score</span></div>
            <div><b>{visitor.visits}</b><span>Visits</span></div>
            <div><b>{duration(visitor.time_on_site)}</b><span>On site</span></div>
          </div>

          <div className="cw-card">
            <div className="cw-label">Lead</div>
            <div className="cw-kv"><span>Need</span><b>{visitor.lead.need ?? '-'}</b></div>
            <div className="cw-kv"><span>Stage</span><b>{visitor.lead.stage ?? '-'}</b></div>
            <div className="cw-kv"><span>Budget</span><b>{visitor.lead.budget ?? '-'}</b></div>
          </div>

          <div className="cw-card">
            <label className="cw-label" htmlFor="v-notes">Notes</label>
            <textarea id="v-notes" className="cw-notes" placeholder="Add visitor notes" defaultValue={visitor.notes ?? ''} onBlur={(e) => save('notes', e.target.value)} />
            {visitor.tags.length > 0 && <div className="tags" style={{ marginTop: 8 }}>{visitor.tags.map((t) => <span key={t} className="tag">{t}</span>)}</div>}
          </div>

          <details className="cw-fold">
            <summary>Visitor info</summary>
            <VisitorDetails visitor={visitor} mapHeight={110} />
          </details>
          <details className="cw-fold">
            <summary>Pages visited ({visitor.path.length})</summary>
            {visitor.path.length === 0 && <span className="muted">-</span>}
            {visitor.path.map((p, k) => <div key={`${p}-${k}`} className="muted cell-ellipsis" style={{ maxWidth: 'none', fontSize: 12.5 }}>{p}</div>)}
          </details>
        </aside>
      </div>
    </section>
  );
}

/** Email / phone field with a copy button. Saves on blur. */
function ContactRow({ id, label, value, type = 'text', onSave }: { id: string; label: string; value: string; type?: string; onSave: (v: string) => void }) {
  const [copied, setCopied] = useState(false);
  const ref = useRef<HTMLInputElement>(null);
  const copy = () => {
    const v = ref.current?.value ?? '';
    if (!v) return;
    void navigator.clipboard?.writeText(v).then(() => { setCopied(true); setTimeout(() => setCopied(false), 1200); });
  };
  return (
    <div className="cw-contact">
      <label htmlFor={id}>{label}</label>
      <input ref={ref} id={id} type={type} defaultValue={value} placeholder={`Add ${label.toLowerCase()}`} onBlur={(e) => onSave(e.target.value)} />
      <button type="button" className="cw-copy" onClick={copy} aria-label={`Copy ${label.toLowerCase()}`}>{copied ? 'Copied' : 'Copy'}</button>
    </div>
  );
}
