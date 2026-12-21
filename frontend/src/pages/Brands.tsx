import { useState, type FormEvent } from 'react';
import { ApiError, api } from '../api/client';
import { useApi } from '../api/useApi';
import type { ApiBrand, Category, Region } from '../api/types';
import { categoryLabel, since } from '../lib/format';
import { useAuth } from '../state/auth';
import { useLive } from '../state/live';
import { ErrorBar, PageHeader, Section, TableNote } from '../components/ui';

const statusLabel: Record<ApiBrand['status'], string> = { draft: 'Draft', live: 'Live', prices_changed: 'Prices changed', paused: 'Paused' };
const symbol: Record<Region, string> = { US: '$', UK: '£', AU: 'A$' };

interface PlanRow { name: string; price: string }

export default function Brands() {
  const { user } = useAuth();
  const { settings } = useLive();
  const list = useApi<ApiBrand[]>('/brands');
  const [selected, setSelected] = useState<number | null>(null);
  const [adding, setAdding] = useState(false);
  const isAdmin = user?.role === 'admin';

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
              <th scope="col" style={{ width: '22%' }}>Brand</th>
              <th scope="col" style={{ width: '12%' }}>Category</th>
              <th scope="col" style={{ width: '9%' }}>Region</th>
              <th scope="col" style={{ width: '14%' }}>Agent</th>
              <th scope="col" style={{ width: '9%' }}>Plans</th>
              <th scope="col" style={{ width: '12%' }}>Chats today</th>
              <th scope="col" style={{ width: '12%' }}>Last synced</th>
              <th scope="col" style={{ width: '10%' }}>Status</th>
            </tr></thead>
            <tbody>
              {list.loading && !list.data && <TableNote cols={8}>Loading…</TableNote>}
              {list.data?.length === 0 && <TableNote cols={8}>No brands yet.</TableNote>}
              {list.data?.map((b) => (
                <tr key={b.id} className={selected === b.id ? 'row--selected' : ''}>
                  <th scope="row"><button type="button" className="btn btn--link" onClick={() => { setSelected(b.id); setAdding(false); }}>{b.name}</button></th>
                  <td>{categoryLabel(b.category)}</td>
                  <td>{b.region}</td>
                  <td>{b.agent ?? '-'}</td>
                  <td>{b.plans_count}</td>
                  <td>{b.chats_today}</td>
                  <td>{b.synced_at ? `${since(b.synced_at)}` : 'Never'}</td>
                  <td className={b.status === 'prices_changed' ? 'tone-warn' : b.status === 'live' ? 'tone-won' : ''}>{statusLabel[b.status]}</td>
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
          plans: plans.filter((p) => p.name.trim() && p.price).map((p) => ({ name: p.name.trim(), price: Math.round(parseFloat(p.price) * 100) })),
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
        <span className="muted">Reading the site automatically (plans, FAQs, tone) comes with the AI brain.</span>
      </div>
    </form>
  );
}

function BrandDetail({ id, onClose }: { id: number; onClose: () => void }) {
  const { data, error } = useApi<ApiBrand>(`/brands/${id}`);
  const [copied, setCopied] = useState(false);

  return (
    <section className="draft" aria-label="Brand details">
      <div className="draft__form">
        {error && <span className="tone-lost">{error}</span>}
        {!data && !error && <span className="muted">Loading…</span>}
        {data && (
          <>
            <span>Brand</span><b>{data.name}</b>
            <span>Website</span><a href={data.url} target="_blank" rel="noreferrer">{data.url}</a>
            <span>Category · Region</span><span>{categoryLabel(data.category)} · {data.region}</span>
            <span>Agent</span><span>{data.agent ?? '-'}</span>
            <span>Plans</span>
            <span>{data.plans?.length ? data.plans.map((p) => `${p.name} ${p.price_text}`).join(' · ') : 'None yet'}</span>
            <span>Add-ons</span>
            <span>{data.add_ons?.length ? data.add_ons.map((a) => `${a.name} ${a.price_text}${a.unit === 'per_page' ? ' each' : ''}`).join(' · ') : 'None'}</span>
            <span />
            <div><button type="button" className="btn" onClick={onClose}>Close</button></div>
          </>
        )}
      </div>
      {data?.snippet && (
        <div className="draft__snippet">
          <b>Chat snippet for this site</b>
          <code className="code">{data.snippet}</code>
          <div>
            <button type="button" className="btn" onClick={() => { navigator.clipboard?.writeText(data.snippet!).then(() => setCopied(true)).catch(() => undefined); }}>
              {copied ? 'Copied' : 'Copy snippet'}
            </button>
          </div>
          <span className="muted">Paste it before &lt;/body&gt; on every page of the site.</span>
        </div>
      )}
    </section>
  );
}
