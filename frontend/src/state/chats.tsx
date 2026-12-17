import { createContext, useCallback, useContext, useMemo, useState, type ReactNode } from 'react';
import { conversations as seedConversations, currentUser } from '../data/mock';
import type { ChatMessage, Conversation } from '../data/types';

interface ChatsState {
  conversations: Record<string, Conversation>;
  docked: string[];
  activeId: string | null;
  openChat: (visitorId: string) => void;
  minimize: () => void;
  closeChat: (visitorId: string) => void;
  takeOver: (visitorId: string) => void;
  handBack: (visitorId: string) => void;
  approve: (visitorId: string) => void;
  sendReply: (visitorId: string, text: string) => void;
  addNote: (visitorId: string, text: string) => void;
  suggestReply: (visitorId: string) => string;
}

const ChatsContext = createContext<ChatsState | null>(null);

const now = () => new Date().toLocaleTimeString('en-GB', { hour: 'numeric', minute: '2-digit', hour12: true }).toUpperCase();
let counter = 0;
const msg = (author: ChatMessage['author'], text: string): ChatMessage => ({ id: `n${++counter}`, author, text, time: now() });

export function ChatsProvider({ children }: { children: ReactNode }) {
  const [conversations, setConversations] = useState(seedConversations);
  const [docked, setDocked] = useState<string[]>(['v-4821', 'v-4819']);
  const [activeId, setActiveId] = useState<string | null>('v-4821');

  const update = useCallback((id: string, fn: (c: Conversation) => Conversation) => {
    setConversations((prev) => (prev[id] ? { ...prev, [id]: fn(prev[id]) } : prev));
  }, []);

  const openChat = useCallback((id: string) => {
    setDocked((d) => (d.includes(id) ? d : [...d, id]));
    setActiveId(id);
  }, []);

  const value = useMemo<ChatsState>(() => ({
    conversations,
    docked,
    activeId,
    openChat,
    minimize: () => setActiveId(null),
    closeChat: (id) => {
      setDocked((d) => d.filter((x) => x !== id));
      setActiveId((a) => (a === id ? null : a));
    },
    takeOver: (id) => update(id, (c) => ({ ...c, owner: 'human' })),
    handBack: (id) => update(id, (c) => ({ ...c, owner: 'agent' })),
    approve: (id) => update(id, (c) => {
      if (!c.approval) return c;
      return {
        ...c,
        approval: null,
        messages: [
          ...c.messages,
          msg('agent', `good news, that all comes to ${c.approval.total} all in`),
          msg('agent', 'when would you need it by? then i’ll send your link'),
        ],
      };
    }),
    sendReply: (id, text) => update(id, (c) => (c.owner === 'human' ? { ...c, messages: [...c.messages, msg('human', text)] } : c)),
    addNote: (id, text) => update(id, (c) => ({ ...c, messages: [...c.messages, msg('note', text)] })),
    suggestReply: (id) => {
      const c = conversations[id];
      if (!c) return '';
      if (c.approval) return `for everything you asked for i can do ${c.approval.total} all in. shall i send the link?`;
      return 'when would you need it by? that helps me lock it in for you';
    },
  }), [conversations, docked, activeId, openChat, update]);

  return <ChatsContext.Provider value={value}>{children}</ChatsContext.Provider>;
}

export function useChats() {
  const ctx = useContext(ChatsContext);
  if (!ctx) throw new Error('useChats must be used inside ChatsProvider');
  return ctx;
}

export const repName = currentUser.name;
