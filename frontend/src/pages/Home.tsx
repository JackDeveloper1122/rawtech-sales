import { brandById, team, visitors } from '../data/mock';
import { useChats } from '../state/chats';
import { PageHeader, PresenceDot, Section, Stats } from '../components/ui';

export default function Home() {
  const { conversations, openChat } = useChats();

  const attention = [
    ...Object.values(conversations)
      .filter((c) => c.approval)
      .map((c) => ({ visitorId: c.visitorId, why: `Price approval: ${c.approval!.total} custom package`, waiting: '2 mins' })),
    { visitorId: 'v-4817', why: 'Hot lead (90), ready to pay', waiting: '1 min' },
    { visitorId: 'v-4819', why: 'Wants a sample before buying', waiting: '3 mins' },
  ];

  return (
    <>
      <PageHeader title="Home" />
      <div className="toolbar"><span className="muted">Today, so far</span><span className="push muted">Updated just now</span></div>
      <Stats items={[
        { value: '68', label: 'Chats' },
        { value: '51', label: 'Handled by AI' },
        { value: '17', label: 'Taken over by reps' },
        { value: '14', label: 'Won' },
        { value: '$4,920', label: 'Revenue' },
        { value: '4 sec', label: 'First reply' },
      ]} />

      <Section title="Needs your attention" right={`${attention.length} items`}>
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
              {attention.map((a) => {
                const v = visitors.find((x) => x.id === a.visitorId)!;
                return (
                  <tr key={a.visitorId + a.why}>
                    <th scope="row"><button type="button" className="btn btn--link" onClick={() => openChat(v.id)}>{v.name}</button></th>
                    <td>{a.why}</td>
                    <td>{brandById(v.brandId)?.name}</td>
                    <td>{v.servedBy}</td>
                    <td>{a.waiting}</td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      </Section>

      <Section title="Team right now" right={`${team.filter((m) => m.presence === 'online').length} online`}>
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
              {team.slice(0, 7).map((m) => (
                <tr key={m.id}>
                  <th scope="row"><PresenceDot kind={m.kind} presence={m.presence} />{m.name}{m.kind === 'ai' ? ' (AI)' : ''}</th>
                  <td>{m.presence === 'online' ? 'Online' : 'Off shift'}</td>
                  <td>{m.activeChats}</td>
                  <td>{m.wonToday}</td>
                  <td>{m.revenueToday}</td>
                  <td>{m.region} {m.category === 'ebook' ? 'e-book' : 'website'}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </Section>
    </>
  );
}
