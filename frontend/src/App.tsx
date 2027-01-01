import { useEffect, useRef } from 'react';
import { BrowserRouter, Navigate, Route, Routes, useNavigate } from 'react-router-dom';
import { api } from './api/client';
import Sidebar from './components/Sidebar';
import logoMark from './assets/logo-mark.svg';
import ChatWindow from './components/ChatWindow';
import ChatDock from './components/ChatDock';
import { AuthProvider, useAuth } from './state/auth';
import { ChatsProvider } from './state/chats';
import { LiveProvider } from './state/live';
import { Notifier } from './components/Notifier';
import { AttentionAlert } from './components/AttentionAlert';
import Login from './pages/Login';
import Home from './pages/Home';
import Visitors from './pages/Visitors';
import History from './pages/History';
import Monitor from './pages/Monitor';
import Brands from './pages/Brands';
import Settings from './pages/Settings';
import Playbook from './pages/Playbook';
import NeedsYou from './pages/NeedsYou';

/** Zendesk sends the admin back to the dashboard with ?code=…&state=… after they click Allow. */
function ZendeskReturn() {
  const navigate = useNavigate();
  const done = useRef(false);

  useEffect(() => {
    const q = new URLSearchParams(window.location.search);
    const code = q.get('code');
    const state = q.get('state');
    const denied = q.get('error');
    if (done.current || (!code && !denied) || !state) return;
    done.current = true;
    const go = (notice: string) => navigate(`/settings?tab=zendesk&notice=${encodeURIComponent(notice)}`, { replace: true });

    if (denied) { go('Zendesk access was not allowed. Try Connect account again.'); return; }
    api('/integrations/zendesk/callback', { body: { code, state } })
      .then(() => go('Zendesk connected. Click Import chats to pull your past chats.'))
      .catch((e: Error) => go(`Couldn’t connect Zendesk: ${e.message}`));
  }, [navigate]);

  return null;
}

function Workspace() {
  const { user, ready } = useAuth();
  if (!ready) return <div className="boot" aria-busy="true" aria-label="Loading"><img src={logoMark} alt="" className="boot__logo" /></div>;
  if (!user) return <Login />;

  return (
    <LiveProvider>
      <ChatsProvider>
        <ZendeskReturn />
        <div className="app">
          <Sidebar />
          <main className="content">
            <Routes>
              <Route path="/" element={user.role === 'admin' ? <Home /> : <Navigate to="/needs-you" replace />} />
              <Route path="/needs-you" element={<NeedsYou />} />
              <Route path="/visitors" element={<Visitors />} />
              <Route path="/history" element={<History />} />
              <Route path="/monitor" element={<Monitor />} />
              <Route path="/brands" element={<Brands />} />
              <Route path="/playbook" element={<Playbook />} />
              <Route path="/settings" element={<Settings />} />
              <Route path="*" element={<Navigate to="/" replace />} />
            </Routes>
          </main>
          <ChatWindow />
          <ChatDock />
          <Notifier />
          <AttentionAlert />
        </div>
      </ChatsProvider>
    </LiveProvider>
  );
}

export default function App() {
  return (
    <BrowserRouter>
      <AuthProvider>
        <Workspace />
      </AuthProvider>
    </BrowserRouter>
  );
}
