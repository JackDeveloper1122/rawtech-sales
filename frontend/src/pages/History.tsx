import { useEffect, useState } from 'react';
import { useApi } from '../api/useApi';
import type { HistoryRow } from '../api/types';
import { since } from '../lib/format';
import { useChats } from '../state/chats';
import { ErrorBar, PageHeader, Segmented, TableNote } from '../components/ui';

type Filter = 'all' | 'agent' | 'human' | 'won';

export default function History() {
  const { openChat } = useChats();
  const [input, setInput] = useState('');
  const [q, setQ] = useState('');
  const [filter, setFilter] = useState<Filter>('all');
  const [page, setPage] = useState(1);

  // Search after typing stops for a moment.
  useEffect(() => {
    const t = window.setTimeout(() => { setQ(input.trim()); setPage(1); }, 350);
    return () => window.clearTimeout(t);
  }, [input]);

  const params = new URLSearchParams({ page: String(page) });
  if (q) params.set('q', q);
  if (filter === 'won') params.set('status', 'won');
  if (filter === 'agent' || filter === 'human') params.set('served', filter);

  const { data, error, loading } = useApi<{ data: HistoryRow[]; meta: { page: number; pages: number; total: number } }>(`/history?${params}`);
  const rows = data?.data ?? [];
  const meta = data?.meta;

  return (
    <>
      <PageHeader title="History" />
      <div className="toolbar">
        <label htmlFor="hsearch" className="sr-only">Search history</label>
        <input id="hsearch" className="search" placeholder="Search names, emails, messages" value={input} onChange={(e) => setInput(e.target.value)} />
        {input && <button type="button" className="btn" onClick={() => setInput('')}>Clear search</button>}
        <Segmented label="Show" value={filter} onChange={(f) => { setFilter(f); setPage(1); }} options={[
          { value: 'all', label: 'All' }, { value: 'agent', label: 'AI only' }, { value: 'human', label: 'Reps joined' }, { value: 'won', label: 'Won' },
        ]} />
        <div className="push pager">
          <span className="muted">{meta ? `${meta.total} chats` : ''}</span>
          <div className="pager__box">
            <button type="button" aria-label="Previous page" disabled={!meta || page <= 1} onClick={() => setPage((p) => p - 1)}>‹</button>
            <span>Page {meta?.page ?? page} of {Math.max(1, meta?.pages ?? 1)}</span>
            <button type="button" aria-label="Next page" disabled={!meta || page >= meta.pages} onClick={() => setPage((p) => p + 1)}>›</button>
          </div>
        </div>
      </div>
      <ErrorBar message={error} />
      <div className="table-wrap" style={{ padding: '0 30px' }}>
        <table className="table" style={{ minWidth: 980 }}>
          <thead><tr>
            <th scope="col" style={{ width: '13%' }}>Name</th>
            <th scope="col" style={{ width: '14%' }}>Served by</th>
            <th scope="col" style={{ width: '14%' }}>Brand</th>
            <th scope="col" style={{ width: '10%' }}>When</th>
            <th scope="col" style={{ width: '11%' }}>Result</th>
            <th scope="col" style={{ width: '38%' }}>Messages</th>
          </tr></thead>
          <tbody>
            {loading && !data && <TableNote cols={6}>Loading…</TableNote>}
            {data && rows.length === 0 && <TableNote cols={6}>No chats match.</TableNote>}
            {rows.map((r) => (
              <tr key={r.id}>
                <th scope="row"><button type="button" className="btn btn--link" onClick={() => openChat(r.id)}>{r.visitor}</button></th>
                <td>{r.served_by}</td>
                <td>{r.brand}</td>
                <td>{since(r.date)}</td>
                <td className={r.status === 'won' ? 'tone-won' : r.status === 'lost' ? 'tone-lost' : ''}>
                  {r.status === 'won' ? `Won ${r.won_amount ?? ''}` : r.status === 'open' ? 'Open' : r.status === 'lost' ? 'Lost' : '-'}
                </td>
                <td className="cell-ellipsis"><span className="count-chip">{r.messages}</span>{r.preview}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </>
  );
}
