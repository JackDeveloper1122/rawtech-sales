import logoMark from '../assets/logo-mark.svg';
import { Link, NavLink } from 'react-router-dom';
import { useAuth } from '../state/auth';
import { BrandsIcon, HistoryIcon, HomeIcon, NeedsIcon, SettingsIcon, VisitorsIcon } from './Icons';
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
  const { user, setPresence } = useAuth();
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

    </nav>
  );
}
