import { useEffect, useRef, useState } from 'react';
import { agentNames, brands, planPricesByRegion } from '../data/mock';
import type { Category, Region } from '../data/types';
import { PageHeader, Section } from '../components/ui';

const WIDGET_URL = 'https://chat.rawtech.io/widget.js';
const steps = ['Reading home, about and services pages', 'Finding plans and prices', 'Collecting FAQs and policies', 'Picking up tone of voice'];

export default function Brands() {
  const [url, setUrl] = useState('https://northshore-ebooks.com');
  const [phase, setPhase] = useState<'idle' | 'scanning' | 'draft'>('idle');
  const [step, setStep] = useState(0);
  const [category, setCategory] = useState<Category>('ebook');
  const [region, setRegion] = useState<Region>('US');
  const [saved, setSaved] = useState(false);
  const [copied, setCopied] = useState(false);
  const timer = useRef<number | undefined>(undefined);

  useEffect(() => () => window.clearInterval(timer.current), []);

  const scan = () => {
    if (!url.trim()) return;
    window.clearInterval(timer.current);
    setPhase('scanning');
    setStep(0);
    setSaved(false);
    setCopied(false);
    timer.current = window.setInterval(() => {
      setStep((s) => {
        if (s + 1 >= steps.length) {
          window.clearInterval(timer.current);
          setPhase('draft');
        }
        return s + 1;
      });
    }, 600);
  };

  const slug = `northshore-${category === 'ebook' ? 'ebook' : 'web'}-${region.toLowerCase()}`;
  const snippet = `<script src="${WIDGET_URL}" data-brand="${slug}"></script>`;
  const prices = planPricesByRegion[region];

  return (
    <>
      <PageHeader title="Brands" />
      <div className="toolbar">
        <label htmlFor="burl" className="sr-only">Brand website</label>
        <input id="burl" className="field" style={{ width: 320 }} value={url} onChange={(e) => setUrl(e.target.value)} placeholder="https://brand-website.com" />
        <button type="button" className="btn btn--dark" onClick={scan}>Add brand</button>
        <span className="muted">We read the site and fill in the details for you</span>
        <span className="push muted">Total: {brands.length}</span>
      </div>

      {phase === 'scanning' && (
        <div className="scan-steps" aria-live="polite">
          {steps.map((s, i) => (
            <span key={s} className={i < step ? '' : i === step ? '' : 'faint'}>{i < step ? '✓' : i === step ? '…' : '·'} {s}</span>
          ))}
        </div>
      )}

      {phase === 'draft' && (
        <section className="draft" aria-label="Draft brand profile">
          <div className="draft__form">
            <label htmlFor="bn">Brand name</label><input id="bn" className="field" defaultValue="Northshore Ebooks" />
            <label htmlFor="bc">Category</label>
            <select id="bc" className="field" value={category} onChange={(e) => setCategory(e.target.value as Category)}>
              <option value="ebook">E-book</option><option value="website">Website</option>
            </select>
            <label htmlFor="br">Region</label>
            <select id="br" className="field" value={region} onChange={(e) => setRegion(e.target.value as Region)}>
              <option value="US">US</option><option value="UK">UK</option><option value="AU">AU</option>
            </select>
            <span>Agent shown as</span><b>{agentNames[category][region]} (AI)</b>
            <span>Plans found</span><span>Starter {prices[0]} · Pro {prices[1]} · Premium {prices[2]}</span>
            <span>Policies found</span><span>2 revisions · refund before writing starts · 12–18 day delivery</span>
            <span />
            <div style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
              <button type="button" className="btn btn--dark" onClick={() => setSaved(true)}>Save brand</button>
              <button type="button" className="btn">Upload extra docs</button>
              {saved && <span className="tone-won">Saved</span>}
            </div>
          </div>
          <div className="draft__snippet">
            <b>Chat snippet for this site</b>
            <code className="code">{snippet}</code>
            <div><button type="button" className="btn" onClick={() => { navigator.clipboard?.writeText(snippet).catch(() => undefined); setCopied(true); }}>{copied ? 'Copied' : 'Copy snippet'}</button></div>
            <span className="muted">Paste it before &lt;/body&gt; on every page of the site.</span>
          </div>
        </section>
      )}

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
              {brands.map((b) => (
                <tr key={b.id}>
                  <th scope="row"><a href="#">{b.name}</a></th>
                  <td>{b.category === 'ebook' ? 'E-book' : 'Website'}</td>
                  <td>{b.region}</td>
                  <td>{b.agentName} (AI)</td>
                  <td>{b.plans}</td>
                  <td>{b.chatsToday}</td>
                  <td>{b.lastSynced}</td>
                  <td className={b.status === 'prices_changed' ? 'tone-warn' : ''}>{b.status === 'live' ? 'Live' : 'Prices changed'}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </Section>
    </>
  );
}
