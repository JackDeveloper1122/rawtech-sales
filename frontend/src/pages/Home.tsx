import { useState } from 'react';
import { Link } from 'react-router-dom';
import { useApi } from '../api/useApi';
import type { TeamRow } from '../api/types';
import { ago } from '../lib/format';
import { useChats } from '../state/chats';
import { ErrorBar, PageHeader, PresenceDot, Segmented, Skel } from '../components/ui';
import type { NeedsYouItem } from './NeedsYou';

type Range = 'today' | '7d';
interface Overview {
  stats: { chats: number; handled_by_ai: number; taken_over: number; won: number; revenue: string[] };
  team: TeamRow[];
  brands: { brand: string; region: string; agent: string | null; chats: number; won: number; revenue: string }[];
}

/** One-screen overview: numbers, what needs a person, who is on, which brands are busy. */
export default function Home() {
  const [range, setRange] = useState<Range>('today');
  const { data, error } = useApi<Overview>(`/monitor?range=${range}`, 15000);
  const { data: needs } = useApi<{ count: number; data: NeedsYouItem[] }>('/needs-you', 8000);
  const chats = useChats();
  const [busy, setBusy] = useState<number | null>(null);

  const s = data?.stats;
  const reps = (data?.team ?? []).filter((m) => m.kind !== 'agent');
  const ais = (data?.team ?? []).filter((m) => m.kind === 'agent');
  const aiOnline = ais.filter((m) => m.presence === 'online').length;
  const aiChats = ais.reduce((n, m) => n + m.active_chats, 0);
  const brands = (data?.brands ?? []).filter((b) => b.chats > 0).sort((a, b) => b.chats - a.chats);
  const waiting = needs?.data ?? [];
  const dash = '–';

  const takeOver = async (id: number) => {
    setBusy(id);
    try { await chats.takeOver(id); chats.openChat(id); } finally { setBusy(null); }
  };

  return (
    <>
      <PageHeader title="Home" />
      <div className="home">
        <div className="home__bar">
          <Segmented label="Time range" value={range} onChange={setRange} options={[
            { value: 'today', label: 'Today' }, { value: '7d', label: 'Last 7 days' },
          ]} />
          <span className="muted home__live">{data ? <><span className="live-dot" />Live</> : <Skel w={44} h={10} />}</span>
        </div>
        <ErrorBar message={error} />

        <div className="kpis">
          {[
            { label: 'Chats', value: s?.chats },
            { label: 'Handled by AI', value: s?.handled_by_ai },
            { label: 'Taken over', value: s?.taken_over },
            { label: 'Won', value: s?.won },
            { label: 'Revenue', value: s ? (s.revenue.length ? s.revenue.join(' · ') : '0') : undefined },
          ].map((k) => (
            <div key={k.label} className="kpi">
              <div className="kpi__label">{k.label}</div>
              <div className="kpi__value">{k.value ?? (data ? dash : <Skel w={k.label === 'Revenue' ? 90 : 44} h={24} style={{ marginTop: 4 }} />)}</div>
            </div>
          ))}
        </div>

        <div className="home__grid">
          <div className="home__col">
            <section className="panel">
              <header className="panel__head">
                <h2>Needs you {waiting.length > 0 && <span className="panel__count">{waiting.length}</span>}</h2>
                <Link to="/needs-you" className="panel__link">View all</Link>
              </header>
              {!needs && [0, 1, 2].map((n) => (
                <div key={n} className="row-item" aria-hidden="true">
                  <div className="row-item__main"><Skel w={110} h={9} /><Skel w="70%" h={12} style={{ marginTop: 7 }} /><Skel w={150} h={9} style={{ marginTop: 7 }} /></div>
                  <Skel w={78} h={28} r={4} />
                </div>
              ))}
              {needs && waiting.length === 0 && <p className="panel__empty">All clear. Nothing is waiting for you.</p>}
              {waiting.slice(0, 3).map((it) => (
                <div key={it.id} className="row-item">
                  <div className="row-item__main">
                    <div className="row-item__reason">{it.reason}</div>
                    <div className="row-item__title">{it.summary[0] ?? it.visitor}</div>
                    <div className="row-item__meta">{it.brand} · {ago(it.since)}</div>
                  </div>
                  {it.owner === 'agent'
                    ? <button type="button" className="btn btn--dark btn--sm" disabled={busy === it.id} onClick={() => takeOver(it.id)}>Take over</button>
                    : <button type="button" className="btn btn--sm" onClick={() => chats.openChat(it.id)}>Open</button>}
                </div>
              ))}
            </section>

            <section className="panel">
              <header className="panel__head"><h2>Brands</h2><span className="muted">{range === 'today' ? 'Today' : 'Last 7 days'}</span></header>
              {!data && [0, 1, 2].map((n) => (
                <div key={n} className="skel-item" aria-hidden="true"><Skel w="45%" h={12} /><Skel w={30} h={12} /></div>
              ))}
              {data && brands.length === 0 && <p className="panel__empty">No chats in this period yet.</p>}
              {brands.length > 0 && (
                <table className="mini-table">
                  <thead><tr><th>Brand</th><th>Chats</th><th>Won</th><th>Revenue</th></tr></thead>
                  <tbody>
                    {brands.map((b) => (
                      <tr key={b.brand}>
                        <td><div className="mini-table__name">{b.brand}</div><div className="mini-table__sub">{b.region} · {b.agent ?? '-'}</div></td>
                        <td>{b.chats}</td><td>{b.won}</td><td>{b.revenue}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              )}
            </section>
          </div>

          <section className="panel">
            <header className="panel__head"><h2>Team</h2><span className="muted">{(() => { const n = reps.filter((r) => r.presence === 'online').length; return `${n} rep${n === 1 ? '' : 's'} online`; })()}</span></header>
            {!data && [0, 1, 2, 3].map((n) => (
              <div key={n} className="skel-item" aria-hidden="true"><span style={{ flex: 1 }}><Skel w="55%" h={12} /><Skel w="35%" h={9} style={{ marginTop: 6 }} /></span><Skel w={24} h={12} /></div>
            ))}
            {data && <div className="ai-line">
              <span className="dot dot--ai" />
              <span><b>{aiOnline} AI agents</b> online</span>
              <span className="push muted">{aiChats} active chats</span>
            </div>}
            {data && <table className="mini-table">
              <thead><tr><th>Rep</th><th>Active</th><th>Won</th></tr></thead>
              <tbody>
                {reps.map((m) => (
                  <tr key={m.id}>
                    <td>
                      <div className="mini-table__name"><PresenceDot kind={m.kind} presence={m.presence} />{m.name}</div>
                      <div className="mini-table__sub">{m.status}{m.shift ? ` · ${m.shift}` : ''}</div>
                    </td>
                    <td>{m.active_chats}</td>
                    <td>{m.won}</td>
                  </tr>
                ))}
              </tbody>
            </table>}
          </section>
        </div>
      </div>
    </>
  );
}
