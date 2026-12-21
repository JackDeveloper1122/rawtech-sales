import { createContext, useContext, type ReactNode } from 'react';
import { useApi } from '../api/useApi';
import type { HomeData, SettingsData, VisitorsData } from '../api/types';

/** Data many screens share (sidebar, home, visitors), refreshed in the background. */
interface LiveState {
  home: HomeData | null;
  visitors: VisitorsData | null;
  settings: SettingsData | null;
  reloadHome: () => Promise<void>;
  reloadVisitors: () => Promise<void>;
  reloadSettings: () => Promise<void>;
}

const LiveContext = createContext<LiveState | null>(null);

export function LiveProvider({ children }: { children: ReactNode }) {
  const home = useApi<HomeData>('/home', 10000);
  const visitors = useApi<VisitorsData>('/visitors', 8000);
  const settings = useApi<SettingsData>('/settings', 60000);

  return (
    <LiveContext.Provider value={{
      home: home.data, visitors: visitors.data, settings: settings.data,
      reloadHome: home.reload, reloadVisitors: visitors.reload, reloadSettings: settings.reload,
    }}>
      {children}
    </LiveContext.Provider>
  );
}

export function useLive() {
  const ctx = useContext(LiveContext);
  if (!ctx) throw new Error('useLive must be used inside LiveProvider');
  return ctx;
}
