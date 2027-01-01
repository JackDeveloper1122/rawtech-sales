import { useState } from 'react';
import { useApi } from '../api/useApi';
import type { TeamRow } from '../api/types';
import { categoryLabel } from '../lib/format';
import { ErrorBar, PageHeader, PresenceDot, Section, Segmented, Stats, TableNote } from '../components/ui';

type Range = 'now' | 'today' | '7d';
interface MonitorData {
  stats: { chats: number; open: number; taken_over: number; won: number; unanswered: number };
  team: TeamRow[];
  brands: { brand: string; region: string; category: string; agent: string | null; chats: number; won: number; revenue: string }[];
}

export default function Monitor({ embedded = false }: { embedded?: boolean }) {
  const [range, setRange] = useState<Range>('today');
  const { data, error } = useApi<MonitorData>(`/monitor?range=${range}`, 15000);
  const s = data?.stats;

  return (
    <>
      {!embedded && <PageHeader title="Monitor" />}
      {embedded && <h2 style={{ fontSize: 15, margin: '28px 0 10px' }}>Performance</h2>}
      <div className="toolbar">
        <Segmented label="Time range" value={range} onChange={setRange} options={[
          { value: 'now', label: 'Last 30 mins' }, { value: 'today', label: 'Today' }, { value: '7d', label: 'Last 7 days' },
        ]} />
        <span className="push muted">{data ? 'Live' : 'Loading…'}</span>
      </div>
      <ErrorBar message={error} />
      <Stats items={[
        { value: s?.chats ?? '–', label: 'Chats' },
        { value: s?.open ?? '–', label: 'Still open' },
        { value: s?.taken_over ?? '–', label: 'Taken over' },
        { value: s?.won ?? '–', label: 'Won' },
        { value: s?.unanswered ?? '–', label: 'No reply yet' },
      ]} />

      <Section title="Agents and reps" right={data ? `${data.team.length} total` : ''}>
        <div className="table-wrap">
          <table className="table" style={{ minWidth: 860 }}>
            <thead><tr>
              <th scope="col" style={{ width: '20%' }}>Name</th>
              <th scope="col" style={{ width: '9%' }}>Type</th>
              <th scope="col" style={{ width: '13%' }}>Status</th>
              <th scope="col" style={{ width: '13%' }}>Shift</th>
              <th scope="col" style={{ width: '10%' }}>Active</th>
              <th scope="col" style={{ width: '9%' }}>Won</th>
              <th scope="col" style={{ width: '13%' }}>Revenue</th>
              <th scope="col" style={{ width: '13%' }}>Covers</th>
            </tr></thead>
            <tbody>
              {!data && <TableNote cols={8}>Loading…</TableNote>}
              {data?.team.map((m) => (
                <tr key={m.id}>
                  <th scope="row"><PresenceDot kind={m.kind} presence={m.presence} />{m.name}</th>
                  <td>{m.kind === 'agent' ? 'AI' : 'Rep'}</td>
                  <td>{m.status}</td>
                  <td>{m.shift ?? (m.kind === 'agent' ? '24/7' : '-')}</td>
                  <td>{m.active_chats}</td>
                  <td>{m.won}</td>
                  <td>{m.revenue.length ? m.revenue.join(' · ') : '-'}</td>
                  <td>{m.covers}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </Section>

      <Section title="Chats by brand">
        <div className="table-wrap">
          <table className="table" style={{ minWidth: 760 }}>
            <thead><tr>
              <th scope="col" style={{ width: '26%' }}>Brand</th>
              <th scope="col" style={{ width: '16%' }}>Agent</th>
              <th scope="col" style={{ width: '12%' }}>Region</th>
              <th scope="col" style={{ width: '14%' }}>Category</th>
              <th scope="col" style={{ width: '10%' }}>Chats</th>
              <th scope="col" style={{ width: '10%' }}>Won</th>
              <th scope="col" style={{ width: '12%' }}>Revenue</th>
            </tr></thead>
            <tbody>
              {!data && <TableNote cols={7}>Loading…</TableNote>}
              {data?.brands.length === 0 && <TableNote cols={7}>No brands yet.</TableNote>}
              {data?.brands.map((b) => (
                <tr key={b.brand}>
                  <th scope="row">{b.brand}</th>
                  <td>{b.agent ?? '-'}</td>
                  <td>{b.region}</td>
                  <td>{categoryLabel(b.category)}</td>
                  <td>{b.chats}</td>
                  <td>{b.won}</td>
                  <td>{b.revenue}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </Section>
    </>
  );
}
