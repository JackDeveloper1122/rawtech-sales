import { useState } from 'react';
import { agentNames, pricingRules, shortcuts, team } from '../data/mock';
import { PageHeader, Section } from '../components/ui';

type Tab = 'agents' | 'shortcuts' | 'handover' | 'pricing' | 'widget';
const tabs: { id: Tab; label: string }[] = [
  { id: 'agents', label: 'Agents & reps' },
  { id: 'shortcuts', label: 'Shortcuts' },
  { id: 'handover', label: 'Handover rules' },
  { id: 'pricing', label: 'Pricing rules' },
  { id: 'widget', label: 'Chat widget' },
];

const ruleLabels = [
  ['score', 'Lead score reaches 85'],
  ['deal', 'Deal is above the approval amount'],
  ['human', 'Visitor asks for a person'],
  ['upset', 'Visitor sounds upset'],
  ['custom', 'Custom request with no set price'],
] as const;

export default function Settings() {
  const [tab, setTab] = useState<Tab>('agents');
  const [rules, setRules] = useState<Record<string, boolean>>({ score: true, deal: true, human: true, upset: true, custom: true });

  return (
    <>
      <PageHeader title="Settings" />
      <div className="settings">
        <div className="settings__nav" role="tablist" aria-label="Settings sections">
          {tabs.map((t) => (
            <button key={t.id} type="button" role="tab" aria-selected={tab === t.id} className={tab === t.id ? 'on' : ''} onClick={() => setTab(t.id)}>{t.label}</button>
          ))}
        </div>
        <div className="settings__main">
          {tab === 'agents' && (
            <>
              <Section title="AI agents" right="2 agents">
                <div className="table-wrap">
                  <table className="table" style={{ minWidth: 700 }}>
                    <thead><tr>
                      <th scope="col" style={{ width: '24%' }}>Agent</th>
                      <th scope="col" style={{ width: '18%' }}>US name</th>
                      <th scope="col" style={{ width: '18%' }}>UK name</th>
                      <th scope="col" style={{ width: '18%' }}>AU name</th>
                      <th scope="col" style={{ width: '22%' }}>Tone</th>
                    </tr></thead>
                    <tbody>
                      <tr><th scope="row">E-book agent (female)</th><td>{agentNames.ebook.US}</td><td>{agentNames.ebook.UK}</td><td>{agentNames.ebook.AU}</td><td>Warm, casual</td></tr>
                      <tr><th scope="row">Website agent (male)</th><td>{agentNames.website.US}</td><td>{agentNames.website.UK}</td><td>{agentNames.website.AU}</td><td>Friendly, direct</td></tr>
                    </tbody>
                  </table>
                </div>
              </Section>
              <Section title="Reps" right={<button type="button" className="btn">Add rep</button>}>
                <div className="table-wrap">
                  <table className="table" style={{ minWidth: 700 }}>
                    <thead><tr>
                      <th scope="col" style={{ width: '20%' }}>Rep</th>
                      <th scope="col" style={{ width: '20%' }}>Category</th>
                      <th scope="col" style={{ width: '14%' }}>Region</th>
                      <th scope="col" style={{ width: '26%' }}>Shift (Karachi time)</th>
                      <th scope="col" style={{ width: '20%' }}>Status</th>
                    </tr></thead>
                    <tbody>
                      {team.filter((m) => m.kind === 'rep').map((m) => (
                        <tr key={m.id}><th scope="row">{m.name}</th><td>{m.category === 'ebook' ? 'E-book' : 'Website'}</td><td>{m.region}</td><td>{m.shift}</td><td>Active</td></tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              </Section>
            </>
          )}

          {tab === 'shortcuts' && (
            <Section title="Shortcuts" right={<button type="button" className="btn">Add shortcut</button>}>
              <div className="table-wrap">
                <table className="table" style={{ minWidth: 700 }}>
                  <thead><tr>
                    <th scope="col" style={{ width: '16%' }}>Shortcut</th>
                    <th scope="col" style={{ width: '64%' }}>Message</th>
                    <th scope="col" style={{ width: '20%' }}>Used</th>
                  </tr></thead>
                  <tbody>
                    {shortcuts.map((s) => <tr key={s.key}><th scope="row">{s.key}</th><td>{s.text}</td><td>{s.used} times</td></tr>)}
                  </tbody>
                </table>
              </div>
            </Section>
          )}

          {tab === 'handover' && (
            <section className="section" style={{ display: 'flex', flexDirection: 'column', gap: 6 }}>
              <h2 style={{ margin: '0 0 6px', fontSize: 14 }}>Send the chat to a rep when</h2>
              {ruleLabels.map(([id, label]) => (
                <label key={id} className="check-row">
                  <input type="checkbox" checked={rules[id]} onChange={() => setRules((r) => ({ ...r, [id]: !r[id] }))} style={{ width: 16, height: 16 }} />
                  {label}
                </label>
              ))}
              <span className="muted" style={{ paddingBottom: 8 }}>The matching rep on shift gets the chat. If nobody is on shift, the agent keeps selling or books a callback.</span>
            </section>
          )}

          {tab === 'pricing' && (
            <Section title="Pricing rules" right={<button type="button" className="btn">Edit rules</button>}>
              <div className="table-wrap">
                <table className="table" style={{ minWidth: 700 }}>
                  <thead><tr>
                    <th scope="col" style={{ width: '16%' }}>Category</th>
                    <th scope="col" style={{ width: '12%' }}>Region</th>
                    <th scope="col" style={{ width: '18%' }}>Max discount</th>
                    <th scope="col" style={{ width: '24%' }}>Needs approval above</th>
                    <th scope="col" style={{ width: '30%' }}>Payment split</th>
                  </tr></thead>
                  <tbody>
                    {pricingRules.map((r) => (
                      <tr key={r.category + r.region}><th scope="row">{r.category}</th><td>{r.region}</td><td>{r.maxDiscount}</td><td>{r.approvalAbove}</td><td>{r.split}</td></tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </Section>
          )}

          {tab === 'widget' && (
            <div className="form-grid">
              <h2 style={{ gridColumn: '1 / -1', margin: 0, fontSize: 14 }}>Chat widget</h2>
              <label htmlFor="w-greet">Greeting delay</label>
              <select id="w-greet" className="field"><option>After 20 seconds on page</option><option>After 40 seconds</option><option>Only on pricing pages</option></select>
              <label htmlFor="w-pos">Position</label>
              <select id="w-pos" className="field"><option>Bottom right</option><option>Bottom left</option></select>
              <label htmlFor="w-ai">AI disclosure</label>
              <select id="w-ai" className="field"><option>Info icon in header</option></select>
              <label htmlFor="w-typing">Human-paced replies</label>
              <select id="w-typing" className="field"><option>On (3–5 sec wait, typing shown)</option><option>Off</option></select>
            </div>
          )}
        </div>
      </div>
    </>
  );
}
