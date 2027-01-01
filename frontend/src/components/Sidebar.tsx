import { useState } from 'react';
import logoMark from '../assets/logo-mark.svg';
import { Link, NavLink } from 'react-router-dom';
import { useAuth } from '../state/auth';
import { useLive } from '../state/live';
import { BrandsIcon, HistoryIcon, HomeIcon, NeedsIcon, SettingsIcon, TeamIcon, VisitorsIcon } from './Icons';
import { useApi } from '../api/useApi';
import type { Rep } from '../api/types';

// Reps see the chat pages; admins also see Home, Brands and Settings.
const links = [
  { to: '/', label: 'Home', Icon: HomeIcon, end: true, admin: true },
  { to: '/needs-you', label: 'Needs you', Icon: NeedsIcon, badge: true },
  { to: '/visitors', label: 'Live chats', Icon: VisitorsIcon },
  { to: '/history', label: 'History', Icon: HistoryIcon },
  { to: '/brands', label: 'Brands', Icon: BrandsIcon, admin: true },
  { to: '/settings', label: 'Settings', Icon: SettingsIcon, admin: true },
];

export default function Sidebar() {
  const [teamOpen, setTeamOpen] = useState(true);
  const { user, setPresence } = useAuth();
  const { home } = useLive();
  const online = (home?.team ?? []).filter((m) => m.presence === 'online');
  const { data: needs } = useApi<{ count: number }>('/needs-you', 8000);
  const waiting = needs?.count ?? 0;
  const isAdmin = user?.role === 'admin';

  return (
    <nav aria-label="Main" className="sidebar">
      <Link to="/" className="sidebar__logo" aria-label="Rawtech Sales home">
        <img src={logoMark} alt="" className="logo-mark" />
      </Link>
      <div className="sidebar__status">
        <label htmlFor="status" className="sr-only">Your status</label>
        <select id="status" className="status-select" value={user?.presence ?? 'online'} onChange={(e) => { void setPresence(e.target.value as Rep['presence']); }}>
          <option value="online">● Online</option>
          <option value="away">● Away</option>
          <option value="offline">● Invisible</option>
        </select>
      </div>
      {links.filter((l) => isAdmin || !l.admin).map(({ to, label, Icon, end, badge }) => (
        <NavLink key={to} to={to} end={end} className={({ isActive }) => `nav-link${isActive ? ' active' : ''}`}>
          <Icon /><span className="label">{label}</span>
          {badge && waiting > 0 && <span className="nav-badge" aria-label={`${waiting} waiting`}>{waiting}</span>}
        </NavLink>
      ))}
      <button type="button" className="team-head" aria-expanded={teamOpen} onClick={() => setTeamOpen((o) => !o)}>
        <TeamIcon /><span className="label">Team</span>
      </button>
      {teamOpen && (
        <div className="team-list">
          <div className="team-all">View all<span className="count-pill">{online.length}</span></div>
          {online.map((m) => (
            <div key={m.id} className="team-member">
              <span className={`dot ${m.kind === 'agent' ? 'dot--ai' : 'dot--online'}`} />
              {m.name}
            </div>
          ))}
        </div>
      )}

    </nav>
  );
}
