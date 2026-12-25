import { useState } from 'react';

/**
 * Row buttons: Edit, Suspend/Resume and Delete. Delete asks "Delete? Yes / No" inline
 * (no browser pop-up) and shows what it will remove.
 */
export function RowActions({ suspended, onEdit, onToggle, onDelete, deleteWarning, busy, suspendLabel = 'Suspend', resumeLabel = 'Activate' }: {
  suspended: boolean;
  onEdit?: () => void;
  onToggle?: () => void;
  onDelete?: () => void;
  deleteWarning?: string;
  busy?: boolean;
  suspendLabel?: string;
  resumeLabel?: string;
}) {
  const [confirming, setConfirming] = useState(false);

  if (confirming) {
    return (
      <span style={{ display: 'inline-flex', gap: 6, alignItems: 'center', flexWrap: 'wrap' }} role="group" aria-label="Confirm delete">
        <span className="tone-lost">{deleteWarning ?? 'Delete for good?'}</span>
        <button type="button" className="btn btn--danger" disabled={busy} onClick={() => { setConfirming(false); onDelete?.(); }}>Yes, delete</button>
        <button type="button" className="btn" onClick={() => setConfirming(false)}>No</button>
      </span>
    );
  }

  return (
    <span style={{ display: 'inline-flex', gap: 4 }}>
      {onEdit && <button type="button" className="btn btn--link" disabled={busy} onClick={onEdit}>Edit</button>}
      {onToggle && <button type="button" className="btn btn--link" disabled={busy} onClick={onToggle}>{suspended ? resumeLabel : suspendLabel}</button>}
      {onDelete && <button type="button" className="btn btn--link tone-lost" disabled={busy} onClick={() => setConfirming(true)}>Delete</button>}
    </span>
  );
}
