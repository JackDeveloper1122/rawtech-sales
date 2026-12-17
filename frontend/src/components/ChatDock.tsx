import { visitors } from '../data/mock';
import { useChats } from '../state/chats';

export default function ChatDock() {
  const { docked, activeId, openChat, minimize, conversations } = useChats();
  if (docked.length === 0) return null;

  return (
    <div className="dock" role="toolbar" aria-label="Open chats">
      {docked.map((id) => {
        const v = visitors.find((x) => x.id === id);
        if (!v) return null;
        const active = id === activeId;
        const needsYou = Boolean(conversations[id]?.approval);
        return (
          <button
            key={id}
            type="button"
            className={`dock__tab${active ? ' active' : ''}`}
            aria-pressed={active}
            onClick={() => (active ? minimize() : openChat(id))}
          >
            <span className="dock__swatch" style={{ background: v.color }} />
            {v.name}
            {needsYou && <span className="dock__alert" title="Needs your approval" />}
          </button>
        );
      })}
    </div>
  );
}
