import * as Location from 'expo-location';
import * as SecureStore from 'expo-secure-store';
import { AppState, Platform, View, type AppStateStatus } from 'react-native';
import { createContext, useCallback, useContext, useEffect, useRef, useState } from 'react';
import {
  ApiError,
  changePassword as changePasswordRequest,
  getCurrentUser,
  login,
  logout,
  type AuthLocationPayload,
} from '../api';
import type { User } from '../types';

const TOKEN_KEY = 'pims_mobile_token';
const LAST_ACTIVITY_KEY = 'pims_mobile_last_activity';
const INACTIVITY_LIMIT_MS = 30 * 60 * 1000;

interface AuthValue {
  token: string | null;
  user: User | null;
  loading: boolean;
  message: string;
  refreshUser: () => Promise<void>;
  changePassword: (currentPassword: string, password: string) => Promise<void>;
  signIn: (email: string, password: string) => Promise<void>;
  signOut: (reason?: 'manual' | 'timeout') => Promise<void>;
}

const AuthContext = createContext<AuthValue | null>(null);

async function captureLocationPayload(): Promise<AuthLocationPayload> {
  const payload: AuthLocationPayload = {
    client_time: new Date().toISOString(),
    device_platform: Platform.OS,
  };

  try {
    const permission = await Location.requestForegroundPermissionsAsync();
    if (permission.status !== 'granted') return payload;

    const position = await Promise.race([
      Location.getCurrentPositionAsync({ accuracy: Location.Accuracy.Balanced }),
      new Promise<null>((resolve) => setTimeout(() => resolve(null), 4000)),
    ]);

    if (position) {
      payload.latitude = position.coords.latitude;
      payload.longitude = position.coords.longitude;
      payload.accuracy = position.coords.accuracy;
    }
  } catch {
    // Location is optional; login/logout must still work.
  }

  return payload;
}

export function AuthProvider({ children }: { children: React.ReactNode }) {
  const [token, setToken] = useState<string | null>(null);
  const [user, setUser] = useState<User | null>(null);
  const [loading, setLoading] = useState(true);
  const [message, setMessage] = useState('');
  const tokenRef = useRef<string | null>(null);
  const signingOutRef = useRef(false);

  const clearLocalSession = useCallback(async (nextMessage = '') => {
    await SecureStore.deleteItemAsync(TOKEN_KEY);
    await SecureStore.deleteItemAsync(LAST_ACTIVITY_KEY);
    tokenRef.current = null;
    setToken(null);
    setUser(null);
    setMessage(nextMessage);
  }, []);

  const touchActivity = useCallback(async () => {
    if (!tokenRef.current) return;
    await SecureStore.setItemAsync(LAST_ACTIVITY_KEY, String(Date.now()));
  }, []);

  const checkTimeout = useCallback(async () => {
    if (!tokenRef.current || signingOutRef.current) return;
    const last = await SecureStore.getItemAsync(LAST_ACTIVITY_KEY);
    const lastMs = last ? Number(last) : NaN;
    if (!Number.isFinite(lastMs) || Date.now() - lastMs >= INACTIVITY_LIMIT_MS) {
      signingOutRef.current = true;
      try {
        const currentToken = tokenRef.current;
        if (currentToken) {
          try {
            const payload = await captureLocationPayload();
            await logout(currentToken, payload);
          } catch {
            // local revoke still applies
          }
        }
        await clearLocalSession('Your session expired after 30 minutes of inactivity.');
      } finally {
        signingOutRef.current = false;
      }
    }
  }, [clearLocalSession]);

  useEffect(() => {
    let active = true;

    const restore = async () => {
      try {
        const savedToken = await SecureStore.getItemAsync(TOKEN_KEY);
        if (!savedToken) return;

        const last = await SecureStore.getItemAsync(LAST_ACTIVITY_KEY);
        const lastMs = last ? Number(last) : NaN;
        if (Number.isFinite(lastMs) && Date.now() - lastMs >= INACTIVITY_LIMIT_MS) {
          await SecureStore.deleteItemAsync(TOKEN_KEY);
          await SecureStore.deleteItemAsync(LAST_ACTIVITY_KEY);
          if (active) setMessage('Your session expired after 30 minutes of inactivity.');
          return;
        }

        try {
          const currentUser = await getCurrentUser(savedToken);
          if (active) {
            tokenRef.current = savedToken;
            setToken(savedToken);
            setUser(currentUser);
            await SecureStore.setItemAsync(LAST_ACTIVITY_KEY, String(Date.now()));
          }
        } catch (error) {
          if (error instanceof ApiError && error.status === 401) {
            await SecureStore.deleteItemAsync(TOKEN_KEY);
            await SecureStore.deleteItemAsync(LAST_ACTIVITY_KEY);
            if (active) setMessage('Your session expired. Sign in to continue.');
          } else if (active) {
            tokenRef.current = savedToken;
            setToken(savedToken);
            await SecureStore.setItemAsync(LAST_ACTIVITY_KEY, String(Date.now()));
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

  useEffect(() => {
    if (!token) return;
    const onState = (state: AppStateStatus) => {
      if (state === 'active') {
        void checkTimeout().then(() => touchActivity());
      } else {
        void touchActivity();
      }
    };
    const subscription = AppState.addEventListener('change', onState);
    const interval = setInterval(() => {
      void checkTimeout();
    }, 60_000);
    void touchActivity();
    return () => {
      subscription.remove();
      clearInterval(interval);
    };
  }, [token, checkTimeout, touchActivity]);

  const changePassword = async (currentPassword: string, password: string) => {
    if (!tokenRef.current) {
      throw new Error('Your session expired. Sign in to continue.');
    }

    await checkTimeout();
    if (!tokenRef.current) {
      throw new Error('Your session expired. Sign in to continue.');
    }

    await changePasswordRequest(tokenRef.current, currentPassword, password);
    await touchActivity();
    setMessage('');
  };

  const signIn = async (email: string, password: string) => {
    const payload = await captureLocationPayload();
    const result = await login(email, password, payload);
    await SecureStore.setItemAsync(TOKEN_KEY, result.token);
    await SecureStore.setItemAsync(LAST_ACTIVITY_KEY, String(Date.now()));
    tokenRef.current = result.token;
    setToken(result.token);
    setUser(result.user);
    setMessage('');
  };

  const signOut = async (_reason: 'manual' | 'timeout' = 'manual') => {
    if (signingOutRef.current) return;
    signingOutRef.current = true;
    const currentToken = tokenRef.current;
    try {
      if (currentToken) {
        try {
          const payload = await captureLocationPayload();
          await logout(currentToken, payload);
        } catch {
          // Revoke locally even if the device is offline.
        }
      }
      await clearLocalSession('');
    } finally {
      signingOutRef.current = false;
    }
  };

  const refreshUser = async () => {
    if (!tokenRef.current) return;
    try {
      await checkTimeout();
      if (!tokenRef.current) return;
      const currentUser = await getCurrentUser(tokenRef.current);
      await touchActivity();
      setUser(currentUser);
      setMessage('');
    } catch (error) {
      if (error instanceof ApiError && error.status === 401) {
        await clearLocalSession('Your session expired. Sign in to continue.');
        return;
      }
      throw error;
    }
  };

  return (
    <AuthContext.Provider
      value={{
        token,
        user,
        loading,
        message,
        refreshUser,
        changePassword,
        signIn,
        signOut,
      }}
    >
      <View
        style={{ flex: 1 }}
        onStartShouldSetResponderCapture={() => {
          void touchActivity();
          return false;
        }}
        onMoveShouldSetResponderCapture={() => {
          void touchActivity();
          return false;
        }}
      >
        {children}
      </View>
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
