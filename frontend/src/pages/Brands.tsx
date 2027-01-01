import { useState, type FormEvent } from 'react';
import { ApiError, api } from '../api/client';
import { useApi } from '../api/useApi';
import type { ApiBrand, Category, Region } from '../api/types';
import { categoryLabel } from '../lib/format';
import { useAuth } from '../state/auth';
import { useLive } from '../state/live';
import { ErrorBar, PageHeader, Section, TableNote, SkelLines, SkelRows } from '../components/ui';
import { RowActions } from '../components/RowActions';

const statusLabel: Record<ApiBrand['status'], string> = { draft: 'Draft', live: 'Live', prices_changed: 'Prices changed', paused: 'Paused' };
const symbol: Record<Region, string> = { US: '$', UK: '£', AU: 'A$' };

interface PlanRow { name: string; price: string }

export default function Brands() {
  const { user } = useAuth();
  const { settings } = useLive();
  const list = useApi<ApiBrand[]>('/brands');
  const [selected, setSelected] = useState<number | null>(null);
  const [adding, setAdding] = useState(false);
  const [rowBusy, setRowBusy] = useState<number | null>(null);
  const [rowError, setRowError] = useState<string | null>(null);
  const isAdmin = user?.role === 'admin';
  const rowCall = async (id: number, call: () => Promise<unknown>) => {
    setRowBusy(id);
    setRowError(null);
    try { await call(); await list.reload(); } catch (err) { setRowError((err as ApiError).message); } finally { setRowBusy(null); }
  };

  return (
    <>
      <PageHeader title="Brands" />
      <div className="toolbar">
        {isAdmin && <button type="button" className="btn btn--dark" onClick={() => { setAdding(true); setSelected(null); }}>Add brand</button>}
        <span className="muted">{isAdmin ? 'Add a brand, then paste its chat snippet on the site.' : 'Only admins can add or change brands.'}</span>
        <span className="push muted">Total: {list.data?.length ?? '–'}</span>
      </div>
      <ErrorBar message={list.error} />

      {adding && (
        <AddBrand
          agentNames={settings?.agents}
          onCancel={() => setAdding(false)}
          onSaved={(b) => { setAdding(false); setSelected(b.id); void list.reload(); }}
        />
      )}

      {selected && <BrandDetail id={selected} onClose={() => setSelected(null)} />}

      <Section title="All brands">
        <div className="table-wrap">
          <table className="table" style={{ minWidth: 900 }}>
            <thead><tr>
              <th scope="col" style={{ width: '20%' }}>Brand</th>
              <th scope="col" style={{ width: '10%' }}>Category</th>
              <th scope="col" style={{ width: '7%' }}>Region</th>
              <th scope="col" style={{ width: '10%' }}>Agent</th>
              <th scope="col" style={{ width: '7%' }}>Plans</th>
              <th scope="col" style={{ width: '9%' }}>Chats today</th>
              <th scope="col" style={{ width: '9%' }}>Status</th>
              <th scope="col" style={{ width: '28%' }}><span className="sr-only">Actions</span></th>
            </tr></thead>
            <tbody>
              {rowError && <TableNote cols={8}><span className="tone-lost" role="alert">{rowError}</span></TableNote>}
              {list.loading && !list.data && <SkelRows cols={8} />}
              {list.data?.length === 0 && <TableNote cols={8}>No brands yet.</TableNote>}
              {list.data?.map((b) => (
                <tr key={b.id} className={selected === b.id ? 'row--selected' : ''}>
                  <th scope="row"><button type="button" className="btn btn--link" onClick={() => { setSelected(b.id); setAdding(false); }}>{b.name}</button></th>
                  <td>{categoryLabel(b.category)}</td>
                  <td>{b.region}</td>
                  <td>{b.agent ?? '-'}</td>
                  <td>{b.plans_count}</td>
                  <td>{b.chats_today}</td>
                  <td className={b.status === 'prices_changed' || b.status === 'paused' ? 'tone-warn' : b.status === 'live' ? 'tone-won' : ''}>{b.status === 'paused' ? 'Suspended' : statusLabel[b.status]}</td>
                  <td>
                    {isAdmin && (
                      <RowActions
                        busy={rowBusy === b.id}
                        suspended={b.status === 'paused'}
                        resumeLabel="Resume"
                        onEdit={() => { setSelected(b.id); setAdding(false); }}
                        onToggle={() => rowCall(b.id, () => api(`/brands/${b.id}/status`, { method: 'PUT', body: { status: b.status === 'paused' ? 'live' : 'paused' } }))}
                        onDelete={() => rowCall(b.id, async () => { await api(`/brands/${b.id}`, { method: 'DELETE' }); if (selected === b.id) setSelected(null); })}
                        deleteWarning={`Delete ${b.name} with all its plans and chats?`}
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

function AddBrand({ agentNames, onCancel, onSaved }: {
  agentNames?: { category: Category; names: Partial<Record<Region, string>> }[];
  onCancel: () => void;
  onSaved: (b: ApiBrand) => void;
}) {
  const [name, setName] = useState('');
  const [url, setUrl] = useState('https://');
  const [category, setCategory] = useState<Category>('ebook');
  const [region, setRegion] = useState<Region>('UK');
  const [plans, setPlans] = useState<PlanRow[]>([{ name: 'Starter', price: '' }, { name: 'Pro', price: '' }]);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const agent = agentNames?.find((a) => a.category === category)?.names[region];

  const submit = async (e: FormEvent) => {
    e.preventDefault();
    setBusy(true);
    setError(null);
    try {
      const brand = await api<ApiBrand>('/brands', {
        body: {
          name: name.trim(), url: url.trim(), category, region,
          plans: category === 'ebook' ? [] : plans.filter((p) => p.name.trim() && p.price).map((p) => ({ name: p.name.trim(), price: Math.round(parseFloat(p.price) * 100) })),
        },
      });
      onSaved(brand);
    } catch (err) {
      const apiErr = err as ApiError;
      setError(Object.values(apiErr.errors ?? {})[0]?.[0] ?? apiErr.message);
    } finally {
      setBusy(false);
    }
  };

  return (
    <form className="draft" onSubmit={submit} aria-label="Add brand">
      <div className="draft__form">
        <label htmlFor="bn">Brand name</label>
        <input id="bn" className="field" value={name} onChange={(e) => setName(e.target.value)} required />
        <label htmlFor="bu">Website</label>
        <input id="bu" className="field" type="url" value={url} onChange={(e) => setUrl(e.target.value)} required />
        <label htmlFor="bc">Category</label>
        <select id="bc" className="field" value={category} onChange={(e) => setCategory(e.target.value as Category)}>
          <option value="ebook">E-book</option><option value="website">Website</option>
        </select>
        <label htmlFor="br">Region</label>
        <select id="br" className="field" value={region} onChange={(e) => setRegion(e.target.value as Region)}>
          <option value="US">US</option><option value="UK">UK</option><option value="AU">AU</option>
        </select>
        <span>Agent shown as</span><b>{agent ? `${agent} (AI)` : '-'}</b>
        {category === 'ebook' ? (
          <>
            <span>Brain</span>
            <div className="brain-card">
              <div className="brain-card__title">Uses the E-book brain · {agent ?? '-'} · {symbol[region]} · {({ US: 'American', UK: 'British', AU: 'Australian' } as Record<Region, string>)[region]} English</div>
              <div className="muted">Gets the full sales flow, team answers, coupon promotions with 50 slots, and the plan list (Standard, Legacy, Extensive, Ghostwriting) in {symbol[region]}. Only the brand name, website and local wording change.</div>
              <div className="muted">After saving, add this brand's own facts (address, about) and adjust any prices in the brand editor.</div>
            </div>
          </>
        ) : (<>
        <span>Plans</span>
        <div className="plan-rows">
          {plans.map((p, i) => (
            <div key={i} className="plan-row">
              <input className="field" aria-label={`Plan ${i + 1} name`} value={p.name} onChange={(e) => setPlans((ps) => ps.map((x, j) => (j === i ? { ...x, name: e.target.value } : x)))} />
              <span className="muted">{symbol[region]}</span>
              <input className="field" aria-label={`Plan ${i + 1} price`} inputMode="decimal" style={{ width: 100 }} value={p.price} onChange={(e) => setPlans((ps) => ps.map((x, j) => (j === i ? { ...x, price: e.target.value.replace(/[^0-9.]/g, '') } : x)))} />
              <button type="button" className="btn btn--link" aria-label={`Remove plan ${i + 1}`} onClick={() => setPlans((ps) => ps.filter((_, j) => j !== i))}>Remove</button>
            </div>
          ))}
          <button type="button" className="btn btn--link" onClick={() => setPlans((ps) => [...ps, { name: '', price: '' }])}>+ Add plan</button>
        </div>
        </>)}
        <span />
        <div style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
          <button type="submit" className="btn btn--dark" disabled={busy || !name.trim()}>{busy ? 'Saving…' : 'Save brand'}</button>
          <button type="button" className="btn" onClick={onCancel}>Cancel</button>
          {error && <span className="tone-lost" role="alert">{error}</span>}
        </div>
      </div>
      <div className="draft__snippet">
        <b>What happens next</b>
        <span className="muted">You get a chat snippet for this site. Paste it before &lt;/body&gt; on every page.</span>
        <span className="muted">{category === 'ebook' ? 'The chat starts selling with the E-book brain as soon as the brand is Live.' : 'Add the plans above so the agent can quote them.'}</span>
      </div>
    </form>
  );
}

const FACTS: { key: string; label: string; hint: string }[] = [
  { key: 'about', label: 'About the company', hint: 'Who you are, where you are. The agent only states facts written here.' },
  { key: 'services', label: 'Services', hint: 'Everything you offer, in plain words.' },
  { key: 'policies', label: 'Policies', hint: 'Guarantees, refunds, deposits, timelines. Leave out anything you don\'t actually offer.' },
  { key: 'process', label: 'Your process', hint: 'The step-by-step process the agent explains, one step per line starting with "- ". Leave empty for the standard one.' },
  { key: 'addons', label: 'Add-on prices', hint: 'Extra services Emily can add to a custom package, one per line. e.g. "Illustrations: $25 per page", "Manuscript typing: $2 per page", "Audiobook: from $499".' },
  { key: 'promo', label: 'Promotion notes', hint: 'Anything extra Emily may say about the promotion (e.g. deposit to lock the deal). Optional.' },
  { key: 'faqs', label: 'FAQs', hint: 'Common questions and answers.' },
  { key: 'greeting', label: 'Greeting', hint: 'First message in the chat. Leave empty for the default.' },
];

interface EditPlan { name: string; price: string; regular: string; floor: string; features: string }

const toMoney = (minor: number | null | undefined) => (minor == null ? '' : String(minor / 100));
const toMinor = (v: string) => (v.trim() === '' ? null : Math.round(parseFloat(v) * 100));

function BrandDetail({ id, onClose }: { id: number; onClose: () => void }) {
  const { user } = useAuth();
  const { data, error, reload } = useApi<ApiBrand>(`/brands/${id}`);
  const [copied, setCopied] = useState(false);
  const [editing, setEditing] = useState(false);
  const isAdmin = user?.role === 'admin';
  const testUrl = data ? `${window.location.origin}/widget-test.html?brand=${encodeURIComponent(data.key)}` : '';

  return (
    <section className="draft" aria-label="Brand details">
      <div className="draft__form">
        {error && <span className="tone-lost">{error}</span>}
        {!data && !error && <div style={{ gridColumn: '1 / -1' }}><SkelLines lines={6} /></div>}
        {data && !editing && (
          <>
            <span>Brand</span><b>{data.name}</b>
            <span>Website</span><a href={data.url} target="_blank" rel="noreferrer">{data.url}</a>
            <span>Category · Region</span><span>{categoryLabel(data.category)} · {data.region}</span>
            <span>Agent</span><span>{data.agent ?? '-'}</span>
            <span>Status</span><span>{statusLabel[data.status]}</span>
            <span>Plans</span>
            <span>{data.plans?.length ? data.plans.map((p) => `${p.name} ${p.price_text}${p.regular_text ? ` instead of ${p.regular_text}` : ''}${p.floor != null && p.floor < p.price ? ` (lowest ${p.floor_text})` : ''}`).join(' · ') : 'None yet'}</span>
            <span>Facts for the agent</span>
            <span>{FACTS.filter((f) => String(data.profile?.[f.key] ?? '').trim()).map((f) => f.label).join(', ') || 'None yet'}</span>
            <span />
            <div style={{ display: 'flex', gap: 8 }}>
              {isAdmin && <button type="button" className="btn btn--dark" onClick={() => setEditing(true)}>Edit plans &amp; facts</button>}
              <a className="btn" href={testUrl} target="_blank" rel="noreferrer">Test the chat</a>
              <button type="button" className="btn" onClick={onClose}>Close</button>
            </div>
          </>
        )}
        {data && editing && <BrandEditor brand={data} onCancel={() => setEditing(false)} onSaved={() => { setEditing(false); void reload(); }} />}
      </div>
      {data?.snippet && !editing && (
        <div className="draft__snippet">
          <b>Chat snippet for this site</b>
          <code className="code">{data.snippet}</code>
          <div>
            <button type="button" className="btn" onClick={() => { navigator.clipboard?.writeText(data.snippet!).then(() => setCopied(true)).catch(() => undefined); }}>
              {copied ? 'Copied' : 'Copy snippet'}
            </button>
          </div>
          <span className="muted">Paste it before &lt;/body&gt; on every page of the site. Set the status to Live when you're ready.</span>
        </div>
      )}
    </section>
  );
}

function BrandEditor({ brand, onCancel, onSaved }: { brand: ApiBrand; onCancel: () => void; onSaved: () => void }) {
  const [status, setStatus] = useState(brand.status);
  const [color, setColor] = useState(String(brand.profile?.color ?? '#1B1A8C'));
  const [domains, setDomains] = useState(((brand.profile?.extra_domains as string[] | undefined) ?? []).join(', '));
  const [plans, setPlans] = useState<EditPlan[]>(
    (brand.plans ?? []).map((p) => ({ name: p.name, price: toMoney(p.price), regular: toMoney(p.regular_price), floor: toMoney(p.floor), features: (p.features ?? []).join('; ') })),
  );
  const [facts, setFacts] = useState<Record<string, string>>(
    Object.fromEntries(FACTS.map((f) => [f.key, String(brand.profile?.[f.key] ?? '')])),
  );
  const [promo, setPromo] = useState({
    promo_name: String(brand.profile?.promo_name ?? ''),
    promo_slots: String(brand.profile?.promo_slots ?? ''),
    promo_booked: String(brand.profile?.promo_booked ?? ''),
    promo_ends: String(brand.profile?.promo_ends ?? ''),
    promo_coupon: String(brand.profile?.promo_coupon ?? ''),
  });
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const sym = symbol[brand.region];
  const setPlan = (i: number, patch: Partial<EditPlan>) => setPlans((ps) => ps.map((x, j) => (j === i ? { ...x, ...patch } : x)));

  const save = async (e: FormEvent) => {
    e.preventDefault();
    setBusy(true);
    setError(null);
    try {
      await api(`/brands/${brand.id}`, {
        method: 'PUT',
        body: {
          name: brand.name, url: brand.url, category: brand.category, region: brand.region, status,
          profile: { ...(brand.profile ?? {}), ...facts, color, extra_domains: domains.split(/[\s,]+/).map((d) => d.trim().replace(/^https?:\/\//, '').replace(/\/.*$/, '').toLowerCase()).filter(Boolean).slice(0, 10), promo_name: promo.promo_name.trim(), promo_slots: promo.promo_slots ? Number(promo.promo_slots) : null, promo_booked: promo.promo_booked ? Number(promo.promo_booked) : 0, promo_ends: promo.promo_ends || null, promo_coupon: promo.promo_coupon.trim().toUpperCase() },
          plans: plans.filter((p) => p.name.trim() && p.price).map((p) => ({
            name: p.name.trim(),
            price: toMinor(p.price),
            regular_price: toMinor(p.regular),
            floor: toMinor(p.floor),
            features: p.features.split(';').map((x) => x.trim()).filter(Boolean),
          })),
        },
      });
      onSaved();
    } catch (err) {
      const apiErr = err as ApiError;
      setError(Object.values(apiErr.errors ?? {})[0]?.[0] ?? apiErr.message);
    } finally {
      setBusy(false);
    }
  };

  const money = (onChange: (v: string) => void) => (e: { target: { value: string } }) => onChange(e.target.value.replace(/[^0-9.]/g, ''));

  return (
    <form onSubmit={save} style={{ gridColumn: '1 / -1', display: 'flex', flexDirection: 'column', gap: 14 }} aria-label={`Edit ${brand.name}`}>
      <div style={{ display: 'flex', gap: 10, alignItems: 'center' }}>
        <b>{brand.name}</b>
        <label htmlFor="bstatus" className="muted">Status</label>
        <select id="bstatus" className="field" value={status} onChange={(e) => setStatus(e.target.value as ApiBrand['status'])}>
          <option value="draft">Draft (test page only)</option><option value="live">Live</option><option value="paused">Paused (chat hidden)</option>
        </select>
        <label htmlFor="bcolor" className="muted">Chat color</label>
        <input id="bcolor" type="color" value={color} onChange={(e) => setColor(e.target.value)} style={{ width: 40, height: 30, border: 0, background: 'none', padding: 0 }} />
      </div>

      <div>
        <label htmlFor="bdomains"><b>Other domains</b></label>
        <p className="muted" style={{ margin: '4px 0 8px' }}>The chat works on {brand.url.replace(/^https?:\/\//, '').replace(/\/.*$/, '')} and its subdomains. Add any other domains this brand uses, separated by commas.</p>
        <input id="bdomains" className="field" style={{ width: '100%', maxWidth: 560 }} placeholder="e.g. bookpublishingmarvel.co, bpm-offers.com" value={domains} onChange={(e) => setDomains(e.target.value)} />
      </div>

      <div>
        <b>Price ladder</b>
        <p className="muted" style={{ margin: '4px 0 8px' }}>Emily quotes today's price "instead of" the regular price, and may come down to the lowest price to close. Anything below goes to a rep for approval. Customers never see the lowest price.</p>
        <div className="plan-edit plan-edit--head"><span>Plan</span><span>Today {sym}</span><span>Regular {sym}</span><span>Lowest {sym}</span><span>What's included (separate with ;)</span><span /></div>
        {plans.map((p, i) => (
          <div key={i} className="plan-edit" style={{ marginTop: 6 }}>
            <input className="field" aria-label={`Plan ${i + 1} name`} value={p.name} onChange={(e) => setPlan(i, { name: e.target.value })} />
            <input className="field" aria-label={`Plan ${i + 1} normal price`} inputMode="decimal" value={p.price} onChange={money((v) => setPlan(i, { price: v }))} />
            <input className="field" aria-label={`Plan ${i + 1} regular price`} inputMode="decimal" placeholder="none" value={p.regular} onChange={money((v) => setPlan(i, { regular: v }))} />
            <input className="field" aria-label={`Plan ${i + 1} lowest price`} inputMode="decimal" placeholder="same" value={p.floor} onChange={money((v) => setPlan(i, { floor: v }))} />
            <input className="field" aria-label={`Plan ${i + 1} features`} value={p.features} onChange={(e) => setPlan(i, { features: e.target.value })} />
            <button type="button" className="btn btn--link" onClick={() => setPlans((ps) => ps.filter((_, j) => j !== i))}>Remove</button>
          </div>
        ))}
        <button type="button" className="btn btn--link" style={{ marginTop: 6 }} onClick={() => setPlans((ps) => [...ps, { name: '', price: '', regular: '', floor: '', features: '' }])}>+ Add plan</button>
      </div>

      <div>
        <b>Promotion</b>
        <p className="muted" style={{ margin: '4px 0 8px' }}>Emily pitches today's promotion like the reps do. Slot counts are real: booked = chats marked Won this promotion + the sales you enter below.</p>
        <div className="promo-edit">
          <label>Promotion name<input className="field" placeholder="Emily picks (Happy Monday, New Year…)" value={promo.promo_name} onChange={(e) => setPromo((x) => ({ ...x, promo_name: e.target.value }))} /></label>
          <label>Total slots<input className="field" inputMode="numeric" placeholder="none" value={promo.promo_slots} onChange={(e) => setPromo((x) => ({ ...x, promo_slots: e.target.value.replace(/\D/g, '') }))} /></label>
          <label>Booked outside chat<input className="field" inputMode="numeric" placeholder="0" value={promo.promo_booked} onChange={(e) => setPromo((x) => ({ ...x, promo_booked: e.target.value.replace(/\D/g, '') }))} /></label>
          <label>Coupon code<input className="field" placeholder="Auto (e.g. NEWYEAR67)" value={promo.promo_coupon} onChange={(e) => setPromo((x) => ({ ...x, promo_coupon: e.target.value.replace(/[^A-Za-z0-9]/g, '').toUpperCase() }))} /></label>
          <label>Ends on<input className="field" type="date" value={promo.promo_ends} onChange={(e) => setPromo((x) => ({ ...x, promo_ends: e.target.value }))} /></label>
        </div>
        <p className="muted" style={{ margin: '6px 0 0' }}>No end date: the promotion runs to the end of each month and the Won count restarts monthly.</p>
      </div>

      <div>
        <b>Facts the agent may use</b>
        <p className="muted" style={{ margin: '4px 0 8px' }}>The agent won't claim anything that isn't written here.</p>
        <div className="facts">
          {FACTS.map((f) => (
            <FactField key={f.key} id={`fact-${f.key}`} label={f.label} hint={f.hint} value={facts[f.key] ?? ''} onChange={(v) => setFacts((x) => ({ ...x, [f.key]: v }))} />
          ))}
        </div>
      </div>

      <div style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
        <button type="submit" className="btn btn--dark" disabled={busy}>{busy ? 'Saving…' : 'Save'}</button>
        <button type="button" className="btn" onClick={onCancel}>Cancel</button>
        {error && <span className="tone-lost" role="alert">{error}</span>}
      </div>
    </form>
  );
}

function FactField({ id, label, hint, value, onChange }: { id: string; label: string; hint: string; value: string; onChange: (v: string) => void }) {
  return (
    <>
      <label htmlFor={id}>{label}</label>
      <div>
        <textarea id={id} className="field" style={{ width: '100%' }} value={value} onChange={(e) => onChange(e.target.value)} />
        <span className="muted" style={{ fontSize: 12 }}>{hint}</span>
      </div>
    </>
  );
}
