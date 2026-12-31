import { useState, type FormEvent } from 'react';
import { useSearchParams } from 'react-router-dom';
import ZendeskTab from './ZendeskTab';
import { ApiError, api } from '../api/client';
import type { AiState, Category, Region, SettingsData } from '../api/types';
import { useApi } from '../api/useApi';
import { RowActions } from '../components/RowActions';
import { loadPrefs, savePrefs, type NotifyPrefs } from '../components/Notifier';
import { categoryLabel, shiftLabel } from '../lib/format';
import { useAuth } from '../state/auth';
import { useLive } from '../state/live';
import { PageHeader, Section, TableNote } from '../components/ui';

type Tab = 'agents' | 'shortcuts' | 'zendesk' | 'handover' | 'pricing' | 'widget' | 'notifications';
const tabs: { id: Tab; label: string }[] = [
  { id: 'agents', label: 'Agents & reps' },
  { id: 'shortcuts', label: 'Shortcuts' },
  { id: 'zendesk', label: 'Zendesk' },
  { id: 'pricing', label: 'Pricing rules' },
  { id: 'handover', label: 'Handover rules' },
  { id: 'widget', label: 'AI agent & budget' },
  { id: 'notifications', label: 'Notifications' },
];

const ruleLabels = [
  'Lead score reaches 85',
  'Deal is above the approval amount',
  'Visitor asks for a person',
  'Visitor sounds upset',
  'Custom request with no set price',
];

const errorText = (e: unknown) => {
  const err = e as ApiError;
  return Object.values(err.errors ?? {})[0]?.[0] ?? err.message;
};

export default function Settings() {
  const [params] = useSearchParams();
  const [tab, setTab] = useState<Tab>((params.get('tab') as Tab) || 'agents');
  const { user } = useAuth();
  const { settings, reloadSettings } = useLive();
  const isAdmin = user?.role === 'admin';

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
          {!settings && <p className="muted" style={{ padding: 20 }}>Loading…</p>}
          {settings && tab === 'agents' && <AgentsTab settings={settings} isAdmin={isAdmin} reload={reloadSettings} />}
          {settings && tab === 'shortcuts' && <ShortcutsTab settings={settings} reload={reloadSettings} />}
          {settings && tab === 'pricing' && <PricingTab settings={settings} isAdmin={isAdmin} reload={reloadSettings} />}
          {tab === 'zendesk' && (isAdmin ? <ZendeskTab notice={params.get('notice')} /> : <p className="muted" style={{ padding: 20 }}>Only admins can connect Zendesk.</p>)}

          {tab === 'handover' && (
            <section className="section" style={{ display: 'flex', flexDirection: 'column', gap: 6 }}>
              <h2 style={{ margin: '0 0 6px', fontSize: 14 }}>Send the chat to a rep when</h2>
              {ruleLabels.map((label) => (
                <label key={label} className="check-row">
                  <input type="checkbox" checked disabled style={{ width: 16, height: 16 }} />
                  {label}
                </label>
              ))}
              <span className="muted" style={{ paddingBottom: 8 }}>These switch on with the AI agent. The matching rep on shift gets the chat; if nobody is on shift, the agent keeps selling or books a callback.</span>
            </section>
          )}

          {tab === 'widget' && <AiTab isAdmin={isAdmin} />}
          {tab === 'notifications' && <NotificationsTab />}
        </div>
      </div>
    </>
  );
}

function AgentsTab({ settings, isAdmin, reload }: { settings: SettingsData; isAdmin: boolean; reload: () => Promise<void> }) {
  const [adding, setAdding] = useState(false);
  const [editId, setEditId] = useState<number | null>(null);
  const blank = { name: '', pseudo_name: '', email: '', password: '', category: 'ebook' as Category, region: 'US' as Region, shift_start: '18:00', shift_end: '03:00', role: 'rep' as 'rep' | 'admin' };
  const [form, setForm] = useState(blank);
  const [rowBusy, setRowBusy] = useState<number | null>(null);
  const [rowError, setRowError] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const set = (k: keyof typeof form) => (e: { target: { value: string } }) => setForm((f) => ({ ...f, [k]: e.target.value }));

  const submit = async (e: FormEvent) => {
    e.preventDefault();
    setBusy(true);
    setError(null);
    try {
      if (editId) {
        await api(`/settings/reps/${editId}`, { method: 'PUT', body: { ...form, password: form.password || null } });
      } else {
        await api('/settings/reps', { body: form });
      }
      setAdding(false);
      setEditId(null);
      setForm(blank);
      await reload();
    } catch (err) {
      setError(errorText(err));
    } finally {
      setBusy(false);
    }
  };

  const startEdit = (r: SettingsData['reps'][number]) => {
    setForm({
      name: r.real_name ?? r.name, pseudo_name: r.pseudo_name ?? '', email: r.email, password: '',
      category: (r.category ?? 'ebook') as Category, region: (r.region ?? 'US') as Region,
      shift_start: r.shift_start ?? '', shift_end: r.shift_end ?? '', role: r.role,
    });
    setEditId(r.id);
    setAdding(true);
    setError(null);
  };

  const rowCall = async (id: number, call: () => Promise<unknown>) => {
    setRowBusy(id);
    setRowError(null);
    try { await call(); await reload(); } catch (err) { setRowError(errorText(err)); } finally { setRowBusy(null); }
  };

  return (
    <>
      <Section title="AI agents" right={`${settings.agents.length} agents`}>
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
              {settings.agents.map((a) => (
                <tr key={a.category}>
                  <th scope="row">{a.label}</th>
                  <td>{a.names.US ?? '-'}</td><td>{a.names.UK ?? '-'}</td><td>{a.names.AU ?? '-'}</td>
                  <td>{a.tone ?? '-'}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </Section>

      <Section title="Reps" right={isAdmin && !adding ? <button type="button" className="btn" onClick={() => { setForm(blank); setEditId(null); setAdding(true); }}>Add rep</button> : null}>
        {adding && (
          <form className="form-grid" onSubmit={submit} style={{ padding: '4px 0 14px' }}>
            <label htmlFor="r-name">Real name</label><input id="r-name" className="field" value={form.name} onChange={set('name')} required />
            <label htmlFor="r-pseudo">Name customers see</label><input id="r-pseudo" className="field" value={form.pseudo_name} onChange={set('pseudo_name')} required />
            <label htmlFor="r-email">Email</label><input id="r-email" className="field" type="email" autoComplete="off" value={form.email} onChange={set('email')} required />
            <label htmlFor="r-pass">{editId ? 'New password' : 'Temporary password'}</label><input id="r-pass" className="field" type="password" autoComplete="new-password" minLength={8} placeholder={editId ? 'Leave empty to keep' : ''} value={form.password} onChange={set('password')} required={!editId} />
            <label htmlFor="r-role">Role</label>
            <select id="r-role" className="field" value={form.role} onChange={set('role')}><option value="rep">Rep</option><option value="admin">Admin</option></select>
            <label htmlFor="r-cat">Category</label>
            <select id="r-cat" className="field" value={form.category} onChange={set('category')}><option value="ebook">E-book</option><option value="website">Website</option></select>
            <label htmlFor="r-reg">Region</label>
            <select id="r-reg" className="field" value={form.region} onChange={set('region')}><option value="US">US</option><option value="UK">UK</option><option value="AU">AU</option></select>
            <label htmlFor="r-start">Shift (Karachi time)</label>
            <div style={{ display: 'flex', gap: 6, alignItems: 'center' }}>
              <input id="r-start" className="field" type="time" value={form.shift_start} onChange={set('shift_start')} aria-label="Shift start" />
              <span className="muted">to</span>
              <input className="field" type="time" value={form.shift_end} onChange={set('shift_end')} aria-label="Shift end" />
            </div>
            <span />
            <div style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
              <button type="submit" className="btn btn--dark" disabled={busy}>{busy ? 'Saving…' : editId ? 'Save changes' : 'Add rep'}</button>
              <button type="button" className="btn" onClick={() => { setAdding(false); setEditId(null); }}>Cancel</button>
              {error && <span className="tone-lost" role="alert">{error}</span>}
            </div>
          </form>
        )}
        <div className="table-wrap">
          <table className="table" style={{ minWidth: 700 }}>
            <thead><tr>
              <th scope="col" style={{ width: '18%' }}>Rep</th>
              <th scope="col" style={{ width: '12%' }}>Category</th>
              <th scope="col" style={{ width: '8%' }}>Region</th>
              <th scope="col" style={{ width: '18%' }}>Shift (Karachi time)</th>
              <th scope="col" style={{ width: '9%' }}>Role</th>
              <th scope="col" style={{ width: '10%' }}>Status</th>
              <th scope="col" style={{ width: '25%' }}><span className="sr-only">Actions</span></th>
            </tr></thead>
            <tbody>
              {rowError && <TableNote cols={7}><span className="tone-lost" role="alert">{rowError}</span></TableNote>}
              {settings.reps.length === 0 && <TableNote cols={7}>No reps yet.</TableNote>}
              {settings.reps.map((r) => (
                <tr key={r.id}>
                  <th scope="row">{r.name}</th>
                  <td>{categoryLabel(r.category)}</td>
                  <td>{r.region ?? '-'}</td>
                  <td>{shiftLabel(r.shift_start, r.shift_end)}</td>
                  <td>{r.role === 'admin' ? 'Admin' : 'Rep'}</td>
                  <td className={r.status === 'active' ? '' : 'tone-warn'}>{r.status === 'active' ? 'Active' : 'Suspended'}</td>
                  <td>
                    {isAdmin && (
                      <RowActions
                        busy={rowBusy === r.id}
                        suspended={r.status !== 'active'}
                        onEdit={() => startEdit(r)}
                        onToggle={() => rowCall(r.id, () => api(`/settings/reps/${r.id}`, { method: 'PUT', body: { status: r.status === 'active' ? 'disabled' : 'active' } }))}
                        onDelete={() => rowCall(r.id, () => api(`/settings/reps/${r.id}`, { method: 'DELETE' }))}
                        deleteWarning={`Delete ${r.name}? Their past chats stay in History.`}
                      />
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </Section>
    </>
  );
}

function ShortcutsTab({ settings, reload }: { settings: SettingsData; reload: () => Promise<void> }) {
  const [trigger, setTrigger] = useState('/');
  const [body, setBody] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const submit = async (e: FormEvent) => {
    e.preventDefault();
    setBusy(true);
    setError(null);
    try {
      await api('/settings/shortcuts', { body: { trigger: trigger.trim().toLowerCase(), body: body.trim() } });
      setTrigger('/');
      setBody('');
      await reload();
    } catch (err) {
      setError(errorText(err));
    } finally {
      setBusy(false);
    }
  };

  return (
    <Section title="Shortcuts" right="Type / in an empty reply box to use them">
      <form className="shortcut-form" onSubmit={submit}>
        <label htmlFor="s-trigger" className="sr-only">Shortcut</label>
        <input id="s-trigger" className="field" style={{ width: 140 }} value={trigger} onChange={(e) => setTrigger(e.target.value)} placeholder="/thanks" />
        <label htmlFor="s-body" className="sr-only">Message</label>
        <input id="s-body" className="field" style={{ flex: 1 }} value={body} onChange={(e) => setBody(e.target.value)} placeholder="Message the shortcut inserts" />
        <button type="submit" className="btn" disabled={busy || trigger.length < 2 || !body.trim()}>Save shortcut</button>
        {error && <span className="tone-lost" role="alert">{error}</span>}
      </form>
      <div className="table-wrap">
        <table className="table" style={{ minWidth: 600 }}>
          <thead><tr>
            <th scope="col" style={{ width: '18%' }}>Shortcut</th>
            <th scope="col" style={{ width: '82%' }}>Message</th>
          </tr></thead>
          <tbody>
            {settings.shortcuts.map((s) => (
              <tr key={s.id}>
                <th scope="row"><button type="button" className="btn btn--link" onClick={() => { setTrigger(s.trigger); setBody(s.body); }}>{s.trigger}</button></th>
                <td>{s.body}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </Section>
  );
}

function PricingTab({ settings, isAdmin, reload }: { settings: SettingsData; isAdmin: boolean; reload: () => Promise<void> }) {
  const [editing, setEditing] = useState<number | null>(null);
  const [pct, setPct] = useState('');
  const [over, setOver] = useState('');
  const [error, setError] = useState<string | null>(null);

  const start = (r: SettingsData['pricing_rules'][number]) => {
    setEditing(r.id);
    setPct(String(r.max_discount_pct));
    setOver(String(r.approval_over / 100));
    setError(null);
  };

  const save = async (id: number) => {
    try {
      await api(`/settings/pricing-rules/${id}`, { method: 'PUT', body: { max_discount_pct: Number(pct), approval_over: Math.round(parseFloat(over) * 100) } });
      setEditing(null);
      await reload();
    } catch (err) {
      setError(errorText(err));
    }
  };

  return (
    <Section title="Pricing rules" right="The AI can offer packages up to these limits on its own">
      {error && <p className="tone-lost" role="alert">{error}</p>}
      <div className="table-wrap">
        <table className="table" style={{ minWidth: 700 }}>
          <thead><tr>
            <th scope="col" style={{ width: '16%' }}>Category</th>
            <th scope="col" style={{ width: '12%' }}>Region</th>
            <th scope="col" style={{ width: '20%' }}>Max discount</th>
            <th scope="col" style={{ width: '28%' }}>Needs approval above</th>
            <th scope="col" style={{ width: '24%' }}><span className="sr-only">Actions</span></th>
          </tr></thead>
          <tbody>
            {settings.pricing_rules.map((r) => (
              <tr key={r.id}>
                <th scope="row">{categoryLabel(r.category)}</th>
                <td>{r.region}</td>
                {editing === r.id ? (
                  <>
                    <td><input className="field" aria-label="Max discount percent" style={{ width: 70 }} inputMode="numeric" value={pct} onChange={(e) => setPct(e.target.value.replace(/\D/g, ''))} /> %</td>
                    <td><input className="field" aria-label="Approval amount" style={{ width: 110 }} inputMode="decimal" value={over} onChange={(e) => setOver(e.target.value.replace(/[^0-9.]/g, ''))} /></td>
                    <td style={{ display: 'flex', gap: 6 }}>
                      <button type="button" className="btn btn--dark" onClick={() => { void save(r.id); }}>Save</button>
                      <button type="button" className="btn" onClick={() => setEditing(null)}>Cancel</button>
                    </td>
                  </>
                ) : (
                  <>
                    <td>{r.max_discount_pct}%</td>
                    <td>{r.approval_over_text}</td>
                    <td>{isAdmin && <button type="button" className="btn btn--link" onClick={() => start(r)}>Edit</button>}</td>
                  </>
                )}
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </Section>
  );
}

function AiTab({ isAdmin }: { isAdmin: boolean }) {
  const { data, error, setData } = useApi<AiState>('/settings/ai', 30000);
  const [limit, setLimit] = useState('');
  const [msg, setMsg] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [rules, setRules] = useState<string | null>(null);
  const [rulesMsg, setRulesMsg] = useState<string | null>(null);
  const rulesText = rules ?? data?.instructions ?? '';
  const saveRules = async () => {
    setRulesMsg(null);
    try {
      setData(await api<AiState>('/settings/ai', { method: 'PUT', body: { instructions: rulesText } }));
      setRules(null);
      setRulesMsg('Saved. Emily uses these from her next reply.');
    } catch (err) {
      setRulesMsg(errorText(err));
    }
  };
  const b = data?.budget;
  const pct = b && b.limit > 0 ? Math.min(100, (b.spent / b.limit) * 100) : 0;

  const save = async (e: FormEvent) => {
    e.preventDefault();
    setBusy(true);
    setMsg(null);
    try {
      setData(await api<AiState>('/settings/ai', { method: 'PUT', body: { monthly_budget_usd: parseFloat(limit) } }));
      setLimit('');
      setMsg('Saved');
    } catch (err) {
      setMsg(errorText(err));
    } finally {
      setBusy(false);
    }
  };

  return (
    <section className="section" style={{ display: 'flex', flexDirection: 'column', gap: 14 }}>
      <h2 style={{ margin: 0, fontSize: 14 }}>AI agent</h2>
      {error && <span className="tone-lost">{error}</span>}
      {!data && !error && <span className="muted">Loading…</span>}
      {data && (
        <>
          <div className="facts">
            <span>Connected AI</span>
            <span className={data.provider ? 'tone-won' : 'tone-warn'}>{data.provider_label}</span>
            {data.provider && (<><span>Models</span><span>{data.chat_model} for everyday replies · {data.smart_model} for pricing and closing</span></>)}
            <span>This month</span>
            <div>
              <div className={`meter meter--${b!.level}`} aria-label={`${pct.toFixed(0)}% of budget used`}><i style={{ width: `${pct}%` }} /></div>
              <span className="muted" style={{ fontSize: 12 }}>${b!.spent.toFixed(2)} of ${b!.limit.toFixed(2)} · {b!.chats} chats · {b!.replies} replies</span>
            </div>
            <span>When the budget runs low</span>
            <span className="muted">At 80% the agent uses only the cheaper model. At 100% it stops and every new message goes to a rep, so you never pay more than the limit.</span>
          </div>
          {!data.provider && (
            <p className="muted" style={{ margin: 0 }}>
              No AI key yet, so chats go straight to reps. To test for free, add a Gemini key as the GitHub secret <code>GEMINI_API_KEY</code> (test chats only).
              At launch, add <code>ANTHROPIC_API_KEY</code>; it takes over automatically.
            </p>
          )}
          {data.provider === 'gemini' && (
            <p className="tone-warn" style={{ margin: 0 }}>Free Gemini keys let Google use chat data. Use made-up test chats only, not real customers.</p>
          )}
          {data.last_error && (
            <p className="tone-lost" style={{ margin: 0 }}>Last AI error ({new Date(data.last_error.at).toLocaleString()}): {data.last_error.message}</p>
          )}
          {isAdmin && (
            <div style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
              <button type="button" className="btn" disabled={busy} onClick={async () => {
                setBusy(true); setMsg(null);
                try { const r = await api<AiState>('/settings/ai/test', { method: 'POST' }); setData(r); setMsg(r.message ?? null); }
                catch (err) { setMsg(errorText(err)); } finally { setBusy(false); }
              }}>Test connection</button>
            </div>
          )}
          {isAdmin && (
            <form onSubmit={save} style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
              <label htmlFor="ai-limit">Monthly limit (USD)</label>
              <input id="ai-limit" className="field" style={{ width: 100 }} inputMode="decimal" placeholder={String(b!.limit)} value={limit} onChange={(e) => setLimit(e.target.value.replace(/[^0-9.]/g, ''))} />
              <button type="submit" className="btn btn--dark" disabled={busy || !limit}>Save</button>
              {msg && <span className="muted">{msg}</span>}
            </form>
          )}
          {isAdmin && (
            <div style={{ display: 'flex', flexDirection: 'column', gap: 6, marginTop: 8 }}>
              <label htmlFor="ai-rules" style={{ fontWeight: 600 }}>Emily's instructions</label>
              <span className="muted" style={{ fontSize: 12.5 }}>Your own rules for how the chat agents talk and sell, one per line. They're added to every reply straight away, for all brands. Honesty, prices and hand-off rules always stay in place.</span>
              <textarea id="ai-rules" className="field" rows={9} maxLength={6000} style={{ fontFamily: 'inherit', lineHeight: 1.5, padding: 10 }}
                placeholder={"e.g.\n- Always mention the free consultation call before sharing prices.\n- Call the visitor by their first name in every reply once you know it."}
                value={rulesText} onChange={(e) => setRules(e.target.value)} />
              <div style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
                <button type="button" className="btn btn--dark" onClick={saveRules} disabled={rules === null}>Save instructions</button>
                <span className="muted" style={{ fontSize: 12 }}>{rulesText.length}/6000</span>
                {rulesMsg && <span className="muted">{rulesMsg}</span>}
              </div>
            </div>
          )}
        </>
      )}
    </section>
  );
}

function NotificationsTab() {
  const [prefs, setPrefs] = useState<NotifyPrefs>(loadPrefs);
  const [perm, setPerm] = useState(typeof Notification !== 'undefined' ? Notification.permission : 'denied');
  const toggle = (k: keyof NotifyPrefs) => { const p = { ...prefs, [k]: !prefs[k] }; setPrefs(p); savePrefs(p); };
  const items: [keyof NotifyPrefs, string, string][] = [
    ['chat', 'Incoming chat', 'A visitor sends their first message.'],
    ['visitor', 'New visitor', 'Someone lands on one of your brand sites.'],
    ['sound', 'Play sounds', 'Soft tone for visitors, a ring for chats.'],
    ['desktop', 'Desktop notifications', 'Pop-ups when the dashboard tab is in the background.'],
  ];

  return (
    <section className="section" style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>
      <h2 style={{ margin: 0, fontSize: 14 }}>Notifications</h2>
      <p className="muted" style={{ margin: 0 }}>Saved for this browser.</p>
      {items.map(([k, label, hint]) => (
        <label key={k} style={{ display: 'flex', gap: 10, alignItems: 'flex-start', cursor: 'pointer' }}>
          <input type="checkbox" checked={prefs[k]} onChange={() => toggle(k)} style={{ marginTop: 3 }} />
          <span><b style={{ fontWeight: 600 }}>{label}</b><br /><span className="muted">{hint}</span></span>
        </label>
      ))}
      {perm !== 'granted' && typeof Notification !== 'undefined' && (
        <div>
          <button type="button" className="btn" onClick={async () => setPerm(await Notification.requestPermission())}>Allow desktop notifications</button>
          {perm === 'denied' && <span className="muted" style={{ marginLeft: 8 }}>Blocked in this browser. Allow it from the lock icon next to the address.</span>}
        </div>
      )}
    </section>
  );
}
