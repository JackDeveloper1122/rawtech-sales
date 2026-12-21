import { BrowserRouter, Navigate, Route, Routes } from 'react-router-dom';
import Sidebar from './components/Sidebar';
import ChatWindow from './components/ChatWindow';
import ChatDock from './components/ChatDock';
import { AuthProvider, useAuth } from './state/auth';
import { ChatsProvider } from './state/chats';
import { LiveProvider } from './state/live';
import Login from './pages/Login';
import Home from './pages/Home';
import Visitors from './pages/Visitors';
import History from './pages/History';
import Monitor from './pages/Monitor';
import Brands from './pages/Brands';
import Settings from './pages/Settings';

function Workspace() {
  const { user, ready } = useAuth();
  if (!ready) return <div className="boot" aria-busy="true">Loading…</div>;
  if (!user) return <Login />;

  return (
    <LiveProvider>
      <ChatsProvider>
        <div className="app">
          <Sidebar />
          <main className="content">
            <Routes>
              <Route path="/" element={<Home />} />
              <Route path="/visitors" element={<Visitors />} />
              <Route path="/history" element={<History />} />
              <Route path="/monitor" element={<Monitor />} />
              <Route path="/brands" element={<Brands />} />
              <Route path="/settings" element={<Settings />} />
              <Route path="*" element={<Navigate to="/" replace />} />
            </Routes>
          </main>
          <ChatWindow />
          <ChatDock />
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
