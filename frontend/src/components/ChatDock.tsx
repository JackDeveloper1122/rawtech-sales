import { useChats } from '../state/chats';

export default function ChatDock() {
  const { docked, activeId, openChat, minimize, conversations } = useChats();
  if (docked.length === 0) return null;

  return (
    <div className="dock" role="toolbar" aria-label="Open chats">
      {docked.map((id) => {
        const c = conversations[id];
        const active = id === activeId;
        return (
          <button
            key={id}
            type="button"
            className={`dock__tab${active ? ' active' : ''}`}
            aria-pressed={active}
            onClick={() => (active ? minimize() : openChat(id))}
          >
            <span className="dock__swatch" style={{ background: c?.visitor.color ?? '#B0B6BC' }} />
            {c?.visitor.name ?? <span className="skel" style={{ width: 70, height: 10, borderRadius: 5, opacity: .35 }} />}
            {c?.approval && <span className="dock__alert" title="Needs your approval" />}
          </button>
        );
      })}
    </div>
  );
}
