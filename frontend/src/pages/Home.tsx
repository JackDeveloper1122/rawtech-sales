import { ago } from '../lib/format';
import { useChats } from '../state/chats';
import { useLive } from '../state/live';
import Monitor from './Monitor';
import { PageHeader, PresenceDot, Section, Stats, TableNote } from '../components/ui';

export default function Home() {
  const { openChat } = useChats();
  const { home } = useLive();
  const s = home?.stats;

  return (
    <>
      <PageHeader title="Home" />
      <div className="toolbar"><span className="muted">Today, so far (Karachi time)</span><span className="push muted">{home ? 'Live' : 'Loading…'}</span></div>
      <Stats items={[
        { value: s?.chats ?? '–', label: 'Chats' },
        { value: s?.handled_by_ai ?? '–', label: 'Handled by AI' },
        { value: s?.taken_over ?? '–', label: 'Taken over by reps' },
        { value: s?.won ?? '–', label: 'Won' },
        { value: s ? (s.revenue.length ? s.revenue.join(' · ') : '0') : '–', label: 'Revenue' },
      ]} />

      <Section title="Needs your attention" right={home ? `${home.attention.length} items` : ''}>
        <div className="table-wrap">
          <table className="table" style={{ minWidth: 760 }}>
            <thead><tr>
              <th scope="col" style={{ width: '18%' }}>Visitor</th>
              <th scope="col" style={{ width: '34%' }}>Why</th>
              <th scope="col" style={{ width: '18%' }}>Brand</th>
              <th scope="col" style={{ width: '16%' }}>Served by</th>
              <th scope="col" style={{ width: '14%' }}>Waiting</th>
            </tr></thead>
            <tbody>
              {!home && <TableNote cols={5}>Loading…</TableNote>}
              {home?.attention.length === 0 && <TableNote cols={5}>Nothing needs you right now.</TableNote>}
              {home?.attention.map((a) => (
                <tr key={a.conversation_id}>
                  <th scope="row"><button type="button" className="btn btn--link" onClick={() => openChat(a.conversation_id)}>{a.visitor}</button></th>
                  <td>{a.why}</td>
                  <td>{a.brand}</td>
                  <td>{a.served_by}</td>
                  <td>{ago(a.waiting_since)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </Section>

      <Section title="Team right now" right={home ? `${home.team.filter((m) => m.presence === 'online').length} online` : ''}>
        <div className="table-wrap">
          <table className="table" style={{ minWidth: 760 }}>
            <thead><tr>
              <th scope="col" style={{ width: '22%' }}>Name</th>
              <th scope="col" style={{ width: '16%' }}>Status</th>
              <th scope="col" style={{ width: '16%' }}>Active chats</th>
              <th scope="col" style={{ width: '16%' }}>Won today</th>
              <th scope="col" style={{ width: '16%' }}>Revenue today</th>
              <th scope="col" style={{ width: '14%' }}>Covers</th>
            </tr></thead>
            <tbody>
              {!home && <TableNote cols={6}>Loading…</TableNote>}
              {home?.team.map((m) => (
                <tr key={m.id}>
                  <th scope="row"><PresenceDot kind={m.kind} presence={m.presence} />{m.name}</th>
                  <td>{m.status}</td>
                  <td>{m.active_chats}</td>
                  <td>{m.won}</td>
                  <td>{m.revenue.length ? m.revenue.join(' · ') : '-'}</td>
                  <td>{m.covers.replace('E-book', 'e-book').replace('Website', 'website') || '-'}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </Section>
      <Monitor embedded />
    </>
  );
}
