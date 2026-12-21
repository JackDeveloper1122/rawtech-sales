import { useState, type FormEvent } from 'react';
import logoMark from '../assets/logo-mark.svg';
import { ApiError } from '../api/client';
import { useAuth } from '../state/auth';

export default function Login() {
  const { login } = useAuth();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const submit = async (e: FormEvent) => {
    e.preventDefault();
    setBusy(true);
    setError(null);
    try {
      await login(email.trim(), password);
    } catch (err) {
      const apiErr = err as ApiError;
      setError(apiErr.status === 429 ? 'Too many tries. Wait a minute and try again.' : apiErr.errors?.email?.[0] ?? apiErr.message);
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="login">
      <form className="login__card" onSubmit={submit} noValidate>
        <img src={logoMark} alt="" className="login__logo" />
        <h1>Sign in to Rawtech Sales</h1>
        <label htmlFor="login-email">Email</label>
        <input id="login-email" className="field" type="email" autoComplete="username" value={email} onChange={(e) => setEmail(e.target.value)} required autoFocus />
        <label htmlFor="login-password">Password</label>
        <input id="login-password" className="field" type="password" autoComplete="current-password" value={password} onChange={(e) => setPassword(e.target.value)} required />
        {error && <p className="login__error" role="alert">{error}</p>}
        <button type="submit" className="btn btn--dark login__submit" disabled={busy || !email || !password}>{busy ? 'Signing in…' : 'Sign in'}</button>
      </form>
    </div>
  );
}
