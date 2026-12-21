import * as Updates from 'expo-updates';
import { useEffect, type ReactNode } from 'react';
import { AppState } from 'react-native';

async function applyAvailableUpdate(): Promise<void> {
  if (!Updates.isEnabled || __DEV__) return;

  try {
    const update = await Updates.checkForUpdateAsync();
    if (update.isAvailable) {
      await Updates.fetchUpdateAsync();
      await Updates.reloadAsync();
    }
  } catch {
    // Keep the current app running if update checks fail (offline, server issue, etc.).
  }
}

export function AppUpdateProvider({ children }: { children: ReactNode }) {
  useEffect(() => {
    void applyAvailableUpdate();

    const subscription = AppState.addEventListener('change', (state) => {
      if (state === 'active') {
        void applyAvailableUpdate();
      }
    });

    return () => {
      subscription.remove();
    };
  }, []);

  return children;
}
