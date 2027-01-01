import { useState } from 'react';
import { api } from '../api/client';
import { useApi } from '../api/useApi';
import { ago } from '../lib/format';
import { useChats } from '../state/chats';
import { PageHeader, Section, Skel } from '../components/ui';

export interface NeedsYouItem {
  id: number;
  visitor: string;
  visitor_id: string;
  brand: string;
  agent: string;
  reason: string;
  note: string | null;
  can_approve: boolean;
  owner: 'agent' | 'human';
  since: string;
  summary: string[];
}

/** Every chat waiting for a person, with the 3-line brief and one-click actions. */
export default function NeedsYou() {
  const { data, error, reload } = useApi<{ count: number; data: NeedsYouItem[] }>('/needs-you', 8000);
  const chats = useChats();
  const [busy, setBusy] = useState<number | null>(null);

  const act = async (id: number, fn: () => Promise<unknown>, open = false) => {
    setBusy(id);
    try {
      await fn();
      if (open) chats.openChat(id);
      reload();
    } finally {
      setBusy(null);
    }
  };

  const items = data?.data ?? [];

  return (
    <>
      <PageHeader title="Needs you" />
      <Section title="Chats waiting for a person" right={data ? `${items.length} waiting` : ''}>
        {error && <p className="tone-lost">{error}</p>}
        {data && items.length === 0 && <p className="muted needs-empty">All clear. Nothing is waiting for you right now.</p>}
        <div className="needs-list">
          {!data && !error && [0, 1, 2].map((n) => (
            <div key={n} className="needs-card" aria-hidden="true">
              <div className="needs-card__top"><Skel w={150} h={12} /><Skel w={140} h={10} /></div>
              <Skel w="60%" h={13} /><Skel w="45%" h={11} /><Skel w="50%" h={11} />
              <div className="needs-card__actions"><Skel w={86} h={30} r={4} /><Skel w={76} h={30} r={4} /></div>
            </div>
          ))}
          {items.map((it) => (
            <article key={it.id} className="needs-card">
              <div className="needs-card__top">
                <span className="needs-card__reason">{it.reason}</span>
                <span className="muted">{it.brand} · {ago(it.since)}</span>
              </div>
              <div className="needs-card__brief">
                {it.summary.map((line, i) => <div key={i} className={i === 0 ? 'needs-card__who' : ''}>{line}</div>)}
              </div>
              {it.note && <div className="needs-card__note muted">{it.agent}: {it.note}</div>}
              <div className="needs-card__actions">
                {it.can_approve && (
                  <button type="button" className="btn btn--green" disabled={busy === it.id} onClick={() => act(it.id, () => chats.approve(it.id))}>Approve</button>
                )}
                {it.owner === 'agent'
                  ? <button type="button" className="btn btn--dark" disabled={busy === it.id} onClick={() => act(it.id, () => chats.takeOver(it.id), true)}>Take over</button>
                  : <button type="button" className="btn btn--dark" onClick={() => chats.openChat(it.id)}>Open chat</button>}
                <button type="button" className="btn" disabled={busy === it.id} onClick={() => act(it.id, () => api(`/conversations/${it.id}/dismiss`, { method: 'POST' }))}>Handled</button>
              </div>
            </article>
          ))}
        </div>
      </Section>
    </>
  );
}
