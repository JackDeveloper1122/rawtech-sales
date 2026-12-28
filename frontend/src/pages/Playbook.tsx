import { useState } from 'react';
import { ApiError, api, downloadFile } from '../api/client';
import { useApi } from '../api/useApi';
import type { Category, Region } from '../api/types';
import { useAuth } from '../state/auth';
import { ErrorBar, PageHeader, Section } from '../components/ui';

interface Entry { id: number; section: string; title: string; guidance: string; examples: string[]; sources: number; status: 'draft' | 'approved' }
interface Status { ai_ready: boolean; won_total: number; won_marked_by_team: number; won_read: number; lost_target: number; lost_read: number; entries: number; approved: number }
interface PlaybookData { agents: { category: Category; region: Region; name: string }[]; status: Status; entries: Entry[] }

const SECTIONS: { id: string; label: string; hint: string }[] = [
  { id: 'opener', label: 'Openers', hint: 'First replies that get the chat going' },
  { id: 'discovery', label: 'Discovery questions', hint: 'Questions that uncover the need' },
  { id: 'pitch', label: 'Pitch & proof', hint: 'Samples, process, guarantees that build trust' },
  { id: 'objection', label: 'Objections', hint: 'What customers worry about and the reply that works' },
  { id: 'pricing', label: 'Pricing', hint: 'How and when to present price and packages' },
  { id: 'closing', label: 'Closing', hint: 'Lines that get the commitment' },
  { id: 'followup', label: 'Follow-up', hint: 'Keeping momentum when they go quiet' },
  { id: 'tone', label: 'Tone', hint: 'How the best reps sound' },
  { id: 'avoid', label: 'Avoid', hint: 'What lost chats did wrong' },
];

const errorText = (e: unknown) => {
  const err = e as ApiError;
  return Object.values(err.errors ?? {})[0]?.[0] ?? err.message;
};

const SHOW_TRAINING = false;

export default function Playbook() {
  const { user } = useAuth();
  const isAdmin = user?.role === 'admin';
  const [agent, setAgent] = useState<{ category: Category; region: Region }>({ category: 'ebook', region: 'US' });
  const q = `category=${agent.category}&region=${agent.region}`;
  const { data, error, reload } = useApi<PlaybookData>(`/playbook?${q}`);
  const [busy, setBusy] = useState<string | null>(null);
  const [msg, setMsg] = useState<string | null>(null);
  const [err, setErr] = useState<string | null>(null);
  const [wonText, setWonText] = useState('');
  const s = data?.status;
  const name = data?.agents.find((a) => a.category === agent.category && a.region === agent.region)?.name ?? '';

  const readChats = async () => {
    setBusy('read'); setErr(null);
    try {
      for (let i = 0; i < 1000; i++) {
        const r = await api<Status & { read: number }>('/playbook/analyze', { body: agent });
        setMsg(`Read ${r.won_read} of ${r.won_total} won chats · ${r.lost_read} of ${r.lost_target} comparison chats`);
        if (r.read === 0 || (r.won_read >= r.won_total && r.lost_read >= r.lost_target)) break;
        if (i % 3 === 2) void reload();
      }
    } catch (e) { setErr(errorText(e)); } finally { setBusy(null); await reload(); }
  };

  const build = async () => {
    setBusy('build'); setErr(null); setMsg('Writing the playbook… this can take a minute.');
    try {
      await api('/playbook/build', { body: agent });
      setMsg('Playbook written. Review the points below and approve the ones the AI should use.');
    } catch (e) { setErr(errorText(e)); setMsg(null); } finally { setBusy(null); await reload(); }
  };

  const exportChats = async () => {
    setBusy('export'); setErr(null);
    try {
      await downloadFile(`/playbook/export?${q}`, `training-chats-${agent.region}-${agent.category}.json`);
      setMsg('Downloaded. Put the file in a folder, connect that folder to the Claude chat, and ask Claude to write the playbook from it.');
    } catch (e) { setErr(errorText(e)); } finally { setBusy(null); }
  };

  const importPlaybook = async (file: File) => {
    setBusy('import'); setErr(null);
    try {
      const parsed = JSON.parse(await file.text()) as { entries?: unknown[] } | unknown[];
      const entries = Array.isArray(parsed) ? parsed : parsed.entries;
      if (!Array.isArray(entries) || entries.length === 0) throw new Error('That file has no playbook entries.');
      const r = await api<{ imported: number }>('/playbook/import', { body: { ...agent, entries } });
      setMsg(`Imported ${r.imported} playbook points as drafts. Review and approve them below.`);
    } catch (e) { setErr(e instanceof SyntaxError ? 'That file isn’t valid JSON.' : errorText(e)); } finally { setBusy(null); await reload(); }
  };

  const markWon = async () => {
    const items = wonText.split(/[\n,;]+/).map((x) => x.trim()).filter(Boolean);
    if (!items.length) return;
    setBusy('won'); setErr(null);
    try {
      const r = await api<{ matched: number; unmatched: string[] }>('/playbook/won', { body: { items } });
      setMsg(`Marked ${r.matched} chat${r.matched === 1 ? '' : 's'} as won.${r.unmatched.length ? ` Not found (${r.unmatched.length}): ${r.unmatched.slice(0, 8).join(', ')}${r.unmatched.length > 8 ? '…' : ''}` : ''}`);
      setWonText(r.unmatched.join('\n'));
    } catch (e) { setErr(errorText(e)); } finally { setBusy(null); await reload(); }
  };

  return (
    <>
      <PageHeader title="Playbook" />
      <div className="toolbar">
        <label htmlFor="pb-agent" className="sr-only">Agent</label>
        <select id="pb-agent" className="field" style={{ minWidth: 260, fontWeight: 600 }} value={`${agent.category}:${agent.region}`}
          onChange={(e) => { const [c, r] = e.target.value.split(':'); setAgent({ category: c as Category, region: r as Region }); setMsg(null); setErr(null); }}>
          {(data?.agents ?? [{ category: 'ebook', region: 'US', name: 'Emily' }]).map((a) => (
            <option key={`${a.category}:${a.region}`} value={`${a.category}:${a.region}`}>{a.name} · {a.region} {a.category === 'ebook' ? 'e-book' : 'website'}</option>
          ))}
        </select>
        <span className="push muted">{s ? `${s.approved} approved · ${s.entries - s.approved} to review` : ''}</span>
      </div>
      <ErrorBar message={error ?? err} />
      {msg && <div className="ok-bar" style={{ margin: '8px 30px 0' }} role="status">{msg}</div>}

      {/* Training tools hidden for now: set SHOW_TRAINING to true to bring them back. */}
      {SHOW_TRAINING && isAdmin && s && (
        <Section title={`Train ${name}`}>
          {!s.ai_ready && <p className="tone-warn" style={{ marginTop: 0 }}>Chat reading is off until the Anthropic API key is added (GitHub repo secret <code>ANTHROPIC_API_KEY</code>).</p>}
          <div className="pb-steps">
            <div className="pb-step">
              <b>1. Mark your team’s won chats</b>
              <span className="muted">Paste visitor emails or Zendesk chat links/IDs, one per line.</span>
              <textarea className="side-notes" style={{ height: 90 }} value={wonText} onChange={(e) => setWonText(e.target.value)} placeholder={'jane@example.com\nhttps://websitecruise.zendesk.com/…#chats/2501…'} aria-label="Won chats" />
              <div><button type="button" className="btn" disabled={!!busy || !wonText.trim()} onClick={() => { void markWon(); }}>{busy === 'won' ? 'Marking…' : 'Mark as won'}</button></div>
              <span className="muted">{s.won_total} won chats for {name} · {s.won_marked_by_team} from your team</span>
            </div>
            <div className="pb-step">
              <b>2. Write it with Claude (free)</b>
              <span className="muted">Download the best won chats plus some that didn’t buy (names, emails, numbers and links removed), have Claude write the playbook, then upload it.</span>
              <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
                <button type="button" className="btn btn--dark" disabled={!!busy || s.won_total === 0} onClick={() => { void exportChats(); }}>{busy === 'export' ? 'Preparing…' : 'Download chats'}</button>
                <label className={`btn${busy ? ' btn--disabled' : ''}`} style={{ display: 'inline-flex', alignItems: 'center', cursor: busy ? 'not-allowed' : 'pointer' }}>
                  {busy === 'import' ? 'Uploading…' : 'Upload playbook'}
                  <input type="file" accept=".json,application/json" className="sr-only" disabled={!!busy}
                    onChange={(e) => { const f = e.target.files?.[0]; e.target.value = ''; if (f) void importPlaybook(f); }} />
                </label>
              </div>
              <span className="muted">{s.won_total} won chats available</span>
            </div>
            <div className="pb-step">
              <b>Or: let the app read them (API key)</b>
              <span className="muted">The AI reads every won chat, plus up to 300 chats that didn’t buy, and takes notes on how the rep sold.</span>
              <div className="pb-progress"><span style={{ width: `${s.won_total ? Math.round((s.won_read / s.won_total) * 100) : 0}%` }} /></div>
              <span className="muted">{s.won_read} / {s.won_total} won · {s.lost_read} / {s.lost_target} comparison</span>
              <div><button type="button" className="btn btn--dark" disabled={!!busy || !s.ai_ready || s.won_total === 0} onClick={() => { void readChats(); }}>{busy === 'read' ? 'Reading…' : 'Read chats'}</button></div>
            </div>
            <div className="pb-step">
              <b>…then write the playbook (API key)</b>
              <span className="muted">Turns the notes into points for each part of the sale. Approved points are kept when you rewrite.</span>
              <div><button type="button" className="btn btn--dark" disabled={!!busy || !s.ai_ready || s.won_read < 3} onClick={() => { void build(); }}>{busy === 'build' ? 'Writing…' : s.entries ? 'Rewrite drafts' : 'Write playbook'}</button></div>
            </div>
          </div>
        </Section>
      )}

      {data && data.entries.length === 0 && <div className="empty">No playbook for {name} yet.{isAdmin ? ' Follow the three steps above.' : ''}</div>}
      {data && SECTIONS.map((sec) => {
        const items = data.entries.filter((e) => e.section === sec.id);
        if (!items.length) return null;
        return (
          <Section key={sec.id} title={sec.label} right={sec.hint}>
            <div className="pb-list">{items.map((e) => <EntryCard key={e.id} e={e} canEdit={isAdmin} reload={reload} />)}</div>
          </Section>
        );
      })}
    </>
  );
}

function EntryCard({ e, canEdit, reload }: { e: Entry; canEdit: boolean; reload: () => Promise<void> }) {
  const [editing, setEditing] = useState(false);
  const [title, setTitle] = useState(e.title);
  const [guidance, setGuidance] = useState(e.guidance);

  const save = async (body: Record<string, unknown>) => {
    await api(`/playbook/entries/${e.id}`, { method: 'PUT', body });
    setEditing(false);
    await reload();
  };

  return (
    <div className={`pb-entry${e.status === 'approved' ? ' pb-entry--ok' : ''}`}>
      {editing ? (
        <>
          <input className="field" value={title} onChange={(ev) => setTitle(ev.target.value)} aria-label="Title" />
          <textarea className="side-notes" style={{ height: 80 }} value={guidance} onChange={(ev) => setGuidance(ev.target.value)} aria-label="Guidance" />
          <div style={{ display: 'flex', gap: 6 }}>
            <button type="button" className="btn btn--dark" onClick={() => { void save({ title, guidance, status: 'approved' }); }}>Save & approve</button>
            <button type="button" className="btn" onClick={() => setEditing(false)}>Cancel</button>
          </div>
        </>
      ) : (
        <>
          <div className="pb-entry__head">
            <b>{e.title}</b>
            <span className={e.status === 'approved' ? 'tone-won' : 'muted'}>{e.status === 'approved' ? 'Approved' : 'Draft'}{e.sources ? ` · from ${e.sources} chat${e.sources === 1 ? '' : 's'}` : ''}</span>
          </div>
          <p>{e.guidance}</p>
          {e.examples.length > 0 && <ul className="pb-examples">{e.examples.map((x, i) => <li key={i}>“{x}”</li>)}</ul>}
          {canEdit && (
            <div style={{ display: 'flex', gap: 10 }}>
              {e.status !== 'approved' && <button type="button" className="btn btn--link" onClick={() => { void save({ status: 'approved' }); }}>Approve</button>}
              {e.status === 'approved' && <button type="button" className="btn btn--link" onClick={() => { void save({ status: 'draft' }); }}>Unapprove</button>}
              <button type="button" className="btn btn--link" onClick={() => setEditing(true)}>Edit</button>
              <button type="button" className="btn btn--link tone-lost" onClick={() => { if (window.confirm('Delete this point?')) void api(`/playbook/entries/${e.id}`, { method: 'DELETE' }).then(reload); }}>Delete</button>
            </div>
          )}
        </>
      )}
    </div>
  );
}
