import * as SecureStore from 'expo-secure-store';
import { createContext, useContext, useEffect, useState } from 'react';
import { ApiError, getCurrentUser, login, logout } from '../api';
import type { User } from '../types';

const TOKEN_KEY = 'pims_mobile_token';

interface AuthValue {
  token: string | null;
  user: User | null;
  loading: boolean;
  message: string;
  refreshUser: () => Promise<void>;
  signIn: (email: string, password: string) => Promise<void>;
  signOut: () => Promise<void>;
}

const AuthContext = createContext<AuthValue | null>(null);

export function AuthProvider({ children }: { children: React.ReactNode }) {
  const [token, setToken] = useState<string | null>(null);
  const [user, setUser] = useState<User | null>(null);
  const [loading, setLoading] = useState(true);
  const [message, setMessage] = useState('');

  useEffect(() => {
    let active = true;

    const restore = async () => {
      try {
        const savedToken = await SecureStore.getItemAsync(TOKEN_KEY);
        if (!savedToken) return;

        try {
          const currentUser = await getCurrentUser(savedToken);
          if (active) {
            setToken(savedToken);
            setUser(currentUser);
          }
        } catch (error) {
          if (error instanceof ApiError && error.status === 401) {
            await SecureStore.deleteItemAsync(TOKEN_KEY);
            if (active) setMessage('Your session expired. Sign in to continue.');
          } else if (active) {
            setToken(savedToken);
            setMessage(errorMessage(error));
          }
        }
      } catch (error) {
        if (active) setMessage(errorMessage(error));
      } finally {
        if (active) setLoading(false);
      }
    };

    void restore();
    return () => {
      active = false;
    };
  }, []);

  const signIn = async (email: string, password: string) => {
    const result = await login(email, password);
    await SecureStore.setItemAsync(TOKEN_KEY, result.token);
    setToken(result.token);
    setUser(result.user);
    setMessage('');
  };

  const signOut = async () => {
    if (token) {
      try {
        await logout(token);
      } catch {
        // Revoke locally even if the device is offline.
      }
    }

    await SecureStore.deleteItemAsync(TOKEN_KEY);
    setToken(null);
    setUser(null);
    setMessage('');
  };

  const refreshUser = async () => {
    if (!token) return;
    const currentUser = await getCurrentUser(token);
    setUser(currentUser);
    setMessage('');
  };

  return (
    <AuthContext.Provider
      value={{ token, user, loading, message, refreshUser, signIn, signOut }}
    >
      {children}
    </AuthContext.Provider>
  );
}

export function useAuth(): AuthValue {
  const context = useContext(AuthContext);
  if (!context) throw new Error('useAuth must be used within AuthProvider.');
  return context;
}

function errorMessage(error: unknown): string {
  return error instanceof Error
    ? error.message
    : 'Something went wrong. Please try again.';
}
