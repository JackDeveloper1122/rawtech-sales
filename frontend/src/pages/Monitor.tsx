import { useState } from 'react';
import { brands, team } from '../data/mock';
import { PageHeader, PresenceDot, Section, Segmented, Stats } from '../components/ui';

type Range = 'now' | 'today' | 'week';
const figures: Record<Range, [string, string, string, string]> = {
  now: ['3', '9', '0', '6 sec'],
  today: ['68', '64', '1', '7 sec'],
  week: ['412', '398', '6', '8 sec'],
};

export default function Monitor() {
  const [range, setRange] = useState<Range>('today');
  const f = figures[range];

  return (
    <>
      <PageHeader title="Monitor" />
      <div className="toolbar">
        <Segmented label="Time range" value={range} onChange={setRange} options={[
          { value: 'now', label: 'Right now' }, { value: 'today', label: 'Today' }, { value: 'week', label: 'Last 7 days' },
        ]} />
        <span className="push muted">Live</span>
      </div>
      <Stats items={[
        { value: f[0], label: 'Incoming chats' },
        { value: f[1], label: 'Served chats' },
        { value: f[2], label: 'Missed chats' },
        { value: f[3], label: 'Avg wait' },
        { value: team.filter((m) => m.presence === 'online').length, label: 'Agents online' },
      ]} />

      <Section title="Agents" right={`${team.length} agents`}>
        <div className="table-wrap">
          <table className="table" style={{ minWidth: 900 }}>
            <thead><tr>
              <th scope="col" style={{ width: '18%' }}>Name</th>
              <th scope="col" style={{ width: '9%' }}>Type</th>
              <th scope="col" style={{ width: '12%' }}>Status</th>
              <th scope="col" style={{ width: '9%' }}>Active</th>
              <th scope="col" style={{ width: '9%' }}>Served</th>
              <th scope="col" style={{ width: '11%' }}>Taken over</th>
              <th scope="col" style={{ width: '8%' }}>Won</th>
              <th scope="col" style={{ width: '11%' }}>Avg reply</th>
              <th scope="col" style={{ width: '13%' }}>Covers</th>
            </tr></thead>
            <tbody>
              {team.map((m) => (
                <tr key={m.id}>
                  <th scope="row"><PresenceDot kind={m.kind} presence={m.presence} />{m.name}</th>
                  <td>{m.kind === 'ai' ? 'AI' : 'Rep'}</td>
                  <td>{m.presence === 'online' ? 'Online' : 'Off shift'}</td>
                  <td>{m.activeChats}</td>
                  <td>{m.servedToday}</td>
                  <td>{m.takenOverToday ?? '-'}</td>
                  <td>{m.wonToday}</td>
                  <td>{m.avgReply}</td>
                  <td>{m.region} {m.category === 'ebook' ? 'e-book' : 'website'}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </Section>

      <Section title="Chats by brand" right="Today">
        <div className="table-wrap">
          <table className="table" style={{ minWidth: 760 }}>
            <thead><tr>
              <th scope="col" style={{ width: '26%' }}>Brand</th>
              <th scope="col" style={{ width: '18%' }}>Agent</th>
              <th scope="col" style={{ width: '14%' }}>Chats</th>
              <th scope="col" style={{ width: '14%' }}>Region</th>
              <th scope="col" style={{ width: '28%' }}>Category</th>
            </tr></thead>
            <tbody>
              {brands.map((b) => (
                <tr key={b.id}>
                  <th scope="row">{b.name}</th>
                  <td>{b.agentName}</td>
                  <td>{b.chatsToday}</td>
                  <td>{b.region}</td>
                  <td>{b.category === 'ebook' ? 'E-book' : 'Website'}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </Section>
    </>
  );
}
