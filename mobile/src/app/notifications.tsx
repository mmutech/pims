import { Redirect } from 'expo-router';
import { ActivityIndicator, ScrollView, StyleSheet, Text, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { Bell } from 'lucide-react-native';
import { useAuth } from '../auth/AuthProvider';
import { BackButton } from '../components/BackButton';
import { colors } from '../theme';

export default function NotificationsScreen() {
  const { token, loading } = useAuth();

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
      <ScrollView contentContainerStyle={styles.content}>
        <View style={styles.headerRow}>
          <BackButton />
          <View style={styles.headerCopy}>
            <Text style={styles.eyebrow}>INBOX</Text>
            <Text style={styles.title}>Notifications</Text>
          </View>
        </View>

        <View style={styles.card}>
          <View style={styles.iconWrap}>
            <Bell size={22} color={colors.navy} strokeWidth={1.9} />
          </View>
          <Text style={styles.cardTitle}>You’re all caught up</Text>
          <Text style={styles.cardCopy}>
            Push notifications for approvals and account activity will appear on your device. A full in-app
            notification list can be added here next.
          </Text>
        </View>
      </ScrollView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safeArea: { flex: 1, backgroundColor: colors.background },
  centered: {
    flex: 1,
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: colors.background,
  },
  content: {
    width: '100%',
    maxWidth: 760,
    alignSelf: 'center',
    paddingHorizontal: 20,
    paddingTop: 18,
    paddingBottom: 32,
  },
  headerRow: { flexDirection: 'row', alignItems: 'center', gap: 12 },
  headerCopy: { flex: 1, minWidth: 0 },
  eyebrow: {
    color: colors.navy,
    fontSize: 11,
    fontWeight: '800',
    letterSpacing: 1.5,
  },
  title: { color: colors.ink, fontSize: 25, fontWeight: '800', marginTop: 4 },
  card: {
    marginTop: 24,
    backgroundColor: colors.surface,
    borderRadius: 18,
    borderWidth: 1,
    borderColor: colors.border,
    padding: 22,
    alignItems: 'center',
  },
  iconWrap: {
    width: 48,
    height: 48,
    borderRadius: 15,
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: colors.navySoft,
    marginBottom: 14,
  },
  cardTitle: { color: colors.ink, fontSize: 17, fontWeight: '800', textAlign: 'center' },
  cardCopy: {
    color: colors.muted,
    fontSize: 14,
    lineHeight: 20,
    marginTop: 8,
    textAlign: 'center',
  },
});
