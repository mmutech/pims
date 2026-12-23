import { useState } from 'react';
import { Redirect, useRouter } from 'expo-router';
import {
  ActivityIndicator,
  Alert,
  Pressable,
  RefreshControl,
  ScrollView,
  StyleSheet,
  Text,
  useWindowDimensions,
  View,
} from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import {
  CircleUserRound,
  Clock,
  KeyRound,
  LogOut,
  Mail,
  RefreshCw,
  ShieldCheck,
} from 'lucide-react-native';
import { useAuth } from '../../auth/AuthProvider';
import { Message } from '../../components/CountUi';
import { route } from '../../components/DistributionUi';
import {
  ProfileActionRow,
  ProfileInfoRow,
  ProfileSectionHeading,
  initialsFor,
} from '../../components/ProfileUi';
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

  const confirmSignOut = () => {
    if (busy) return;
    Alert.alert('Sign out?', 'You will need to sign in again to use PIMS Mobile.', [
      { text: 'Cancel', style: 'cancel' },
      {
        text: 'Sign out',
        style: 'destructive',
        onPress: () => {
          void handleSignOut();
        },
      },
    ]);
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
      <ScrollView
        contentContainerStyle={styles.scrollContent}
        refreshControl={
          <RefreshControl
            refreshing={refreshing}
            onRefresh={() => void handleRefresh()}
            tintColor={colors.navy}
          />
        }
      >
        <View
          style={[styles.page, { paddingHorizontal: horizontalPadding }]}
        >
          <View style={styles.headerRow}>
            <View style={styles.headerText}>
              <Text style={styles.eyebrow}>ACCOUNT</Text>
              <Text style={styles.title}>My profile</Text>
              <Text style={styles.subtitle}>
                Manage your account and security settings.
              </Text>
            </View>
            <Pressable
              accessibilityRole="button"
              accessibilityLabel="Refresh profile"
              disabled={refreshing}
              onPress={() => void handleRefresh()}
              style={({ pressed }) => [
                styles.refreshButton,
                pressed && styles.refreshButtonPressed,
                refreshing && styles.refreshButtonDisabled,
              ]}
            >
              <RefreshCw size={18} color={colors.navy} strokeWidth={2} />
            </Pressable>
          </View>

          <View style={styles.heroCard}>
            <View style={styles.heroOrb} />
            <View style={styles.avatar}>
              <Text style={styles.avatarText}>{initialsFor(user?.name)}</Text>
            </View>
            <View style={styles.heroDetails}>
              <Text style={styles.name} numberOfLines={1}>
                {user?.name ?? 'Team member'}
              </Text>
              <Text style={styles.email} numberOfLines={1}>
                {user?.email ?? 'Email unavailable'}
              </Text>
              <View style={styles.activePill}>
                <ShieldCheck size={13} color={colors.navy} strokeWidth={2.2} />
                <Text style={styles.activeText}>Signed in</Text>
              </View>
            </View>
          </View>

          <View style={styles.card}>
            <ProfileInfoRow
              icon={Mail}
              label="Email address"
              value={user?.email ?? 'Email unavailable'}
            />
            <View style={styles.divider} />
            <ProfileInfoRow
              icon={CircleUserRound}
              label="User ID"
              value={user ? `#${user.id}` : '—'}
            />
            <View style={styles.divider} />
            <ProfileInfoRow
              icon={Clock}
              label="Session expiry"
              value="30 minutes of inactivity"
            />
          </View>

          <ProfileSectionHeading
            title="Security"
            caption="Keep your account access protected."
          />
          <View style={styles.card}>
            <ProfileActionRow
              icon={KeyRound}
              title="Change password"
              subtitle="Update the password you use to sign in."
              onPress={() => router.push(route('/change-password'))}
            />
            <View style={styles.divider} />
            <ProfileActionRow
              icon={LogOut}
              title="Sign out"
              subtitle="End your session on this device."
              onPress={confirmSignOut}
              disabled={busy}
              danger
            />
          </View>

          {message ? <View style={styles.messageBlock}><Message text={message} /></View> : null}
          {sessionMessage ? (
            <View style={styles.messageBlock}>
              <Message text={sessionMessage} />
            </View>
          ) : null}

          <Text style={styles.footer}>PIMS Mobile · Inventory access</Text>
        </View>
      </ScrollView>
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
  scrollContent: { paddingBottom: 32, flexGrow: 1 },
  page: { width: '100%', maxWidth: 760, alignSelf: 'center', paddingTop: 24 },
  centered: {
    flex: 1,
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: colors.background,
  },
  headerRow: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: 16,
  },
  headerText: { flex: 1, minWidth: 0 },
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
    marginTop: 5,
  },
  subtitle: {
    color: colors.muted,
    fontSize: 14,
    marginTop: 4,
  },
  refreshButton: {
    width: 40,
    height: 40,
    borderRadius: 13,
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: colors.surface,
    borderWidth: 1,
    borderColor: colors.border,
  },
  refreshButtonPressed: { opacity: 0.65 },
  refreshButtonDisabled: { opacity: 0.5 },
  heroCard: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 16,
    marginTop: 24,
    padding: 22,
    borderRadius: 20,
    backgroundColor: colors.navy,
    overflow: 'hidden',
  },
  heroOrb: {
    position: 'absolute',
    width: 170,
    height: 170,
    borderRadius: 85,
    right: -70,
    top: -95,
    backgroundColor: 'rgba(255, 255, 255, 0.08)',
  },
  avatar: {
    width: 62,
    height: 62,
    borderRadius: 20,
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: 'rgba(255, 255, 255, 0.16)',
  },
  avatarText: {
    color: '#FFFFFF',
    fontSize: 22,
    fontWeight: '800',
    letterSpacing: 0.5,
  },
  heroDetails: { flex: 1, minWidth: 0 },
  name: {
    color: '#FFFFFF',
    fontSize: 19,
    fontWeight: '800',
  },
  email: {
    color: 'rgba(255, 255, 255, 0.75)',
    fontSize: 13,
    marginTop: 3,
  },
  activePill: {
    flexDirection: 'row',
    alignItems: 'center',
    alignSelf: 'flex-start',
    gap: 5,
    marginTop: 10,
    paddingHorizontal: 9,
    paddingVertical: 5,
    borderRadius: 999,
    backgroundColor: 'rgba(255, 255, 255, 0.16)',
  },
  activeText: {
    color: '#FFFFFF',
    fontSize: 11,
    fontWeight: '700',
  },
  card: {
    backgroundColor: colors.surface,
    borderRadius: 18,
    borderWidth: 1,
    borderColor: colors.border,
    paddingHorizontal: 16,
    marginTop: 16,
  },
  divider: {
    height: 1,
    backgroundColor: colors.border,
    marginHorizontal: -16,
  },
  messageBlock: { marginTop: 16 },
  footer: {
    color: colors.muted,
    fontSize: 12,
    textAlign: 'center',
    marginTop: 28,
  },
});
