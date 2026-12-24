import { useEffect, useRef, useState, type FormEvent } from 'react';
import { ApiError, api } from '../api/client';
import { useApi } from '../api/useApi';
import type { Region } from '../api/types';
import { since } from '../lib/format';
import { Section } from '../components/ui';

export interface ZendeskConnection {
  id: number;
  address: string;
  region: Region;
  status: 'pending' | 'connected' | 'error';
  import_done: boolean;
  last_synced_at: string | null;
  last_error: string | null;
  redirect_uri: string;
  won_tags: string[];
  payment_domains: string[];
  linked_sites: Record<string, number>;
  needs_reread: boolean;
  link_not_paid: number;
  category: 'ebook' | 'website' | 'mixed';
  import_months: number;
  department_categories: Record<string, 'ebook' | 'website' | 'skip'>;
  chats: number;
  won: number;
  lost: number;
  unknown: number;
  departments: Record<string, number>;
  sites: Record<string, number>;
  site_suggestions: Record<string, 'ebook' | 'website'>;
  site_categories: Record<string, 'ebook' | 'website' | 'skip'>;
  by_category: { ebook: number; website: number; unsorted: number };
  no_site_guesses: Record<string, number>;
  top_tags: Record<string, number>;
  check: {
    messages: number;
    rep_messages: number;
    chats_with_messages: number;
    chats_with_raw: number;
    sample: null | { chat_fields: string[]; history_items: number; history_types: Record<string, number>; history_fields: string[]; nick_prefixes: Record<string, number>; agent_names_count: number };
  };
}

const errorText = (e: unknown) => {
  const err = e as ApiError;
  return Object.values(err.errors ?? {})[0]?.[0] ?? err.message;
};

export default function ZendeskTab({ notice }: { notice?: string | null }) {
  const list = useApi<ZendeskConnection[]>('/integrations');
  const [adding, setAdding] = useState(false);

  return (
    <>
      {notice && <div className="ok-bar" role="status">{notice}</div>}
      <Section title="Zendesk accounts" right={!adding ? <button type="button" className="btn" onClick={() => setAdding(true)}>Connect account</button> : null}>
        <p className="muted" style={{ margin: '0 0 10px' }}>Past Zendesk chats teach each region’s AI how your best reps sell. One account per region.</p>
        {adding && <ConnectForm onCancel={() => setAdding(false)} />}
        {list.error && <p className="tone-lost">{list.error}</p>}
        {list.data?.length === 0 && !adding && <p className="muted">No Zendesk accounts connected yet.</p>}
        {list.data?.map((c) => <Connection key={c.id} c={c} reload={list.reload} />)}
      </Section>
    </>
  );
}

function ConnectForm({ onCancel }: { onCancel: () => void }) {
  const [address, setAddress] = useState('');
  const [region, setRegion] = useState<Region>('UK');
  const [category, setCategory] = useState<ZendeskConnection['category']>('website');
  const [clientId, setClientId] = useState('');
  const [secret, setSecret] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const submit = async (e: FormEvent) => {
    e.preventDefault();
    setBusy(true);
    setError(null);
    try {
      const res = await api<{ authorize_url: string }>('/integrations/zendesk', {
        body: { subdomain: address, region, category, client_id: clientId, client_secret: secret },
      });
      window.location.assign(res.authorize_url); // Zendesk asks you to Allow, then sends you back here
    } catch (err) {
      setError(errorText(err));
      setBusy(false);
    }
  };

  return (
    <form className="form-grid zd-form" onSubmit={submit}>
      <label htmlFor="zd-address">Zendesk address</label>
      <input id="zd-address" className="field" placeholder="yourcompany.zendesk.com" value={address} onChange={(e) => setAddress(e.target.value)} required />
      <label htmlFor="zd-region">Region</label>
      <select id="zd-region" className="field" value={region} onChange={(e) => setRegion(e.target.value as Region)}>
        <option value="US">US</option><option value="UK">UK</option><option value="AU">AU</option>
      </select>
      <label htmlFor="zd-cat">This account is for</label>
      <select id="zd-cat" className="field" value={category} onChange={(e) => setCategory(e.target.value as ZendeskConnection['category'])}>
        <option value="website">Website brands</option>
        <option value="ebook">E-book brands</option>
        <option value="mixed">Both (I’ll pick per department)</option>
      </select>
      <label htmlFor="zd-id">Client ID</label>
      <input id="zd-id" className="field" autoComplete="off" spellCheck={false} value={clientId} onChange={(e) => setClientId(e.target.value)} required />
      <label htmlFor="zd-secret">Client secret</label>
      <input id="zd-secret" className="field" type="password" autoComplete="off" value={secret} onChange={(e) => setSecret(e.target.value)} required />
      <span />
      <span className="muted">Stored encrypted. In Zendesk the API client’s redirect URL must be <code>{window.location.origin}</code></span>
      <span />
      <div style={{ display: 'flex', gap: 8, alignItems: 'center', flexWrap: 'wrap' }}>
        <button type="submit" className="btn btn--dark" disabled={busy || !address || !clientId || !secret}>{busy ? 'Opening Zendesk…' : 'Connect to Zendesk'}</button>
        <button type="button" className="btn" onClick={onCancel}>Cancel</button>
        {error && <span className="tone-lost" role="alert">{error}</span>}
      </div>
    </form>
  );
}

function Connection({ c, reload }: { c: ZendeskConnection; reload: () => Promise<void> }) {
  const [syncing, setSyncing] = useState(false);
  const [progress, setProgress] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [tags, setTags] = useState(c.won_tags.join(', '));
  const [domains, setDomains] = useState(c.payment_domains.join(', '));
  const [savedDomains, setSavedDomains] = useState(false);
  const [savedTags, setSavedTags] = useState(false);
  const stop = useRef(false);

  useEffect(() => () => { stop.current = true; }, []);
  useEffect(() => { setTags(c.won_tags.join(', ')); }, [c.won_tags]);
  useEffect(() => { setDomains(c.payment_domains.join(', ')); }, [c.payment_domains]);

  const importAll = async () => {
    setSyncing(true);
    setError(null);
    stop.current = false;
    let imported = 0;
    try {
      // Each call imports one page; keep going until Zendesk has no more.
      for (let i = 0; i < 2000 && !stop.current; i++) {
        const res = await api<{ imported: number; done: boolean; total: number; window: string | null }>(`/integrations/${c.id}/sync`, { method: 'POST', body: {} });
        imported += res.imported;
        if (i % 5 === 4) void reload(); // refresh the numbers on the card as it goes
        setProgress(`Imported ${imported} this run · ${res.total} stored${res.window ? ` · now at ${new Date(res.window).toLocaleDateString('en-GB', { month: 'short', year: 'numeric' })}` : ''}`);
        if (res.done) break;
      }
    } catch (err) {
      setError(errorText(err));
    } finally {
      setSyncing(false);
      await reload();
    }
  };

  const reread = async () => {
    setSyncing(true);
    setError(null);
    try {
      let after = 0;
      for (let i = 0; i < 500; i++) {
        const res = await api<{ next_after: number | null; done: boolean }>(`/integrations/${c.id}/reread`, { method: 'POST', body: { after } });
        setProgress(res.done ? 'Re-read all stored chats' : `Re-reading… (${(i + 1) * 1500} done)`);
        if (res.done || res.next_after === null) break;
        after = res.next_after;
      }
    } catch (err) {
      setError(errorText(err));
    } finally {
      setSyncing(false);
      await reload();
    }
  };

  const startOver = async () => {
    if (!window.confirm('Re-download every chat from Zendesk? Chats already stored are updated, not duplicated.')) return;
    await api(`/integrations/${c.id}/restart`, { method: 'POST', body: {} }).catch((err) => setError(errorText(err)));
    await reload();
    await importAll();
  };

  const reconnect = async () => {
    setError('Click Connect account and enter the Client ID and secret again to reconnect.');
  };

  const saveTags = async () => {
    try {
      await api(`/integrations/${c.id}`, { method: 'PUT', body: { won_tags: tags.split(',').map((t) => t.trim()).filter(Boolean) } });
      setSavedTags(true);
      await reload();
    } catch (err) {
      setError(errorText(err));
    }
  };

  const [saving, setSaving] = useState(false);
  const update = async (body: Record<string, unknown>) => {
    setSaving(true);
    setError(null);
    try {
      await api(`/integrations/${c.id}`, { method: 'PUT', body });
      await reload();
    } catch (err) {
      setError(errorText(err));
    } finally {
      setSaving(false);
    }
  };

  const remove = async () => {
    if (!window.confirm(`Disconnect ${c.address}? Imported chats from it are deleted too.`)) return;
    await api(`/integrations/${c.id}`, { method: 'DELETE' }).catch((err) => setError(errorText(err)));
    await reload();
  };

  const statusText = c.status === 'connected' ? 'Connected' : c.status === 'pending' ? 'Waiting for Zendesk approval' : 'Needs reconnecting';
  const addTag = (t: string) => {
    const list = tags.split(',').map((x) => x.trim()).filter(Boolean);
    if (!list.map((x) => x.toLowerCase()).includes(t.toLowerCase())) setTags([...list, t].join(', '));
    setSavedTags(false);
  };

  return (
    <div className="zd-card">
      <div className="zd-card__head">
        <div>
          <b>{c.address}</b> <span className="muted">· {c.region}</span>
          <div className={c.status === 'connected' ? 'tone-won' : c.status === 'error' ? 'tone-lost' : 'tone-warn'}>{statusText}</div>
        </div>
        <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
          {c.status === 'connected' && (syncing
            ? <button type="button" className="btn" onClick={() => { stop.current = true; }}>Pause import</button>
            : <button type="button" className="btn btn--dark" onClick={() => { void importAll(); }}>{c.chats ? (c.import_done ? 'Check for new chats' : 'Continue import') : 'Import chats'}</button>)}
          {c.status === 'connected' && !syncing && c.chats > 0 && <button type="button" className="btn" onClick={() => { void startOver(); }}>Re-import all</button>}
          {c.status !== 'connected' && <button type="button" className="btn" onClick={() => { void reconnect(); }}>Reconnect</button>}
          <button type="button" className="btn" onClick={() => { void remove(); }}>Disconnect</button>
        </div>
      </div>

      {(progress || error || (!syncing && c.last_error)) && (
        <div className="zd-card__line">
          {progress && <span className="muted">{syncing ? '⏳ ' : '✓ '}{progress}</span>}
          {(error || (!syncing && c.last_error)) && <span className="tone-lost" role="alert">{error ?? c.last_error}</span>}
        </div>
      )}

      {c.status === 'connected' && (
        <div className="zd-card__line">
          <label htmlFor={`months-${c.id}`} className="muted">Import chats from the last</label>
          <select id={`months-${c.id}`} className="field" style={{ height: 30, width: 130 }} value={c.import_months} disabled={syncing}
            onChange={(e) => { void update({ import_months: Number(e.target.value) }); }}>
            {[1, 3, 6, 12, 24].map((m) => <option key={m} value={m}>{m === 1 ? '1 month' : `${m} months`}</option>)}
          </select>
        </div>
      )}

      <div className="stats zd-stats">
        <div className="stat"><div className="stat__value">{c.chats}</div><div className="stat__label">Chats imported</div></div>
        <div className="stat"><div className="stat__value tone-won">{c.won}</div><div className="stat__label">Won (paid)</div></div>
        <div className="stat"><div className="stat__value tone-warn">{c.link_not_paid ?? 0}</div><div className="stat__label">Link sent, not paid</div></div>
        <div className="stat"><div className="stat__value">{c.lost}</div><div className="stat__label">Replied, not won</div></div>
        <div className="stat"><div className="stat__value">{c.unknown}</div><div className="stat__label">No rep reply</div></div>
        <div className="stat"><div className="stat__value" style={{ fontSize: 15 }}>{c.last_synced_at ? `${since(c.last_synced_at)}` : 'Never'}</div><div className="stat__label">Last import</div></div>
      </div>

      {c.chats > 0 && (
        <details className="zd-check">
          <summary>Data check</summary>
          <div className="zd-check__grid">
            <span>Messages stored</span><b>{c.check.messages}</b>
            <span>From reps</span><b>{c.check.rep_messages}</b>
            <span>Chats with messages</span><b>{c.check.chats_with_messages} of {c.chats}</b>
            <span>Chats with full Zendesk data</span><b>{c.check.chats_with_raw} of {c.chats}</b>
            {c.check.sample && (
              <>
                <span>Chat fields</span><code>{c.check.sample.chat_fields.join(', ')}</code>
                <span>Message types</span><code>{JSON.stringify(c.check.sample.history_types)}</code>
                <span>Message fields</span><code>{c.check.sample.history_fields.join(', ')}</code>
                <span>Senders</span><code>{JSON.stringify(c.check.sample.nick_prefixes)} · {c.check.sample.agent_names_count} agent names</code>
              </>
            )}
          </div>
        </details>
      )}

      {c.chats > 0 && (
        <>
          {c.needs_reread && (
            <div className="zd-card__block">
              <span className="tone-warn">Click <b>Re-read chats</b> (under “This account trains”) so stored chats are checked for payment links.</span>
            </div>
          )}
          <div className="zd-card__block">
            <label htmlFor={`pay-${c.id}`}><b>Payment links</b> <span className="muted">— a chat counts as a sale when a link to one of these sites was sent and the payment was confirmed in the chat (“welcome aboard”, “payment received”, customer: “done”)</span></label>
            <div style={{ display: 'flex', gap: 8 }}>
              <input id={`pay-${c.id}`} className="field" style={{ flex: 1 }} value={domains} onChange={(e) => { setDomains(e.target.value); setSavedDomains(false); }} />
              <button type="button" className="btn" disabled={saving} onClick={() => {
                void update({ payment_domains: domains.split(',').map((d) => d.trim()).filter(Boolean) }).then(() => setSavedDomains(true));
              }}>{savedDomains ? 'Saved' : 'Save'}</button>
            </div>
            {Object.keys(c.linked_sites ?? {}).length > 0 && (
              <div className="zd-chips">
                <span className="muted">Sites linked in chats (click to add):</span>
                {Object.entries(c.linked_sites).map(([h, n]) => {
                  const on = c.payment_domains.some((d) => h === d || h.endsWith(`.${d}`));
                  return (
                    <button key={h} type="button" className={`tag zd-chip${on ? ' zd-chip--on' : ''}`} title={on ? 'Already counts as a payment link' : 'Add as a payment link'}
                      onClick={() => {
                        if (on) return;
                        const list = domains.split(',').map((d) => d.trim()).filter(Boolean);
                        setDomains([...list, h].join(', '));
                        setSavedDomains(false);
                      }}>
                      {h} <span className="faint">{n}</span>
                    </button>
                  );
                })}
              </div>
            )}
          </div>

          <div className="zd-card__block">
            <label htmlFor={`tags-${c.id}`}><b>Tags that mean “sold”</b></label>
            <div style={{ display: 'flex', gap: 8 }}>
              <input id={`tags-${c.id}`} className="field" style={{ flex: 1 }} value={tags} onChange={(e) => { setTags(e.target.value); setSavedTags(false); }} />
              <button type="button" className="btn" onClick={() => { void saveTags(); }}>{savedTags ? 'Saved' : 'Save'}</button>
            </div>
            {Object.keys(c.top_tags).length > 0 && (
              <div className="zd-chips">
                <span className="muted">Tags found:</span>
                {Object.entries(c.top_tags).map(([t, n]) => (
                  <button key={t} type="button" className="tag zd-chip" onClick={() => addTag(t)} title="Add to sold tags">{t} <span className="faint">{n}</span></button>
                ))}
              </div>
            )}
          </div>

          <div className="zd-card__block">
            <label htmlFor={`cat-${c.id}`}><b>This account trains</b></label>
            <select id={`cat-${c.id}`} className="field" style={{ maxWidth: 320 }} value={c.category} onChange={(e) => { void update({ category: e.target.value }); }}>
              <option value="website">The website agent</option>
              <option value="ebook">The e-book agent</option>
              <option value="mixed">Both, by department</option>
            </select>
            <div className="zd-sorted">
              {saving && <span className="muted">Saving…</span>}
              {error && <span className="tone-lost" role="alert">{error}</span>}
              <span>Sorted: <b>{c.by_category.ebook}</b> e-book · <b>{c.by_category.website}</b> website · <b>{c.by_category.unsorted}</b> not sorted</span>
              <button type="button" className="btn btn--link" disabled={syncing} onClick={() => { void reread(); }}>Re-read chats</button>
            </div>
            {c.category === 'mixed' && (
              <>
                {Object.keys(c.sites).length > 0 ? (
                  <>
                    {(() => {
                      const pending = Object.entries(c.site_suggestions).filter(([site]) => !c.site_categories[site]);
                      return (
                        <div className="zd-sorted">
                          <span className="muted">Pick what each website sells. Chats from that site train that agent.</span>
                          {pending.length > 0 && (
                            <button type="button" className="btn" disabled={saving} onClick={() => { void update({ site_categories: Object.fromEntries(pending) }); }}>
                              {saving ? 'Saving…' : `Use suggestions for ${pending.length} site${pending.length === 1 ? '' : 's'}`}
                            </button>
                          )}
                        </div>
                      );
                    })()}
                    <div className="zd-depts">
                      {Object.entries(c.sites).map(([site, n]) => (
                        <label key={site} className="zd-dept">
                          <span className="cell-ellipsis" style={{ maxWidth: 220 }} title={site}>{site} <span className="faint">({n})</span></span>
                          <select disabled={saving} className={`field${!c.site_categories[site] && c.site_suggestions[site] ? ' field--suggested' : ''}`} value={c.site_categories[site] ?? ''} onChange={(e) => { void update({ site_categories: { [site]: e.target.value } }); }} aria-label={`Category for ${site}`}>
                            <option value="" disabled>{c.site_suggestions[site] ? `${c.site_suggestions[site] === 'ebook' ? 'E-book' : 'Website'}?` : 'Choose…'}</option>
                            <option value="ebook">E-book</option>
                            <option value="website">Website</option>
                            <option value="skip">Skip</option>
                          </select>
                        </label>
                      ))}
                    </div>
                  </>
                ) : (
                  <span className="muted">No website addresses found in these chats yet. Click Re-read chats; if it stays empty, chats are sorted by what the visitor wrote.</span>
                )}
                {Object.keys(c.departments).length > 0 && (
                  <div className="zd-depts">
                    {Object.entries(c.departments).map(([d, n]) => (
                      <label key={d} className="zd-dept">
                        <span>{d} <span className="faint">({n})</span></span>
                        <select className="field" value={c.department_categories[d] ?? 'skip'} onChange={(e) => { void update({ department_categories: { [d]: e.target.value } }); }} aria-label={`Category for ${d}`}>
                          <option value="website">Website</option>
                          <option value="ebook">E-book</option>
                          <option value="skip">Skip</option>
                        </select>
                      </label>
                    ))}
                  </div>
                )}
                {Object.keys(c.no_site_guesses).length > 0 && (
                  <span className="muted">
                    Chats with no website, sorted by what the visitor wrote: {c.no_site_guesses.ebook ?? 0} e-book · {c.no_site_guesses.website ?? 0} website · {c.no_site_guesses.unclear ?? 0} unclear
                  </span>
                )}
              </>
            )}
          </div>
        </>
      )}
    </div>
  );
}
