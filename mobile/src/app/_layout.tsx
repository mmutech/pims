import { Stack } from 'expo-router';
import { StatusBar } from 'expo-status-bar';
import { SafeAreaProvider } from 'react-native-safe-area-context';
import { AuthProvider } from '../auth/AuthProvider';
import { PushNotificationProvider } from '../push/PushNotificationProvider';
import { AppUpdateProvider } from '../updates/AppUpdateProvider';
import { colors } from '../theme';

export default function RootLayout() {
  return (
    <SafeAreaProvider>
      <AppUpdateProvider>
        <AuthProvider>
          <PushNotificationProvider>
            <StatusBar style="dark" />
            <Stack
              screenOptions={{
                headerShown: false,
                contentStyle: { backgroundColor: colors.background },
              }}
            >
              <Stack.Screen name="(tabs)" options={{ headerShown: false }} />
            </Stack>
          </PushNotificationProvider>
        </AuthProvider>
      </AppUpdateProvider>
    </SafeAreaProvider>
  );
}
