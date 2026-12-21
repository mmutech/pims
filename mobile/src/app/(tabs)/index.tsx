import { Redirect, useRouter } from 'expo-router';
import { route } from '../../components/DistributionUi';
import {
  ActivityIndicator,
  Pressable,
  ScrollView,
  StyleSheet,
  Text,
  useWindowDimensions,
  View,
} from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import {
  ArrowUpRight,
  Bell,
  ClipboardCheck,
  FileText,
  PackageCheck,
  PackagePlus,
} from 'lucide-react-native';
import { useAuth } from '../../auth/AuthProvider';
import { colors } from '../../theme';

export default function HomeScreen() {
  const router = useRouter();
  const { width } = useWindowDimensions();
  const { token, user, loading } = useAuth();

  if (loading) {
    return (
      <View style={styles.centered}>
        <ActivityIndicator size="large" color={colors.navy} />
        <Text style={styles.loadingText}>Loading your workspace…</Text>
      </View>
    );
  }

  if (!token) return <Redirect href="/login" />;

  const firstName = user?.name.trim().split(/\s+/)[0];
  const quickCardWidth = width >= 700 ? '31.5%' : '48.5%';

  return (
    <SafeAreaView style={styles.safeArea}>
      <View style={styles.header}>
        <View>
          <Text style={styles.eyebrow}>PIMS  /  WORKSPACE</Text>
          <Text style={styles.greeting}>
            Welcome{firstName ? `, ${firstName}` : ' back'}
          </Text>
          <Text style={styles.subtitle}>
            Your tools for managing daily operations.
          </Text>
        </View>
        <Pressable
          accessibilityRole="button"
          accessibilityLabel="Open notifications"
          onPress={() => router.push(route('/notifications'))}
          style={({ pressed }) => [styles.profileButton, pressed && styles.pressed]}
        >
          <Bell size={20} color={colors.navy} strokeWidth={2} />
        </Pressable>
      </View>
      <View style={styles.hero}>
        <View style={styles.heroTop}>
          <View style={styles.heroIcon}>
            <PackageCheck size={23} color="#FFFFFF" strokeWidth={2} />
          </View>
          <Text style={styles.heroEyebrow}>OPERATIONS HUB</Text>
        </View>
        <Text style={styles.heroTitle}>Everything you need, in one place.</Text>
        <Text style={styles.heroCopy}>
          Keep approvals, operations, and your account close at hand.
        </Text>
      </View>
      <ScrollView contentContainerStyle={styles.content}>
        <View style={styles.sectionHeading}>
          <Text style={styles.sectionTitle}>Quick access</Text>
          <Text style={styles.sectionCaption}>Jump back into your work</Text>
        </View>
        <View style={styles.quickAccess}>
          <Pressable
            accessibilityRole="button"
            accessibilityLabel="Open documents"
            onPress={() => router.push('/documents')}
            style={({ pressed }) => [
              styles.quickCard,
              { width: quickCardWidth },
              pressed && styles.pressed,
            ]}
          >
            <View style={styles.quickCardTop}>
              <View style={[styles.quickIcon, styles.documentIcon]}>
                <FileText size={20} color={colors.green} strokeWidth={2} />
              </View>
              <ArrowUpRight size={17} color={colors.green} />
            </View>
            <Text style={styles.quickTitle}>Distribution</Text>
            <Text style={styles.quickCopy}>Requests and movements</Text>
          </Pressable>
          <Pressable
            accessibilityRole="button"
            accessibilityLabel="Open receiving"
            onPress={() => router.push(route('/receiving'))}
            style={({ pressed }) => [
              styles.quickCard,
              { width: quickCardWidth },
              pressed && styles.pressed,
            ]}
          >
            <View style={styles.quickCardTop}>
              <View style={[styles.quickIcon, styles.receivingIcon]}>
                <PackagePlus size={20} color={colors.navy} strokeWidth={2} />
              </View>
              <ArrowUpRight size={17} color={colors.navy} />
            </View>
            <Text style={styles.quickTitle}>Receiving</Text>
            <Text style={styles.quickCopy}>Deliveries and returns</Text>
          </Pressable>
          <Pressable
            accessibilityRole="button"
            accessibilityLabel="Open approvals"
            onPress={() => router.push('/approvals')}
            style={({ pressed }) => [
              styles.quickCard,
              { width: quickCardWidth },
              pressed && styles.pressed,
            ]}
          >
            <View style={styles.quickCardTop}>
              <View style={[styles.quickIcon, styles.approvalIcon]}>
                <ClipboardCheck size={20} color={colors.green} strokeWidth={2} />
              </View>
              <ArrowUpRight size={17} color={colors.green} />
            </View>
            <Text style={styles.quickTitle}>Approvals</Text>
            <Text style={styles.quickCopy}>Review pending decisions</Text>
          </Pressable>
          <Pressable
            accessibilityRole="button"
            accessibilityLabel="Open stock counts"
            onPress={() => router.push('/counts')}
            style={({ pressed }) => [
              styles.quickCard,
              { width: quickCardWidth },
              pressed && styles.pressed,
            ]}
          >
            <View style={styles.quickCardTop}>
              <View style={[styles.quickIcon, styles.stockIcon]}>
                <PackageCheck size={20} color={colors.navy} strokeWidth={2} />
              </View>
              <ArrowUpRight size={17} color={colors.navy} />
            </View>
            <Text style={styles.quickTitle}>Stock count</Text>
            <Text style={styles.quickCopy}>Assigned physical counts</Text>
          </Pressable>
        </View>
      </ScrollView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safeArea: { flex: 1, backgroundColor: colors.background },
  content: {
    width: '100%',
    maxWidth: 760,
    alignSelf: 'center',
    paddingHorizontal: 10,
    paddingTop: 20,
    paddingBottom: 32,
  },
  centered: {
    flex: 1,
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: colors.background,
  },
  loadingText: { marginTop: 12, color: colors.muted, fontSize: 14 },
  header: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    marginBottom: 24,
    paddingHorizontal: 10,
    paddingTop: 20,
  },
  eyebrow: {
    color: colors.navy,
    fontSize: 10,
    fontWeight: '800',
    letterSpacing: 1.4,
  },
  greeting: { color: colors.ink, fontSize: 20, fontWeight: '800', marginTop: 7 },
  subtitle: { color: colors.muted, fontSize: 11, marginTop: 5 },
  profileButton: {
    width: 44,
    height: 44,
    borderRadius: 16,
    backgroundColor: colors.navySoft,
    alignItems: 'center',
    justifyContent: 'center',
  },
  hero: {
    overflow: 'hidden',
    borderRadius: 22,
    backgroundColor: colors.navy,
    paddingHorizontal: 21,
    paddingVertical: 16,
    marginBottom: 20,
    marginHorizontal: 10,
  },
  heroTop: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  heroIcon: {
    width: 30,
    height: 30,
    borderRadius: 10,
    backgroundColor: 'rgba(255,255,255,0.16)',
    alignItems: 'center',
    justifyContent: 'center',
  },
  heroEyebrow: {
    color: '#c8d6e5',
    fontSize: 10,
    fontWeight: '800',
    letterSpacing: 1.3,
  },
  heroTitle: {
    maxWidth: 220,
    color: '#FFFFFF',
    fontSize: 16,
    lineHeight: 20,
    fontWeight: '800',
    marginTop: 10,
  },
  heroCopy: {
    maxWidth: 320,
    color: '#d7e1ef',
    fontSize: 11,
    lineHeight: 14,
    marginTop: 8,
  },
  sectionHeading: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    marginBottom: 14,
  },
  sectionTitle: { color: colors.ink, fontSize: 18, fontWeight: '800' },
  sectionCaption: { color: colors.muted, fontSize: 11 },
  quickAccess: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    justifyContent: 'space-between',
    rowGap: 12,
  },
  quickCard: {
    minHeight: 136,
    backgroundColor: colors.surface,
    borderWidth: 1,
    borderColor: colors.border,
    borderRadius: 18,
    padding: 14,
  },
  quickCardTop: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'flex-start',
    marginBottom: 13,
  },
  quickIcon: {
    width: 30,
    height: 30,
    borderRadius: 10,
    alignItems: 'center',
    justifyContent: 'center',
  },
  stockIcon: { backgroundColor: colors.navySoft },
  receivingIcon: { backgroundColor: colors.navySoft },
  approvalIcon: { backgroundColor: colors.greenSoft },
  documentIcon: { backgroundColor: colors.greenSoft },
  quickTitle: { color: colors.ink, fontSize: 14, fontWeight: '800' },
  quickCopy: { color: colors.muted, fontSize: 11, lineHeight: 15, marginTop: 5 },
  pressed: { opacity: 0.75 },
});
