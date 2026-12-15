import { useCallback, useState } from 'react';
import { Redirect, useFocusEffect, useRouter } from 'expo-router';
import {
  ActivityIndicator,
  FlatList,
  Pressable,
  RefreshControl,
  StyleSheet,
  Text,
  TextInput,
  useWindowDimensions,
  View,
} from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { AlertCircle, Search } from 'lucide-react-native';
import { useAuth } from '../../../auth/AuthProvider';
import { BackButton } from '../../../components/BackButton';
import { Message, StatusPill } from '../../../components/CountUi';
import { getApprovals } from '../../../api';
import type { ApprovalSummary } from '../../../types';
import { colors } from '../../../theme';

export default function ApprovalsScreen() {
  const router = useRouter();
  const { width } = useWindowDimensions();
  const isWide = width >= 720;
  const horizontalPadding = width >= 900 ? 30 : width >= 600 ? 24 : 16;
  const { token, loading: authLoading } = useAuth();
  const [approvals, setApprovals] = useState<ApprovalSummary[]>([]);
  const [search, setSearch] = useState('');
  const [serverSearch, setServerSearch] = useState('');
  const [message, setMessage] = useState('');
  const [initialLoading, setInitialLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [busy, setBusy] = useState(false);
  const [page, setPage] = useState(1);
  const [lastPage, setLastPage] = useState(1);
  const [total, setTotal] = useState(0);

  const refreshApprovals = useCallback(async () => {
    if (!token) return;
    setRefreshing(true);
    setMessage('');
    try {
      const result = await getApprovals(token, 1, serverSearch);
      setApprovals(result.data);
      setPage(result.meta.current_page);
      setLastPage(result.meta.last_page);
      setTotal(result.meta.total);
    } catch (error) {
      setMessage(errorMessage(error));
    } finally {
      setRefreshing(false);
      setInitialLoading(false);
    }
  }, [serverSearch, token]);

  useFocusEffect(
    useCallback(() => {
      if (!authLoading) void refreshApprovals();
    }, [authLoading, refreshApprovals]),
  );

  const applySearch = async () => {
    if (!token) return;
    const term = search.trim();
    setBusy(true);
    setMessage('');
    try {
      const result = await getApprovals(token, 1, term);
      setApprovals(result.data);
      setPage(result.meta.current_page);
      setLastPage(result.meta.last_page);
      setTotal(result.meta.total);
      setServerSearch(term);
    } catch (error) {
      setMessage(errorMessage(error));
    } finally {
      setBusy(false);
      setInitialLoading(false);
    }
  };

  const loadMore = async () => {
    if (!token || page >= lastPage || busy) return;
    setBusy(true);
    setMessage('');
    try {
      const result = await getApprovals(token, page + 1, serverSearch);
      setApprovals((current) => [...current, ...result.data]);
      setPage(result.meta.current_page);
      setLastPage(result.meta.last_page);
      setTotal(result.meta.total);
    } catch (error) {
      setMessage(errorMessage(error));
    } finally {
      setBusy(false);
    }
  };

  if (authLoading) {
    return (
      <View style={styles.centered}>
        <ActivityIndicator size="large" color={colors.navy} />
        <Text style={styles.loadingText}>Loading approvals…</Text>
      </View>
    );
  }

  if (!token) return <Redirect href="/login" />;

  if (initialLoading && !message) {
    return (
      <View style={styles.centered}>
        <ActivityIndicator size="large" color={colors.navy} />
        <Text style={styles.loadingText}>Loading approvals…</Text>
      </View>
    );
  }

  return (
    <SafeAreaView style={styles.safeArea}>
      <FlatList
        data={approvals}
        key={isWide ? 'approval-grid' : 'approval-list'}
        keyExtractor={(item) => String(item.id)}
        numColumns={isWide ? 2 : 1}
        columnWrapperStyle={isWide ? styles.cardRow : undefined}
        contentContainerStyle={[
          styles.content,
          { paddingHorizontal: horizontalPadding },
        ]}
        refreshControl={
          <RefreshControl
            refreshing={refreshing}
            onRefresh={() => void refreshApprovals()}
            tintColor={colors.navy}
          />
        }
        onEndReached={() => {
          if (page < lastPage && !busy) void loadMore();
        }}
        onEndReachedThreshold={0.4}
        ListHeaderComponent={
          <View>
            <View style={styles.topBar}>
              <BackButton fallback="/(tabs)" />
            </View>
            <Text style={styles.eyebrow}>WORKFLOW</Text>
            <Text style={styles.title}>Approvals</Text>
            <Text style={styles.subtitle}>
              Review documents waiting for your decision.
            </Text>

            <View style={styles.summaryCard}>
              <View style={styles.summaryIcon}>
                <AlertCircle size={20} color={colors.navy} strokeWidth={2} />
              </View>
              <View style={styles.summaryCopy}>
                <Text style={styles.summaryValue}>{total}</Text>
                <Text style={styles.summaryLabel}>Awaiting your decision</Text>
              </View>
            </View>

            <View style={styles.searchRow}>
              <TextInput
                accessibilityLabel="Search approvals"
                placeholder="Search document or requester"
                placeholderTextColor={colors.muted}
                value={search}
                onChangeText={setSearch}
                onSubmitEditing={() => void applySearch()}
                returnKeyType="search"
                style={styles.searchInput}
              />
              <Pressable
                accessibilityRole="button"
                accessibilityLabel="Apply search"
                accessibilityState={{ disabled: busy, busy }}
                disabled={busy}
                onPress={() => void applySearch()}
                style={({ pressed }) => [
                  styles.searchButton,
                  pressed && styles.pressed,
                  busy && styles.disabled,
                ]}
              >
                {busy ? (
                  <ActivityIndicator size="small" color="#FFFFFF" />
                ) : (
                  <Search size={18} color="#FFFFFF" strokeWidth={2.2} />
                )}
              </Pressable>
            </View>

            {message ? <Message text={message} /> : null}
            <View style={styles.sectionHeading}>
              <Text style={styles.sectionTitle}>Your queue</Text>
              <Text style={styles.sectionMeta}>{approvals.length} shown</Text>
            </View>
          </View>
        }
        renderItem={({ item }) => (
          <ApprovalCard
            approval={item}
            wide={isWide}
            onPress={() =>
              router.push({
                pathname: '/approvals/[id]',
                params: { id: String(item.id) },
              })
            }
          />
        )}
        ListEmptyComponent={
          <View style={styles.emptyState}>
            <View style={styles.emptyIcon}>
              <AlertCircle size={22} color={colors.navy} strokeWidth={2} />
            </View>
            <Text style={styles.emptyTitle}>
              {serverSearch ? 'No matching approvals' : 'You’re all caught up'}
            </Text>
            <Text style={styles.emptyCopy}>
              {serverSearch
                ? 'Try another document number or requester.'
                : 'Documents that need your decision will show up here.'}
            </Text>
          </View>
        }
        ListFooterComponent={
          page < lastPage ? (
            <View style={styles.loadingMore}>
              <ActivityIndicator size="small" color={colors.navy} />
              <Text style={styles.loadingMoreText}>Loading more approvals…</Text>
            </View>
          ) : undefined
        }
      />
    </SafeAreaView>
  );
}

function ApprovalCard({
  approval,
  onPress,
  wide,
}: {
  approval: ApprovalSummary;
  onPress: () => void;
  wide: boolean;
}) {
  const stage = approval.stage;
  const amount = approval.amount
    ? `${approval.amount}${approval.currency ? ` ${approval.currency}` : ''}`
    : null;

  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={`Review ${approval.document_number}`}
      onPress={onPress}
      style={({ pressed }) => [
        styles.approvalCard,
        wide && styles.wideCard,
        pressed && styles.pressed,
      ]}
    >
      <View style={styles.cardTop}>
        <View style={styles.documentInfo}>
          <Text style={styles.documentType} numberOfLines={1}>
            {formatLabel(approval.document_type)}
          </Text>
          <Text style={styles.documentNumber}>{approval.document_number}</Text>
        </View>
        <StatusPill status={approval.status} />
      </View>
      <View style={styles.cardDivider} />
      <View style={styles.metadataRow}>
        <Text style={styles.metadataLabel}>Requester</Text>
        <Text style={styles.metadataValue} numberOfLines={1}>
          {approval.requester?.name ?? 'Unknown'}
        </Text>
      </View>
      <View style={styles.metadataRow}>
        <Text style={styles.metadataLabel}>Current stage</Text>
        <Text style={styles.metadataValue} numberOfLines={1}>
          {stage?.name ?? 'No active stage'}
        </Text>
      </View>
      {amount ? (
        <View style={styles.metadataRow}>
          <Text style={styles.metadataLabel}>Amount</Text>
          <Text style={styles.metadataValue}>{amount}</Text>
        </View>
      ) : null}
      <View style={styles.cardFooter}>
        <Text style={stage?.is_overdue ? styles.overdueText : styles.requestedText}>
          {stage?.is_overdue
            ? 'Overdue'
            : `Requested ${relativeDate(approval.requested_at)}`}
        </Text>
        <Text style={styles.reviewAction}>Review  →</Text>
      </View>
    </Pressable>
  );
}

function formatLabel(value: string): string {
  return value
    .replaceAll('_', ' ')
    .replace(/\b\w/g, (letter) => letter.toUpperCase());
}

function relativeDate(value: string | null): string {
  if (!value) return 'date unavailable';
  const time = new Date(value).getTime();
  if (Number.isNaN(time)) return 'date unavailable';
  const days = Math.floor((Date.now() - time) / 86_400_000);
  if (days <= 0) return 'today';
  if (days === 1) return '1 day ago';
  return `${days} days ago`;
}

function errorMessage(error: unknown): string {
  return error instanceof Error
    ? error.message
    : 'Something went wrong. Please try again.';
}

const styles = StyleSheet.create({
  safeArea: { flex: 1, backgroundColor: colors.background },
  content: {
    width: '100%',
    maxWidth: 1100,
    alignSelf: 'center',
    paddingTop: 20,
    paddingBottom: 28,
    flexGrow: 1,
  },
  centered: {
    flex: 1,
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: colors.background,
  },
  loadingText: { marginTop: 12, color: colors.muted, fontSize: 14 },
  topBar: { marginBottom: 8 },
  eyebrow: { color: colors.navy, fontSize: 10, fontWeight: '800', letterSpacing: 1.4 },
  title: { color: colors.ink, fontSize: 28, fontWeight: '800', marginTop: 6 },
  subtitle: { color: colors.muted, fontSize: 13, lineHeight: 18, marginTop: 5 },
  summaryCard: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: colors.navySoft,
    borderRadius: 16,
    padding: 14,
    marginTop: 18,
  },
  summaryIcon: {
    width: 40,
    height: 40,
    borderRadius: 13,
    backgroundColor: '#FFFFFF',
    alignItems: 'center',
    justifyContent: 'center',
    marginRight: 12,
  },
  summaryCopy: { flex: 1 },
  summaryValue: { color: colors.ink, fontSize: 19, fontWeight: '800' },
  summaryLabel: { color: colors.muted, fontSize: 11, marginTop: 2 },
  searchRow: { flexDirection: 'row', gap: 8, marginTop: 14 },
  searchInput: {
    flex: 1,
    height: 46,
    backgroundColor: colors.surface,
    borderRadius: 12,
    borderColor: colors.border,
    borderWidth: 1,
    paddingHorizontal: 13,
    fontSize: 13,
    color: colors.ink,
  },
  searchButton: {
    width: 48,
    height: 46,
    alignItems: 'center',
    justifyContent: 'center',
    borderRadius: 12,
    backgroundColor: colors.navy,
  },
  disabled: { opacity: 0.6 },
  sectionHeading: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    marginTop: 23,
    marginBottom: 10,
  },
  sectionTitle: { color: colors.ink, fontWeight: '800', fontSize: 17 },
  sectionMeta: { color: colors.muted, fontSize: 11 },
  cardRow: { gap: 12 },
  approvalCard: {
    backgroundColor: colors.surface,
    borderRadius: 16,
    borderWidth: 1,
    borderColor: colors.border,
    padding: 15,
    marginBottom: 10,
  },
  wideCard: { flex: 1 },
  pressed: { opacity: 0.76 },
  cardTop: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    justifyContent: 'space-between',
    gap: 8,
  },
  documentInfo: { flex: 1 },
  documentType: { color: colors.ink, fontSize: 14, fontWeight: '800' },
  documentNumber: { color: colors.muted, fontSize: 11, marginTop: 4 },
  cardDivider: { height: 1, backgroundColor: colors.border, marginVertical: 12 },
  metadataRow: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    marginBottom: 8,
    gap: 12,
  },
  metadataLabel: { color: colors.muted, fontSize: 11 },
  metadataValue: {
    flex: 1,
    color: colors.ink,
    fontSize: 11,
    fontWeight: '700',
    textAlign: 'right',
  },
  cardFooter: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    borderTopWidth: 1,
    borderTopColor: colors.border,
    paddingTop: 11,
    marginTop: 3,
  },
  requestedText: { color: colors.muted, fontSize: 10 },
  overdueText: { color: colors.red, fontSize: 10, fontWeight: '800' },
  reviewAction: { color: colors.navy, fontSize: 11, fontWeight: '800' },
  emptyState: {
    alignItems: 'center',
    backgroundColor: colors.surface,
    borderRadius: 16,
    borderWidth: 1,
    borderColor: colors.border,
    paddingHorizontal: 22,
    paddingVertical: 30,
    marginTop: 4,
  },
  emptyIcon: {
    width: 44,
    height: 44,
    borderRadius: 15,
    backgroundColor: colors.navySoft,
    alignItems: 'center',
    justifyContent: 'center',
    marginBottom: 12,
  },
  emptyTitle: { color: colors.ink, fontSize: 15, fontWeight: '800' },
  emptyCopy: {
    maxWidth: 260,
    color: colors.muted,
    fontSize: 12,
    lineHeight: 18,
    textAlign: 'center',
    marginTop: 6,
  },
  loadingMore: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 8,
    paddingVertical: 14,
  },
  loadingMoreText: { color: colors.navy, fontSize: 12, fontWeight: '700' },
});
