import { useMemo, useState } from 'react';
import { brandById, visitors } from '../data/mock';
import type { Visitor } from '../data/types';
import { useChats } from '../state/chats';
import { PageHeader, Section, Segmented } from '../components/ui';

type GroupBy = 'activity' | 'brand' | 'lead';

export default function Visitors() {
  const { openChat, conversations } = useChats();
  const [view, setView] = useState<'list' | 'visual'>('list');
  const [groupBy, setGroupBy] = useState<GroupBy>('activity');
  const [q, setQ] = useState('');

  const filtered = visitors.filter((v) => {
    const s = q.trim().toLowerCase();
    if (!s) return true;
    return [v.name, v.viewing, brandById(v.brandId)?.name ?? ''].some((x) => x.toLowerCase().includes(s));
  });

  const groups = useMemo(() => {
    const by = new Map<string, Visitor[]>();
    const key = (v: Visitor) =>
      groupBy === 'activity' ? (v.activity === 'served' ? 'Currently served' : 'Browsing')
        : groupBy === 'brand' ? (brandById(v.brandId)?.name ?? 'Other')
          : v.lead ? `${v.lead.label} leads` : 'No lead yet';
    filtered.forEach((v) => by.set(key(v), [...(by.get(key(v)) ?? []), v]));
    return [...by.entries()];
  }, [filtered, groupBy]);

  const servedBy = (v: Visitor) => {
    const c = conversations[v.id];
    if (!c) return v.servedBy ?? '-';
    return c.owner === 'agent' ? `${c.aiAgent} (AI)` : c.rep;
  };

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

      {view === 'visual' ? (
        <Section title="Visual view">
          <div style={{ display: 'flex', flexWrap: 'wrap', gap: 12, padding: '8px 0 12px' }}>
            {filtered.map((v) => (
              <button key={v.id} type="button" className="btn" style={{ height: 'auto', padding: 10, display: 'flex', alignItems: 'center', gap: 8, fontWeight: 400 }} onClick={() => openChat(v.id)}>
                <span className="dock__swatch" style={{ background: v.color }} />
                <span style={{ textAlign: 'left' }}><b>{v.name}</b><br /><span className="muted">{v.viewing}</span></span>
              </button>
            ))}
          </div>
        </Section>
      ) : groups.map(([title, rows]) => (
        <Section key={title} title={title} right={`Visitors: ${rows.length}`}>
          <div className="table-wrap">
            <table className="table" style={{ minWidth: 900 }}>
              <thead><tr>
                <th scope="col" style={{ width: '3%' }}><span className="sr-only">Type</span></th>
                <th scope="col" style={{ width: '17%' }}>Visitor</th>
                <th scope="col" style={{ width: '8%' }}>Online</th>
                <th scope="col" style={{ width: '13%' }}>Served by</th>
                <th scope="col" style={{ width: '28%' }}>Viewing</th>
                <th scope="col" style={{ width: '13%' }}>Brand</th>
                <th scope="col" style={{ width: '9%' }}>Lead</th>
                <th scope="col" style={{ width: '9%' }}>Visits</th>
              </tr></thead>
              <tbody>
                {rows.map((v) => (
                  <tr key={v.id}>
                    <td><span className="type-icon" style={{ background: v.activity === 'served' ? '#8BC34A' : '#B0B6BC' }} /></td>
                    <th scope="row"><button type="button" className="btn btn--link" onClick={() => openChat(v.id)}>{v.name}</button></th>
                    <td>{v.online}</td>
                    <td>{servedBy(v)}</td>
                    <td className="cell-ellipsis"><span className="count-chip">{v.pagesViewed}</span>{v.viewing}</td>
                    <td>{brandById(v.brandId)?.name}</td>
                    <td className={v.lead?.label === 'Hot' ? 'tone-hot' : ''}>{v.lead ? `${v.lead.label} ${v.lead.score}` : '-'}</td>
                    <td>{v.visits || '-'}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </Section>
      ))}
    </>
  );
}
