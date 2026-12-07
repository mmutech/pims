import { useMemo, useState } from 'react';
import { Redirect, useRouter } from 'expo-router';
import {
  ActivityIndicator,
  PanResponder,
  RefreshControl,
  ScrollView,
  StyleSheet,
  Text,
  useWindowDimensions,
  View,
} from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { CircleUserRound } from 'lucide-react-native';
import { useAuth } from '../../auth/AuthProvider';
import { Message, PrimaryButton } from '../../components/CountUi';
import { colors } from '../../theme';

export default function ProfileScreen() {
  const router = useRouter();
  const { width } = useWindowDimensions();
  const horizontalPadding = width >= 900 ? 32 : width >= 600 ? 24 : 20;
  const {
    token,
    user,
    loading,
    message: sessionMessage,
    refreshUser,
    signOut,
  } = useAuth();
  const [busy, setBusy] = useState(false);
  const [refreshing, setRefreshing] = useState(false);
  const [message, setMessage] = useState('');
  const tabSwipe = useMemo(
    () =>
      PanResponder.create({
        onMoveShouldSetPanResponder: (_, gesture) =>
          Math.abs(gesture.dx) > 12 &&
          Math.abs(gesture.dx) > Math.abs(gesture.dy) * 1.5,
        onPanResponderRelease: (_, gesture) => {
          if (gesture.dx > 80) router.push('/counts');
        },
      }),
    [router],
  );

  const handleRefresh = async () => {
    setRefreshing(true);
    setMessage('');
    try {
      await refreshUser();
    } catch (error) {
      setMessage(errorMessage(error));
    } finally {
      setRefreshing(false);
    }
  };

  const handleSignOut = async () => {
    setBusy(true);
    setMessage('');
    try {
      await signOut();
      router.replace('/login');
    } catch (error) {
      setMessage(errorMessage(error));
    } finally {
      setBusy(false);
    }
  };

  if (loading) {
    return (
      <View style={styles.centered}>
        <ActivityIndicator size="large" color={colors.navy} />
      </View>
    );
  }

  if (!token) return <Redirect href="/login" />;

  return (
    <SafeAreaView style={styles.safeArea}>
      <View
        style={[styles.page, { paddingHorizontal: horizontalPadding }]}
        {...tabSwipe.panHandlers}
      >
        <ScrollView
          contentContainerStyle={[
            styles.profileContent,
            { width: '100%', maxWidth: 720, alignSelf: 'center' },
          ]}
          refreshControl={
            <RefreshControl
              refreshing={refreshing}
              onRefresh={() => void handleRefresh()}
              tintColor={colors.navy}
            />
          }
        >
        <Text style={styles.eyebrow}>DISCO INVENTORY</Text>
        <Text style={styles.title}>Profile</Text>
        <View style={styles.profileCard}>
          <View style={styles.avatar}>
            <CircleUserRound
              size={34}
              color={colors.navy}
              strokeWidth={1.8}
            />
          </View>
          <Text style={styles.name}>{user?.name ?? 'Your profile'}</Text>
          <Text style={styles.email}>{user?.email ?? 'Email unavailable'}</Text>
        </View>
        {sessionMessage ? <Message text={sessionMessage} /> : null}
        {message ? <Message text={message} /> : null}
        <PrimaryButton
          disabled={busy}
          label="Sign out"
          loading={busy}
          onPress={() => void handleSignOut()}
        />
        </ScrollView>
      </View>
    </SafeAreaView>
  );
}

function errorMessage(error: unknown): string {
  return error instanceof Error
    ? error.message
    : 'Something went wrong. Please try again.';
}

const styles = StyleSheet.create({
  safeArea: { flex: 1, backgroundColor: colors.background },
  page: { flex: 1, width: '100%', maxWidth: 1100, alignSelf: 'center', paddingTop: 24 },
  profileContent: { paddingBottom: 24 },
  centered: {
    flex: 1,
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: colors.background,
  },
  eyebrow: {
    color: colors.navy,
    fontSize: 11,
    fontWeight: '800',
    letterSpacing: 1.5,
  },
  title: {
    color: colors.ink,
    fontSize: 28,
    fontWeight: '800',
    marginTop: 6,
  },
  profileCard: {
    alignItems: 'center',
    backgroundColor: colors.surface,
    borderRadius: 16,
    borderWidth: 1,
    borderColor: colors.border,
    marginTop: 24,
    padding: 24,
  },
  avatar: {
    width: 64,
    height: 64,
    alignItems: 'center',
    justifyContent: 'center',
    borderRadius: 22,
    backgroundColor: colors.navySoft,
    marginBottom: 14,
  },
  avatarText: { color: colors.navy, fontSize: 25, fontWeight: '800' },
  name: { color: colors.ink, fontSize: 18, fontWeight: '800' },
  email: { color: colors.muted, fontSize: 14, marginTop: 5 },
});
