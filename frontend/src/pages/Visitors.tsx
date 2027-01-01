import { useMemo, useState } from 'react';
import type { ApiVisitor } from '../api/types';
import { ago } from '../lib/format';
import { useChats } from '../state/chats';
import { useLive } from '../state/live';
import { PageHeader, Section, Segmented, SkelLines, TableNote } from '../components/ui';
import { VisitorDetails, placeName } from '../components/VisitorDetails';

type GroupBy = 'activity' | 'brand' | 'lead';

export default function Visitors() {
  const { openChat } = useChats();
  const { visitors } = useLive();
  const [view, setView] = useState<'list' | 'visual'>('list');
  const [groupBy, setGroupBy] = useState<GroupBy>('activity');
  const [q, setQ] = useState('');
  const [card, setCard] = useState<string | null>(null);

  const cardVisitor = card ? [...(visitors?.served ?? []), ...(visitors?.browsing ?? [])].find((v) => v.id === card) ?? null : null;
  const all = useMemo(() => [...(visitors?.served ?? []), ...(visitors?.browsing ?? [])], [visitors]);
  const filtered = all.filter((v) => {
    const s = q.trim().toLowerCase();
    return !s || [v.name, v.viewing ?? '', v.brand, v.email ?? ''].some((x) => x.toLowerCase().includes(s));
  });

  const groups = useMemo(() => {
    const by = new Map<string, ApiVisitor[]>();
    const key = (v: ApiVisitor) =>
      groupBy === 'activity' ? (v.state === 'chatting' ? 'Currently served' : 'Browsing')
        : groupBy === 'brand' ? v.brand
          : v.lead_score ? `${v.lead_label} leads` : 'No lead yet';
    filtered.forEach((v) => by.set(key(v), [...(by.get(key(v)) ?? []), v]));
    return [...by.entries()];
  }, [filtered, groupBy]);

  const open = (v: ApiVisitor) => { if (v.conversation_id) openChat(v.conversation_id); };

  return (
    <>
      <PageHeader title="Visitors" />
      <div className="toolbar">
        <Segmented label="Layout" value={view} onChange={setView} options={[{ value: 'list', label: 'List' }, { value: 'visual', label: 'Visual' }]} />
        <span className="push muted">Total: {filtered.length}</span>
      </div>
      <div className="toolbar">
        <label htmlFor="group" className="sr-only">Group by</label>
        <select id="group" className="field" style={{ minWidth: 260, fontWeight: 600 }} value={groupBy} onChange={(e) => setGroupBy(e.target.value as GroupBy)}>
          <option value="activity">Group by Activity</option>
          <option value="brand">Group by Brand</option>
          <option value="lead">Group by Lead score</option>
        </select>
        <label htmlFor="vsearch" className="sr-only">Search visitors</label>
        <input id="vsearch" className="search push" placeholder="Search" value={q} onChange={(e) => setQ(e.target.value)} />
      </div>

      {!visitors && <div style={{ padding: '18px 30px' }}><SkelLines lines={6} /></div>}
      {visitors && filtered.length === 0 && <div className="empty">{q ? 'No visitors match your search.' : 'No visitors on your sites right now.'}</div>}

      {view === 'visual' ? (
        filtered.length > 0 && (
          <Section title="Visual view">
            <div style={{ display: 'flex', flexWrap: 'wrap', gap: 12, padding: '8px 0 12px' }}>
              {filtered.map((v) => (
                <button key={v.id} type="button" className="btn" disabled={!v.conversation_id} style={{ height: 'auto', padding: 10, display: 'flex', alignItems: 'center', gap: 8, fontWeight: 400 }} onClick={() => open(v)}>
                  <span className="dock__swatch" style={{ background: v.color }} />
                  <span style={{ textAlign: 'left' }}><b>{v.name}</b><br /><span className="muted">{v.viewing ?? v.brand}</span></span>
                </button>
              ))}
            </div>
          </Section>
        )
      ) : groups.map(([title, rows]) => (
        <Section key={title} title={title} right={`Visitors: ${rows.length}`}>
          <div className="table-wrap">
            <table className="table" style={{ minWidth: 900 }}>
              <thead><tr>
                <th scope="col" style={{ width: '3%' }}><span className="sr-only">Type</span></th>
                <th scope="col" style={{ width: '15%' }}>Visitor</th>
                <th scope="col" style={{ width: '8%' }}>Last seen</th>
                <th scope="col" style={{ width: '11%' }}>Served by</th>
                <th scope="col" style={{ width: '24%' }}>Viewing</th>
                <th scope="col" style={{ width: '15%' }}>Location</th>
                <th scope="col" style={{ width: '11%' }}>Brand</th>
                <th scope="col" style={{ width: '8%' }}>Lead</th>
                <th scope="col" style={{ width: '5%' }}>Visits</th>
              </tr></thead>
              <tbody>
                {rows.length === 0 && <TableNote cols={9}>None</TableNote>}
                {rows.map((v) => (
                  <tr key={v.id}>
                    <td><span className="type-icon" style={{ background: v.state === 'chatting' ? '#8BC34A' : '#B0B6BC' }} /></td>
                    <th scope="row">
                      {v.conversation_id
                        ? <button type="button" className="btn btn--link" onClick={() => open(v)}>{v.name}</button>
                        : <button type="button" className="btn btn--link" onClick={() => setCard(v.id)}>{v.name}</button>}
                    </th>
                    <td>{ago(v.last_seen_at)}</td>
                    <td>{v.served_by ?? '-'}</td>
                    <td className="cell-ellipsis" title={v.viewing_url ?? ''}><span className="count-chip">{v.path.length}</span>{v.viewing ?? '-'}</td>
                    <td className="cell-ellipsis" title={v.ip ?? ''}>{placeName(v)}</td>
                    <td>{v.brand}</td>
                    <td className={v.lead_label === 'Hot' ? 'tone-hot' : ''}>{v.lead_score ? `${v.lead_label} ${v.lead_score}` : '-'}</td>
                    <td>{v.visits || '-'}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </Section>
      ))}
      {cardVisitor && (
        <aside className="visitor-card" aria-label={`Visitor ${cardVisitor.name}`}>
          <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between' }}>
            <b style={{ fontSize: 15 }}>{cardVisitor.name}</b>
            <button type="button" className="btn btn--link" onClick={() => setCard(null)}>Close</button>
          </div>
          <span className="muted">{cardVisitor.brand} · {cardVisitor.online ? 'Online now' : `Last seen ${ago(cardVisitor.last_seen_at)}`} · {cardVisitor.visits} visit{cardVisitor.visits === 1 ? '' : 's'}</span>
          <VisitorDetails visitor={cardVisitor} mapHeight={170} />
          <div className="side-box">
            <b>Visitor path</b>
            {cardVisitor.path.length === 0 && <span className="muted">-</span>}
            {cardVisitor.path.map((p, i) => <span key={`${p}-${i}`} className="muted">{p}</span>)}
          </div>
        </aside>
      )}
    </>
  );
}
