import { useState } from 'react';
import logoMark from '../assets/logo-mark.svg';
import { Link, NavLink } from 'react-router-dom';
import { useAuth } from '../state/auth';
import { useLive } from '../state/live';
import { BrandsIcon, HistoryIcon, HomeIcon, MonitorIcon, PlaybookIcon, SettingsIcon, TeamIcon, VisitorsIcon } from './Icons';
import type { Rep } from '../api/types';

const links = [
  { to: '/', label: 'Home', Icon: HomeIcon, end: true },
  { to: '/visitors', label: 'Visitors', Icon: VisitorsIcon },
  { to: '/history', label: 'History', Icon: HistoryIcon },
  { to: '/monitor', label: 'Monitor', Icon: MonitorIcon },
  { to: '/brands', label: 'Brands', Icon: BrandsIcon },
  { to: '/playbook', label: 'Playbook', Icon: PlaybookIcon },
  { to: '/settings', label: 'Settings', Icon: SettingsIcon },
];

export default function Sidebar() {
  const [teamOpen, setTeamOpen] = useState(true);
  const { user, setPresence } = useAuth();
  const { home } = useLive();
  const online = (home?.team ?? []).filter((m) => m.presence === 'online');
  const approvals = (home?.attention ?? []).filter((a) => a.why.startsWith('Price approval')).length;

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
      {links.map(({ to, label, Icon, end }) => (
        <NavLink key={to} to={to} end={end} className={({ isActive }) => `nav-link${isActive ? ' active' : ''}`}>
          <Icon /><span className="label">{label}</span>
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
      <div className="sidebar__footer">
        <Link to="/" className="requests-pill">{approvals} price approval{approvals === 1 ? '' : 's'}</Link>
      </div>
    </nav>
  );
}
