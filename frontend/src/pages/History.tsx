import { useState } from 'react';
import { historyRows } from '../data/mock';
import { PageHeader, Segmented } from '../components/ui';

type Filter = 'all' | 'ai' | 'reps' | 'won';

export default function History() {
  const [q, setQ] = useState('');
  const [filter, setFilter] = useState<Filter>('all');

  const rows = historyRows.filter((r) => {
    if (filter === 'ai' && !r.agent.includes('(AI)')) return false;
    if (filter === 'reps' && r.agent.includes('(AI)')) return false;
    if (filter === 'won' && r.resultTone !== 'won') return false;
    const s = q.trim().toLowerCase();
    return !s || [r.name, r.agent, r.brand, r.preview].some((x) => x.toLowerCase().includes(s));
  });

  return (
    <>
      <PageHeader title="History" />
      <div className="toolbar">
        <label htmlFor="hsearch" className="sr-only">Search history</label>
        <input id="hsearch" className="search" placeholder="Search" value={q} onChange={(e) => setQ(e.target.value)} />
        <button type="button" className="btn" onClick={() => setQ('')}>Clear search</button>
        <Segmented label="Show" value={filter} onChange={setFilter} options={[
          { value: 'all', label: 'All' }, { value: 'ai', label: 'AI agents' }, { value: 'reps', label: 'Reps' }, { value: 'won', label: 'Won' },
        ]} />
        <div className="push" style={{ display: 'flex', alignItems: 'center', gap: 10 }}>
          <span>0 unread</span>
          <div style={{ display: 'flex', alignItems: 'center', border: '1px solid var(--line-strong)', borderRadius: 3, height: 30 }}>
            <button type="button" aria-label="Previous page" style={{ width: 30, height: 28, border: 0, borderRight: '1px solid var(--line-strong)', background: 'var(--panel)' }}>‹</button>
            <span style={{ padding: '0 12px', fontWeight: 600, fontSize: 12 }}>Page 1 of 4,237</span>
            <button type="button" aria-label="Next page" style={{ width: 30, height: 28, border: 0, borderLeft: '1px solid var(--line-strong)', background: '#fff' }}>›</button>
          </div>
        </div>
      </div>
      <div className="table-wrap" style={{ padding: '0 30px' }}>
        <table className="table" style={{ minWidth: 980 }}>
          <thead><tr>
            <th scope="col" style={{ width: '12%' }}>Name</th>
            <th scope="col" style={{ width: '14%' }}>Agent</th>
            <th scope="col" style={{ width: '12%' }}>Brand</th>
            <th scope="col" style={{ width: '10%' }}>Time</th>
            <th scope="col" style={{ width: '10%' }}>Result</th>
            <th scope="col" style={{ width: '42%' }}>Messages</th>
          </tr></thead>
          <tbody>
            {rows.map((r) => (
              <tr key={r.id}>
                <th scope="row"><a href="#">{r.name}</a></th>
                <td>{r.agent}</td>
                <td>{r.brand}</td>
                <td>{r.time}</td>
                <td className={r.resultTone === 'won' ? 'tone-won' : r.resultTone === 'lost' ? 'tone-lost' : ''}>{r.result}</td>
                <td className="cell-ellipsis"><span className="count-chip">{r.messages}</span>{r.preview}</td>
              </tr>
            ))}
            {rows.length === 0 && <tr><td colSpan={6} className="muted">No chats match your search.</td></tr>}
          </tbody>
        </table>
      </div>
    </>
  );
}
