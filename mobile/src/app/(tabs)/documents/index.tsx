import { useCallback, useState } from 'react';
import { useFocusEffect, useRouter } from 'expo-router';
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
  ChevronRight,
  ClipboardList,
  PackageCheck,
  Truck,
  Undo2,
  type LucideIcon,
} from 'lucide-react-native';
import { useAuth } from '../../../auth/AuthProvider';
import { BackButton } from '../../../components/BackButton';
import { Message } from '../../../components/CountUi';
import { route } from '../../../components/DistributionUi';
import {
  getIssues,
  getRequisitions,
  getReturns,
  getTransfers,
} from '../../../api';
import { colors } from '../../../theme';

interface ModuleCard {
  key: string;
  title: string;
  description: string;
  href: string;
  icon: LucideIcon;
  load: (token: string) => Promise<{ meta: { total: number } }>;
}

const MODULES: ModuleCard[] = [
  {
    key: 'requisitions',
    title: 'Material requisitions',
    description: 'Raise requests, submit for approval and reserve stock.',
    href: '/documents/requisitions',
    icon: ClipboardList,
    load: (token) => getRequisitions(token),
  },
  {
    key: 'issues',
    title: 'Stock issues',
    description: 'Issue reserved stock, acknowledge receipts and reverse errors.',
    href: '/documents/issues',
    icon: PackageCheck,
    load: (token) => getIssues(token),
  },
  {
    key: 'transfers',
    title: 'Stock transfers',
    description: 'Dispatch stock between warehouses and reconcile receipts.',
    href: '/documents/transfers',
    icon: Truck,
    load: (token) => getTransfers(token),
  },
  {
    key: 'returns',
    title: 'Material returns',
    description: 'Return surplus or damaged material and manage assessments.',
    href: '/documents/returns',
    icon: Undo2,
    load: (token) => getReturns(token),
  },
];

export default function DocumentsHomeScreen() {
  const router = useRouter();
  const { width } = useWindowDimensions();
  const compact = width < 380;
  const horizontalPadding = width >= 900 ? 32 : width >= 600 ? 24 : compact ? 12 : 20;
  const { token, loading } = useAuth();
  const [totals, setTotals] = useState<Record<string, number | null>>({});
  const [message, setMessage] = useState('');
  const [refreshing, setRefreshing] = useState(false);

  const loadTotals = useCallback(async () => {
    if (!token) return;
    setRefreshing(true);
    setMessage('');
    try {
      const results = await Promise.allSettled(
        MODULES.map((module) => module.load(token)),
      );
      const next: Record<string, number | null> = {};
      results.forEach((result, index) => {
        const module = MODULES[index];
        next[module.key] =
          result.status === 'fulfilled' ? result.value.meta.total : null;
      });
      setTotals(next);
    } catch (error) {
      setMessage(errorMessage(error));
    } finally {
      setRefreshing(false);
    }
  }, [token]);

  useFocusEffect(
    useCallback(() => {
      void loadTotals();
    }, [loadTotals]),
  );

  if (loading) {
    return (
      <View style={styles.centered}>
        <ActivityIndicator size="large" color={colors.navy} />
        <Text style={styles.loadingText}>Loading documents…</Text>
      </View>
    );
  }

  if (!token) return null;

  return (
    <SafeAreaView style={styles.safeArea}>
      <ScrollView
        contentContainerStyle={[
          styles.page,
          { paddingHorizontal: horizontalPadding },
        ]}
      >
        <View style={styles.topBar}>
          <BackButton fallback="/(tabs)" />
        </View>
        <Text style={styles.eyebrow}>PIMS</Text>
        <Text style={styles.title}>Distributions</Text>
        <Text style={styles.subtitle}>
          Distribution workflows for your warehouses and departments.
        </Text>

        {message ? <Message text={message} /> : null}

        <View style={styles.sectionHeading}>
          <Text style={styles.sectionTitle}>Operations</Text>
          {refreshing ? (
            <ActivityIndicator size="small" color={colors.navy} />
          ) : (
            <Text style={styles.sectionHint}>Tap to open</Text>
          )}
        </View>

        {MODULES.map((module) => {
          const Icon = module.icon;
          const total = totals[module.key];

          return (
            <Pressable
              key={module.key}
              accessibilityRole="button"
              accessibilityLabel={module.title}
              onPress={() => router.push(route(module.href))}
              style={({ pressed }) => [
                styles.moduleCard,
                pressed && styles.pressed,
              ]}
            >
              <View style={styles.moduleIcon}>
                <Icon size={22} color={colors.navy} strokeWidth={2} />
              </View>
              <View style={styles.moduleCopy}>
                <Text style={styles.moduleTitle}>{module.title}</Text>
                <Text style={styles.moduleDescription}>
                  {module.description}
                </Text>
              </View>
              <View style={styles.moduleTrailing}>
                {total !== null && total !== undefined ? (
                  <View style={styles.countBadge}>
                    <Text style={styles.countBadgeText}>{total}</Text>
                  </View>
                ) : null}
                <ChevronRight size={18} color={colors.muted} strokeWidth={2} />
              </View>
            </Pressable>
          );
        })}

        <Text style={styles.footerNote}>
          Documents follow the same approval and stock controls as the web
          workspace.
        </Text>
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
  page: {
    paddingTop: 22,
    paddingBottom: 30,
    width: '100%',
    maxWidth: 1100,
    alignSelf: 'center',
  },
  centered: {
    flex: 1,
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: colors.background,
  },
  loadingText: { marginTop: 12, color: colors.muted, fontSize: 14 },
  topBar: { flexDirection: 'row', alignItems: 'center', marginBottom: 6 },
  eyebrow: {
    color: colors.navy,
    fontSize: 11,
    fontWeight: '800',
    letterSpacing: 1.5,
  },
  title: { color: colors.ink, fontSize: 28, fontWeight: '800', marginTop: 6 },
  subtitle: {
    color: colors.muted,
    fontSize: 13,
    lineHeight: 19,
    marginTop: 6,
  },
  sectionHeading: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    marginTop: 24,
    marginBottom: 10,
  },
  sectionTitle: { color: colors.ink, fontSize: 17, fontWeight: '800' },
  sectionHint: { color: colors.muted, fontSize: 12 },
  moduleCard: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 12,
    backgroundColor: colors.surface,
    borderWidth: 1,
    borderColor: colors.border,
    borderRadius: 16,
    padding: 15,
    marginBottom: 10,
  },
  pressed: { opacity: 0.78 },
  moduleIcon: {
    width: 44,
    height: 44,
    borderRadius: 14,
    backgroundColor: colors.navySoft,
    alignItems: 'center',
    justifyContent: 'center',
  },
  moduleCopy: { flex: 1 },
  moduleTitle: { color: colors.ink, fontSize: 15, fontWeight: '800' },
  moduleDescription: {
    color: colors.muted,
    fontSize: 12,
    lineHeight: 17,
    marginTop: 4,
  },
  moduleTrailing: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  countBadge: {
    minWidth: 26,
    height: 26,
    paddingHorizontal: 7,
    borderRadius: 13,
    backgroundColor: colors.navySoft,
    alignItems: 'center',
    justifyContent: 'center',
  },
  countBadgeText: { color: colors.navy, fontSize: 12, fontWeight: '800' },
  footerNote: {
    color: colors.muted,
    fontSize: 11,
    lineHeight: 17,
    marginTop: 18,
    textAlign: 'center',
  },
});