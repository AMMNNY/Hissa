import { createContext, useCallback, useContext, useEffect, useRef, useState } from 'react';
import { session } from '../api/http';
import { clearChatHistory } from '../components/Chatbot';
import { walletApi } from '../api/transactions';
import { usersApi } from '../api/users';

const AuthContext = createContext(null);

export function AuthProvider({ children }) {
  const [user, setUser] = useState(null);
  const [wallet, setWallet] = useState(null);
  const [walletLoading, setWalletLoading] = useState(false);
  const [walletError, setWalletError] = useState(null);
  const walletRequest = useRef(0);
  const [ready, setReady] = useState(!session.token());
  const [sessionError, setSessionError] = useState(null);
  const [notice, setNotice] = useState('');

  const clear = useCallback(() => {
    session.clear();
    clearChatHistory();
    setUser(null);
    setWallet(null);
    setWalletLoading(false);
    setWalletError(null);
    walletRequest.current++;
  }, []);

  const restore = useCallback(async () => {
    const token = session.token();
    if (!token) return;
    setSessionError(null);
    setReady(false);
    try {
      const current = await usersApi.current();
      if (session.token() === token) setUser(current);
    } catch (error) {
      if (session.token() === token) setSessionError(error);
    } finally {
      setReady(true);
    }
  }, []);

  useEffect(() => {
    const unsubscribe = session.onExpiry((event) => {
      clear();
      setNotice(event.detail);
      setSessionError(null);
    });
    const timer = setTimeout(restore, 0);
    return () => {
      clearTimeout(timer);
      unsubscribe();
    };
  }, [clear, restore]);

  const refreshWallet = useCallback(async () => {
    const token = session.token();
    if (!token || !user || user.role === 'admin') return;
    const request = ++walletRequest.current;
    const isCurrent = () => session.token() === token && walletRequest.current === request;
    setWalletLoading(true);
    setWalletError(null);
    try {
      const updated = await walletApi.show();
      if (isCurrent()) setWallet(updated);
    } catch (error) {
      if (isCurrent()) {
        setWallet(null);
        setWalletError(error);
      }
    } finally {
      if (isCurrent()) setWalletLoading(false);
    }
  }, [user]);

  useEffect(() => {
    refreshWallet();
    if (!user || user.role === 'admin') return;
    function refreshOnReturn() {
      if (document.visibilityState === 'visible') refreshWallet();
    }
    document.addEventListener('visibilitychange', refreshOnReturn);
    return () => document.removeEventListener('visibilitychange', refreshOnReturn);
  }, [refreshWallet, user]);

  function startSession({ user: account, token }) {
    session.save(token);
    setNotice('');
    setUser(account);
  }

  const login = async (email, password) => startSession(await usersApi.login(email, password));
  const register = async (data) => startSession(await usersApi.register(data));

  async function logout() {
    if (session.token()) await usersApi.logout();
    clear();
  }

  function forgetSession() {
    clear();
    setSessionError(null);
    setReady(true);
  }

  return <AuthContext.Provider value={{
    user, wallet, walletLoading, walletError, ready, sessionError, notice, restore, forgetSession, login, register, logout, refreshWallet,
  }}>{children}</AuthContext.Provider>;
}

export const useAuth = () => useContext(AuthContext);
