import { useEffect, useState } from 'react';
import { useApi } from '../api/useApi';
import type { HistoryRow } from '../api/types';
import { since } from '../lib/format';
import { useChats } from '../state/chats';
import { ErrorBar, PageHeader, TableNote } from '../components/ui';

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
        <div className="search-group">
          <label htmlFor="hfilter" className="sr-only">Show</label>
          <select id="hfilter" value={filter} onChange={(e) => { setFilter(e.target.value as Filter); setPage(1); }}>
            <option value="all">All</option><option value="agent">AI only</option><option value="human">Reps joined</option><option value="won">Won</option>
          </select>
          <label htmlFor="hsearch" className="sr-only">Search history</label>
          <input id="hsearch" placeholder="Search" value={input} onChange={(e) => setInput(e.target.value)} />
        </div>
        <button type="button" className="btn" onClick={() => { setInput(''); setFilter('all'); setPage(1); }}>Clear search</button>
        <div className="push pager">
          <span>{meta ? `${meta.total} chats` : ''}</span>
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
            <th scope="col" style={{ width: '12%' }}>Agent</th>
            <th scope="col" style={{ width: '11%' }}>Time</th>
            <th scope="col" style={{ width: '7%' }}>Rating</th>
            <th scope="col" style={{ width: '57%' }}>Messages</th>
          </tr></thead>
          <tbody>
            {loading && !data && <TableNote cols={5}>Loading…</TableNote>}
            {data && rows.length === 0 && <TableNote cols={5}>No chats match.</TableNote>}
            {rows.map((r) => (
              <tr key={r.id}>
                <th scope="row"><button type="button" className="btn btn--link" onClick={() => openChat(r.id)}>{r.visitor}</button></th>
                <td>{r.served_by}</td>
                <td>{since(r.date)}</td>
                <td title={r.status === 'won' ? `Won ${r.won_amount ?? ''}` : r.brand}>{r.status === 'won' ? <span className="tone-won">Won</span> : '-'}</td>
                <td className="cell-ellipsis"><span className="count-chip">{r.messages}</span>{r.preview}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </>
  );
}
