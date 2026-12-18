import { useEffect, useRef, useState, type KeyboardEvent } from 'react';
import { brandById, shortcuts, visitors } from '../data/mock';
import type { MessageAuthor } from '../data/types';
import { repName, useChats } from '../state/chats';
import { EDGES, useDragResize } from './useDragResize';

const nameClass: Record<MessageAuthor, string> = {
  visitor: 'name-visitor', agent: 'name-agent', human: 'name-human', note: 'name-note',
};

export default function ChatWindow() {
  const chats = useChats();
  const { activeId, conversations } = chats;
  const [draft, setDraft] = useState('');
  const [mode, setMode] = useState<'reply' | 'note'>('reply');
  const [menuOpen, setMenuOpen] = useState(false);
  const [shortcutsOpen, setShortcutsOpen] = useState(false);
  const [tab, setTab] = useState<'current' | 'past'>('current');
  const transcriptRef = useRef<HTMLDivElement>(null);
  const win = useDragResize();

  const convo = activeId ? conversations[activeId] : undefined;
  const visitor = visitors.find((v) => v.id === activeId);

  useEffect(() => {
    setDraft('');
    setMode('reply');
    setMenuOpen(false);
    setShortcutsOpen(false);
    setTab('current');
  }, [activeId]);

  useEffect(() => {
    const el = transcriptRef.current;
    if (el) el.scrollTop = el.scrollHeight;
  }, [convo?.messages.length, activeId]);

  if (!activeId || !convo || !visitor) return null;

  const brand = brandById(visitor.brandId);
  const isAgent = convo.owner === 'agent';
  const canType = mode === 'note' || !isAgent;
  const authorName = (a: MessageAuthor) =>
    a === 'visitor' ? visitor.name : a === 'agent' ? `${convo.aiAgent} (AI)` : a === 'human' ? repName : `${repName} · internal note`;

  const submit = () => {
    const text = draft.trim();
    if (!text || !canType) return;
    if (mode === 'note') chats.addNote(activeId, text);
    else chats.sendReply(activeId, text);
    setDraft('');
  };

  const onKey = (e: KeyboardEvent<HTMLTextAreaElement>) => {
    if (e.key === 'Enter' && !e.shiftKey) {
      e.preventDefault();
      submit();
    }
    if (e.key === '/' && draft === '') setShortcutsOpen(true);
  };

  const menu = [
    {
      label: isAgent ? `Take over from ${convo.aiAgent}` : `Hand back to ${convo.aiAgent}`,
      run: () => (isAgent ? chats.takeOver(activeId) : chats.handBack(activeId)),
    },
    { label: 'Add internal note', run: () => setMode('note') },
    { label: 'Transfer to another rep', run: () => undefined },
    { label: 'Mark as Won', run: () => undefined },
    { label: 'End chat', run: () => chats.closeChat(activeId) },
  ];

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
        <span className="chat-window__sub">{brand?.region} · {brand?.name}</span>
        <div className="actions">
          <button type="button" className="actions__btn" aria-expanded={menuOpen} onClick={() => setMenuOpen((o) => !o)}>Actions ▾</button>
          {menuOpen && (
            <div className="actions__menu" role="menu">
              {menu.map((m) => (
                <button key={m.label} type="button" role="menuitem" onClick={() => { m.run(); setMenuOpen(false); }}>{m.label}</button>
              ))}
            </div>
          )}
        </div>
        <button type="button" className="round-btn round-btn--min" aria-label="Minimize chat" onClick={chats.minimize}>–</button>
        <button type="button" className="round-btn round-btn--close" aria-label="Close chat" onClick={() => chats.closeChat(activeId)}>×</button>
      </div>

      <div className="chat-window__body">
        <div className="chat-main">
          <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 8, flexWrap: 'wrap' }}>
            <div className="segmented" role="group" aria-label="Chat view">
              <button type="button" className={tab === 'current' ? 'on' : ''} onClick={() => setTab('current')}>Current chat</button>
              <button type="button" className={tab === 'past' ? 'on' : ''} onClick={() => setTab('past')}>Past chats ({convo.pastChats})</button>
            </div>
            <span className="muted" style={{ fontSize: 12 }}>
              {isAgent ? `${convo.aiAgent} (AI) is replying · Actions › Take over to reply yourself` : `You are replying · ${visitor.name} sees ${convo.aiAgent}`}
            </span>
          </div>

          {tab === 'current' ? (
            <div className="transcript" ref={transcriptRef} aria-live="polite">
              {convo.messages.map((m) => (
                <div key={m.id} className={`transcript__msg${m.author === 'note' ? ' transcript__msg--note' : ''}`}>
                  <div className="transcript__meta">
                    <span className={nameClass[m.author]}>{authorName(m.author)}</span>
                    <span className="transcript__time">{m.time}</span>
                  </div>
                  <div className="transcript__text">{m.text}</div>
                </div>
              ))}
            </div>
          ) : (
            <div className="transcript" style={{ padding: 12 }}>
              {convo.pastChats === 0 ? <span className="muted">No past chats with this visitor.</span> : <span className="muted">Browsed pricing 3 days ago and left without chatting.</span>}
            </div>
          )}

          {convo.approval && (
            <div className="approval">
              <span>
                {convo.aiAgent} wants to offer <b>{convo.approval.total}</b> ({convo.approval.lines.map((l) => `${l.label} ${l.amount}`).join(' + ')}, {convo.approval.discount} off). {convo.approval.rule}
              </span>
              <div style={{ display: 'flex', gap: 6 }}>
                <button type="button" className="btn btn--green" onClick={() => chats.approve(activeId)}>Approve</button>
                <button type="button" className="btn" onClick={() => chats.takeOver(activeId)}>Take over</button>
              </div>
            </div>
          )}

          <div className={`composer${mode === 'note' ? ' note' : !isAgent ? ' live' : ''}`}>
            <label htmlFor="reply" className="sr-only">{mode === 'note' ? 'Internal note' : 'Message'}</label>
            <textarea
              id="reply"
              value={draft}
              disabled={!canType}
              onChange={(e) => setDraft(e.target.value)}
              onKeyDown={onKey}
              placeholder={mode === 'note' ? 'Write a note only your team can see. Enter to save.' : isAgent ? `${convo.aiAgent} is handling this chat. Take over to type.` : 'Type a message and press Enter'}
            />
            <div className="composer__bar">
              <div className="mode">
                <button type="button" className={mode === 'reply' ? 'on' : ''} onClick={() => setMode('reply')}>Reply</button>
                <button type="button" className={mode === 'note' ? 'on' : ''} onClick={() => setMode('note')}>Internal note</button>
              </div>
              <button type="button" onClick={() => setShortcutsOpen((o) => !o)}>Shortcuts</button>
              <button type="button" className="suggest" onClick={() => setDraft(chats.suggestReply(activeId))}>Suggest reply</button>
              <button type="button">Attach</button>
            </div>
          </div>

          {shortcutsOpen && (
            <div className="shortcut-list">
              {shortcuts.map((s) => (
                <button key={s.key} type="button" onClick={() => { setDraft(s.text); setShortcutsOpen(false); }}>
                  <b>{s.key}</b> <span className="faint">{s.text}</span>
                </button>
              ))}
            </div>
          )}
        </div>

        <aside className="chat-side" aria-label="Visitor details">
          <div style={{ display: 'flex', gap: 8 }}>
            <div className="big-avatar" style={{ background: visitor.color }}>{visitor.initials}</div>
            <div style={{ flex: 1, display: 'flex', flexDirection: 'column', gap: 6 }}>
              <label className="sr-only" htmlFor="v-name">Name</label>
              <input id="v-name" className="side-input" defaultValue={visitor.name.startsWith('#') ? '' : visitor.name} placeholder="Add name" />
              <label className="sr-only" htmlFor="v-email">Email</label>
              <input id="v-email" className="side-input" placeholder="Add email" />
            </div>
          </div>
          <label className="sr-only" htmlFor="v-phone">Phone</label>
          <input id="v-phone" className="side-input" placeholder="Add phone number" />
          <label className="sr-only" htmlFor="v-notes">Visitor notes</label>
          <textarea id="v-notes" className="side-notes" placeholder="Add visitor notes" defaultValue={visitor.notes} />
          <div style={{ display: 'flex', flexDirection: 'column', gap: 4 }}>
            <span style={{ fontSize: 12 }}>Tags</span>
            <div className="tags">{(visitor.tags ?? []).map((t) => <span key={t} className="tag">{t}</span>)}</div>
          </div>
          <div className="side-stats">
            <div><b>{visitor.lead?.score ?? '-'}</b><span className="muted" style={{ fontSize: 12 }}>Lead score</span></div>
            <div><b>{visitor.visits}</b><span className="muted" style={{ fontSize: 12 }}>Past visits</span></div>
            <div><b>{visitor.online}</b><span className="muted" style={{ fontSize: 12 }}>Time on site</span></div>
          </div>
          <div className="side-box">
            <b>Lead</b>
            <span className="muted">Need: {visitor.need ?? '-'}</span>
            <span className="muted">Stage: {visitor.stage ?? '-'} · Budget: {visitor.budget ?? '-'}</span>
          </div>
          <div className="side-box">
            <b>Visitor path</b>
            {(visitor.path ?? [visitor.viewing]).map((p) => <span key={p} className="muted cell-ellipsis" style={{ maxWidth: 'none' }}>{p}</span>)}
          </div>
        </aside>
      </div>
    </section>
  );
}
