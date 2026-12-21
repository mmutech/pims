import { useRouter } from 'expo-router';
import Constants from 'expo-constants';
import * as Notifications from 'expo-notifications';
import { AndroidImportance } from 'expo-notifications';
import { Platform } from 'react-native';
import { useEffect, useRef, type ReactNode } from 'react';
import { registerPushToken, unregisterPushToken } from '../api';
import { useAuth } from '../auth/AuthProvider';
import { route } from '../components/DistributionUi';

const ANDROID_CHANNEL_ID = 'pims-default';

Notifications.setNotificationHandler({
  handleNotification: async () => ({
    shouldPlaySound: true,
    shouldSetBadge: false,
    shouldShowBanner: true,
    shouldShowList: true,
  }),
});

function notificationProjectId(): string | undefined {
  const configured =
    process.env.EXPO_PUBLIC_EXPO_PROJECT_ID ??
    Constants.expoConfig?.extra?.eas?.projectId ??
    Constants.easConfig?.projectId;

  return typeof configured === 'string' && configured.trim() !== ''
    ? configured.trim()
    : undefined;
}

async function expoPushToken(): Promise<string | null> {
  if (Platform.OS === 'web') return null;

  if (Platform.OS === 'android') {
    await Notifications.setNotificationChannelAsync(ANDROID_CHANNEL_ID, {
      name: 'PIMS notifications',
      importance: AndroidImportance.MAX,
      vibrationPattern: [0, 250, 250, 250],
      lightColor: '#192f4b',
    });
  }

  const { status: existingStatus } = await Notifications.getPermissionsAsync();
  let finalStatus = existingStatus;
  if (finalStatus !== 'granted') {
    const { status } = await Notifications.requestPermissionsAsync();
    finalStatus = status;
  }
  if (finalStatus !== 'granted') return null;

  const projectId = notificationProjectId();
  if (!projectId) return null;

  const token = await Notifications.getExpoPushTokenAsync({ projectId });
  return token.data || null;
}

function NotificationNavigation() {
  const router = useRouter();

  useEffect(() => {
    const subscription = Notifications.addNotificationResponseReceivedListener(
      (response) => {
        const target = response.notification.request.content.data?.target;
        if (typeof target === 'string' && target.startsWith('/')) {
          router.push(route(target));
        }
      },
    );

    return () => subscription.remove();
  }, [router]);

  return null;
}

export function PushNotificationProvider({ children }: { children: ReactNode }) {
  const { token } = useAuth();
  const authTokenRef = useRef<string | null>(null);
  const pushTokenRef = useRef<string | null>(null);

  useEffect(() => {
    let cancelled = false;

    const sync = async () => {
      const nextAuthToken = token;
      const previousAuthToken = authTokenRef.current;
      const currentPushToken = pushTokenRef.current;

      if (!nextAuthToken) {
        authTokenRef.current = null;
        if (previousAuthToken && currentPushToken) {
          try {
            await unregisterPushToken(previousAuthToken, currentPushToken);
          } catch {
            // The server also removes device tokens when a session is revoked.
          }
        }
        pushTokenRef.current = null;
        return;
      }

      if (previousAuthToken === nextAuthToken && currentPushToken) return;

      const nextPushToken = await expoPushToken().catch(() => null);
      if (cancelled || !nextPushToken) return;

      try {
        await registerPushToken(nextAuthToken, nextPushToken, Platform.OS);
        authTokenRef.current = nextAuthToken;
        pushTokenRef.current = nextPushToken;
      } catch {
        // Registration is retried on the next token/app-state change.
      }
    };

    void sync();
    return () => {
      cancelled = true;
    };
  }, [token]);

  return (
    <>
      {children}
      <NotificationNavigation />
    </>
  );
}
