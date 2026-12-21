import { useCallback, useEffect, useRef, useState } from 'react';
import { api } from './client';

/** Loads `path` and keeps it fresh. `poll` (ms) refetches in the background while the tab is visible. */
export function useApi<T>(path: string | null, poll?: number) {
  const [data, setData] = useState<T | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [loading, setLoading] = useState(Boolean(path));
  const live = useRef(true);

  const load = useCallback(async (quiet = false) => {
    if (!path) return;
    if (!quiet) setLoading(true);
    try {
      const result = await api<T>(path);
      if (live.current) { setData(result); setError(null); }
    } catch (e) {
      if (live.current) setError((e as Error).message);
    } finally {
      if (live.current) setLoading(false);
    }
  }, [path]);

  useEffect(() => {
    live.current = true;
    void load();
    let id: number | undefined;
    if (poll) {
      id = window.setInterval(() => { if (document.visibilityState === 'visible') void load(true); }, poll);
    }
    return () => { live.current = false; window.clearInterval(id); };
  }, [load, poll]);

  return { data, error, loading, reload: () => load(true), setData };
}
