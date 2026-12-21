import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { api } from '../api/client';
import type { ApiConversation } from '../api/types';

/** Open chat windows. Keyed by conversation id; the active one refreshes every few seconds. */
interface ChatsState {
  conversations: Record<number, ApiConversation>;
  docked: number[];
  activeId: number | null;
  error: string | null;
  openChat: (conversationId: number) => void;
  minimize: () => void;
  closeChat: (conversationId: number) => void;
  takeOver: (id: number) => Promise<void>;
  handBack: (id: number) => Promise<void>;
  approve: (id: number) => Promise<void>;
  decline: (id: number) => Promise<void>;
  sendReply: (id: number, text: string) => Promise<void>;
  addNote: (id: number, text: string) => Promise<void>;
  markOutcome: (id: number, outcome: 'won' | 'lost' | 'closed', amount?: number) => Promise<void>;
  saveVisitor: (id: number, fields: { name?: string; email?: string; phone?: string; notes?: string }) => Promise<void>;
}

const ChatsContext = createContext<ChatsState | null>(null);
const DOCK_KEY = 'rt-docked';

function loadDocked(): number[] {
  try { return JSON.parse(sessionStorage.getItem(DOCK_KEY) ?? '[]') as number[]; } catch { return []; }
}

export function ChatsProvider({ children }: { children: ReactNode }) {
  const [conversations, setConversations] = useState<Record<number, ApiConversation>>({});
  const [docked, setDocked] = useState<number[]>(loadDocked);
  const [activeId, setActiveId] = useState<number | null>(null);
  const [error, setError] = useState<string | null>(null);
  const dockedRef = useRef(docked);

  useEffect(() => {
    dockedRef.current = docked;
    try { sessionStorage.setItem(DOCK_KEY, JSON.stringify(docked)); } catch { /* ignore */ }
  }, [docked]);

  const store = useCallback((c: ApiConversation) => setConversations((prev) => ({ ...prev, [c.id]: c })), []);

  const fetchOne = useCallback(async (id: number) => {
    try {
      store(await api<ApiConversation>(`/conversations/${id}`));
    } catch (e) {
      setError((e as Error).message);
      setDocked((d) => d.filter((x) => x !== id));
    }
  }, [store]);

  // Load docked chats once, then keep every docked chat fresh (active one more often).
  useEffect(() => { docked.forEach((id) => { void fetchOne(id); }); }, []); // eslint-disable-line react-hooks/exhaustive-deps
  useEffect(() => {
    const tick = window.setInterval(() => {
      if (document.visibilityState !== 'visible') return;
      if (activeId) void fetchOne(activeId);
    }, 4000);
    const slow = window.setInterval(() => {
      if (document.visibilityState !== 'visible') return;
      dockedRef.current.filter((id) => id !== activeId).forEach((id) => { void fetchOne(id); });
    }, 15000);
    return () => { window.clearInterval(tick); window.clearInterval(slow); };
  }, [activeId, fetchOne]);

  const act = useCallback(async (id: number, path: string, body?: unknown) => {
    setError(null);
    try {
      store(await api<ApiConversation>(`/conversations/${id}/${path}`, { method: 'POST', body: body ?? {} }));
    } catch (e) {
      setError((e as Error).message);
      throw e;
    }
  }, [store]);

  const value = useMemo<ChatsState>(() => ({
    conversations,
    docked,
    activeId,
    error,
    openChat: (id) => {
      setDocked((d) => (d.includes(id) ? d : [...d, id]));
      setActiveId(id);
      void fetchOne(id);
    },
    minimize: () => setActiveId(null),
    closeChat: (id) => {
      setDocked((d) => d.filter((x) => x !== id));
      setActiveId((a) => (a === id ? null : a));
    },
    takeOver: (id) => act(id, 'take-over'),
    handBack: (id) => act(id, 'hand-back'),
    approve: (id) => act(id, 'approve'),
    decline: (id) => act(id, 'decline'),
    sendReply: (id, text) => act(id, 'reply', { text }),
    addNote: (id, text) => act(id, 'note', { text }),
    markOutcome: (id, outcome, amount) => act(id, 'close', { outcome, amount }),
    saveVisitor: async (id, fields) => {
      const c = conversations[id];
      if (!c) return;
      await api(`/visitors/${c.visitor.id}`, { method: 'PATCH', body: fields });
      await fetchOne(id);
    },
  }), [conversations, docked, activeId, error, fetchOne, act]);

  return <ChatsContext.Provider value={value}>{children}</ChatsContext.Provider>;
}

export function useChats() {
  const ctx = useContext(ChatsContext);
  if (!ctx) throw new Error('useChats must be used inside ChatsProvider');
  return ctx;
}
