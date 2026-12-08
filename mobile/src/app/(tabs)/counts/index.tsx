import { useCallback, useMemo, useState } from 'react';
import { useFocusEffect, useRouter, Redirect } from 'expo-router';
import {
  ActivityIndicator,
  FlatList,
  PanResponder,
  Pressable,
  RefreshControl,
  StyleSheet,
  Text,
  TextInput,
  useWindowDimensions,
  View,
} from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { Check, LogOut, Search, Warehouse } from 'lucide-react-native';
import { useAuth } from '../../../auth/AuthProvider';
import { FilterButton, Message, StatusPill } from '../../../components/CountUi';
import { getCounts } from '../../../api';
import type { CountSummary } from '../../../types';
import { colors } from '../../../theme';

type CountFilter = 'all' | 'ready' | 'in_progress';

export default function CountsScreen() {
  const router = useRouter();
  const { width } = useWindowDimensions();
  const compact = width < 380;
  const horizontalPadding = width >= 900 ? 32 : width >= 600 ? 24 : compact ? 12 : 20;
  const isWide = width >= 700;
  const { token, user, loading, message: sessionMessage, signOut } = useAuth();
  const [counts, setCounts] = useState<CountSummary[]>([]);
  const [filter, setFilter] = useState<CountFilter>('all');
  const [search, setSearch] = useState('');
  const [serverSearch, setServerSearch] = useState('');
  const [message, setMessage] = useState('');
  const [refreshing, setRefreshing] = useState(false);
  const [busy, setBusy] = useState(false);
  const [page, setPage] = useState(1);
  const [lastPage, setLastPage] = useState(1);
  const [total, setTotal] = useState(0);
  const tabSwipe = useMemo(
    () =>
      PanResponder.create({
        onMoveShouldSetPanResponder: (_, gesture) =>
          Math.abs(gesture.dx) > 12 &&
          Math.abs(gesture.dx) > Math.abs(gesture.dy) * 1.5,
        onPanResponderRelease: (_, gesture) => {
          if (gesture.dx < -80) router.push('/profile');
        },
      }),
    [router],
  );

  const refreshCounts = useCallback(async () => {
    if (!token) return;
    setRefreshing(true);
    setMessage('');
    try {
      const result = await getCounts(token, 1, serverSearch);
      setCounts(result.data);
      setPage(result.meta.current_page);
      setLastPage(result.meta.last_page);
      setTotal(result.meta.total);
    } catch (error) {
      setMessage(errorMessage(error));
    } finally {
      setRefreshing(false);
    }
  }, [serverSearch, token]);

  useFocusEffect(
    useCallback(() => {
      void refreshCounts();
    }, [refreshCounts]),
  );

  const visibleCounts = useMemo(() => {
    return counts.filter((count) => {
        return (
          filter === 'all' ||
        (filter === 'ready' && count.status === 'draft') ||
        (filter === 'in_progress' &&
            ['counting', 'recount', 'variance_review'].includes(count.status))
        );
    });
    }, [counts, filter]);

  const applySearch = async () => {
    if (!token) return;
    const term = search.trim();
    setBusy(true);
    setMessage('');
    try {
      const result = await getCounts(token, 1, term);
      setCounts(result.data);
      setPage(result.meta.current_page);
      setLastPage(result.meta.last_page);
      setTotal(result.meta.total);
      setServerSearch(term);
    } catch (error) {
      setMessage(errorMessage(error));
    } finally {
      setBusy(false);
    }
  };

  const loadMore = async () => {
    if (!token || page >= lastPage) return;
    setBusy(true);
    setMessage('');
    try {
      const result = await getCounts(token, page + 1, serverSearch);
      setCounts((current) => [...current, ...result.data]);
      setPage(result.meta.current_page);
      setLastPage(result.meta.last_page);
      setTotal(result.meta.total);
    } catch (error) {
      setMessage(errorMessage(error));
    } finally {
      setBusy(false);
    }
  };

  const handleSignOut = async () => {
    await signOut();
    router.replace('/login');
  };

  if (loading) {
    return (
      <View style={styles.centered}>
        <ActivityIndicator size="large" color={colors.navy} />
        <Text style={styles.loadingText}>Loading stock counts…</Text>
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
        <View style={styles.listHeader}>
          <View>
            <Text style={styles.eyebrow}>PIMS</Text>
            <Text style={styles.greeting}>
              Good day{user ? `, ${user.name.split(' ')[0]}` : ''}
            </Text>
            <Text style={styles.headerSubtitle}>
              Let’s get your procurement and inventory in control.
            </Text>
          </View>
          <Pressable
            accessibilityRole="button"
            accessibilityLabel="Sign out"
            onPress={() => void handleSignOut()}
            style={styles.avatar}
          >
            <LogOut size={20} color={colors.red} strokeWidth={2.2} />
          </Pressable>
        </View>

        <View style={styles.summaryCard}>
          <View style={styles.summaryIcon}>
            <Warehouse size={21} color="#FFFFFF" strokeWidth={2} />
          </View>
          <View style={styles.summaryCopy}>
            <Text style={styles.summaryTitle}>Stock count workspace</Text>
            <Text style={styles.summarySubtitle}>
              Scheduled counts at your warehouses
            </Text>
          </View>
          <Text style={styles.summaryTotal}>{total}</Text>
        </View>

        <View style={styles.searchRow}>
          <TextInput
            placeholder="Search count or warehouse"
            placeholderTextColor={colors.muted}
            value={search}
            onChangeText={setSearch}
            onSubmitEditing={() => void applySearch()}
            returnKeyType="search"
            style={styles.searchInput}
          />
          <Pressable
            accessibilityRole="button"
            disabled={busy}
            onPress={() => void applySearch()}
            style={styles.searchButton}
          >
            <Search size={16} color="#FFFFFF" strokeWidth={2.2} />
            {width >= 380 ? (
              <Text style={styles.searchButtonText}>Search</Text>
            ) : null}
          </Pressable>
        </View>

        <View style={styles.filterRow}>
          <FilterButton
            label="All"
            active={filter === 'all'}
            onPress={() => setFilter('all')}
          />
          <FilterButton
            label="Ready"
            active={filter === 'ready'}
            onPress={() => setFilter('ready')}
          />
          <FilterButton
            label="In progress"
            active={filter === 'in_progress'}
            onPress={() => setFilter('in_progress')}
          />
        </View>

        {sessionMessage ? <Message text={sessionMessage} /> : null}
        {message ? <Message text={message} /> : null}
        <FlatList
          data={visibleCounts}
          key={isWide ? 'wide-grid' : 'single-column'}
          numColumns={isWide ? 2 : 1}
          columnWrapperStyle={isWide ? styles.cardRow : undefined}
          keyExtractor={(count) => String(count.id)}
          contentContainerStyle={styles.listContent}
          onEndReached={() => {
            if (page < lastPage && !busy) void loadMore();
          }}
          onEndReachedThreshold={0.35}
          refreshControl={
            <RefreshControl
              refreshing={refreshing}
              onRefresh={() => void refreshCounts()}
              tintColor={colors.navy}
            />
          }
          ListHeaderComponent={
            <View style={styles.listSectionHeading}>
              <Text style={styles.sectionTitle}>Your counts</Text>
              <Text style={styles.countsTotal}>{visibleCounts.length} shown</Text>
            </View>
          }
          renderItem={({ item: count }) => (
            <CountCard
              key={count.id}
              count={count}
              wide={isWide}
              onPress={() =>
                router.push({
                  pathname: '/counts/[id]',
                  params: { id: String(count.id) },
                })
              }
            />
          )}
          ListEmptyComponent={
            <View style={styles.emptyState}>
              <View style={styles.emptyIcon}>
                <Check size={23} color={colors.navy} strokeWidth={2.4} />
              </View>
              <Text style={styles.emptyTitle}>Nothing to count</Text>
              <Text style={styles.emptyCopy}>
                {serverSearch || filter !== 'all'
                  ? 'Try another search or filter.'
                  : 'Scheduled counts will appear here when they are assigned to your warehouses.'}
              </Text>
            </View>
          }
          ListFooterComponent={
            page < lastPage ? (
              <View style={styles.loadingMore}>
                <ActivityIndicator size="small" color={colors.navy} />
                <Text style={styles.loadMoreText}>Loading more counts…</Text>
              </View>
            ) : undefined
          }
        />
      </View>
    </SafeAreaView>
  );
}

function CountCard({
  count,
  onPress,
  wide,
}: {
  count: CountSummary;
  onPress: () => void;
  wide?: boolean;
}) {
  const progress =
    count.item_count === 0 ? 0 : count.counted_item_count / count.item_count;

  return (
    <Pressable
      accessibilityRole="button"
      onPress={onPress}
      style={({ pressed }) => [
        styles.countCard,
        wide && styles.wideCard,
        pressed && styles.pressed,
      ]}
    >
      <View style={styles.cardTop}>
        <Text style={styles.documentNumber}>{count.document_number}</Text>
        <StatusPill status={count.status} />
      </View>
      <Text style={styles.cardWarehouse}>{count.warehouse}</Text>
      <Text numberOfLines={1} style={styles.cardScope}>
        {count.scope_description || 'Full warehouse count'}
      </Text>
      <View style={styles.cardBottom}>
        <Text style={styles.cardItemCount}>
          {count.counted_item_count}/{count.item_count} items counted
        </Text>
        <Text style={styles.cardType}>
          {count.count_type.replace('_', ' ')}
        </Text>
      </View>
      <View style={styles.progressTrack}>
        <View
          style={[
            styles.progressFill,
            { width: `${Math.min(progress * 100, 100)}%` },
          ]}
        />
      </View>
      <Text style={styles.cardAction}>
        {count.can_start ? 'Start count  →' : 'Open count  →'}
      </Text>
    </Pressable>
  );
}

function errorMessage(error: unknown): string {
  return error instanceof Error
    ? error.message
    : 'Something went wrong. Please try again.';
}

const styles = StyleSheet.create({
  safeArea: { flex: 1, backgroundColor: colors.background },
  page: { flex: 1, width: '100%', maxWidth: 1100, alignSelf: 'center' },
  centered: {
    flex: 1,
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: colors.background,
  },
  loadingText: { marginTop: 12, color: colors.muted, fontSize: 14 },
  listHeader: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    paddingTop: 18,
    paddingBottom: 16,
  },
  eyebrow: { color: colors.navy, fontWeight: '800', fontSize: 11, letterSpacing: 1.5 },
  greeting: { color: colors.ink, fontSize: 26, fontWeight: '800', marginTop: 6 },
  headerSubtitle: { color: colors.muted, fontSize: 13, marginTop: 4 },
  avatar: {
    width: 43,
    height: 43,
    borderRadius: 15,
    backgroundColor: colors.navySoft,
    alignItems: 'center',
    justifyContent: 'center',
  },
  avatarText: { color: colors.navy, fontSize: 17, fontWeight: '800' },
  summaryCard: {
    minHeight: 82,
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: colors.navy,
    borderRadius: 16,
    paddingHorizontal: 14,
    marginBottom: 14,
  },
  summaryIcon: {
    width: 38,
    height: 38,
    backgroundColor: 'rgba(255,255,255,0.17)',
    borderRadius: 12,
    alignItems: 'center',
    justifyContent: 'center',
  },
  summaryIconText: { color: '#FFFFFF', fontSize: 20, fontWeight: '800' },
  summaryCopy: { flex: 1, marginLeft: 11 },
  summaryTitle: { color: '#FFFFFF', fontWeight: '800', fontSize: 14 },
  summarySubtitle: { color: '#d7e1ef', fontSize: 11, marginTop: 4 },
  summaryTotal: { color: '#FFFFFF', fontSize: 23, fontWeight: '800', paddingLeft: 8 },
  searchRow: { flexDirection: 'row', gap: 8 },
  searchInput: {
    flex: 1,
    height: 46,
    backgroundColor: colors.surface,
    borderRadius: 11,
    borderColor: colors.border,
    borderWidth: 1,
    paddingHorizontal: 13,
    fontSize: 13,
    color: colors.ink,
  },
  searchButton: {
    justifyContent: 'center',
    alignItems: 'center',
    flexDirection: 'row',
    gap: 6,
    paddingHorizontal: 14,
    borderRadius: 11,
    backgroundColor: colors.navy,
  },
  searchButtonText: { color: '#FFFFFF', fontSize: 12, fontWeight: '800' },
  filterRow: { flexDirection: 'row', gap: 8, marginTop: 12, marginBottom: 12 },
  listContent: { paddingBottom: 24 },
  listSectionHeading: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    marginTop: 4,
    marginBottom: 10,
  },
  sectionTitle: { color: colors.ink, fontWeight: '800', fontSize: 17 },
  countsTotal: { color: colors.muted, fontSize: 12 },
  countCard: {
    backgroundColor: colors.surface,
    borderRadius: 15,
    borderWidth: 1,
    borderColor: colors.border,
    padding: 15,
    marginBottom: 10,
  },
  cardRow: { gap: 10 },
  wideCard: { flex: 1, marginHorizontal: 0 },
  pressed: { opacity: 0.78 },
  cardTop: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  documentNumber: { color: colors.muted, fontWeight: '700', fontSize: 12, letterSpacing: 0.4 },
  cardWarehouse: { color: colors.ink, fontSize: 16, fontWeight: '800', marginTop: 12 },
  cardScope: { color: colors.muted, fontSize: 12, marginTop: 4 },
  cardBottom: { flexDirection: 'row', justifyContent: 'space-between', marginTop: 14 },
  cardItemCount: { color: colors.ink, fontSize: 11, fontWeight: '700' },
  cardType: { color: colors.muted, textTransform: 'capitalize', fontSize: 11 },
  progressTrack: { height: 4, backgroundColor: colors.navySoft, borderRadius: 8, marginTop: 10 },
  progressFill: { height: 4, backgroundColor: colors.navy, borderRadius: 8 },
  cardAction: { color: colors.navy, fontSize: 12, fontWeight: '800', marginTop: 12 },
  emptyState: {
    alignItems: 'center',
    paddingHorizontal: 26,
    paddingVertical: 40,
    backgroundColor: colors.surface,
    borderRadius: 16,
    borderWidth: 1,
    borderColor: colors.border,
    marginTop: 8,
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
  emptyIconText: { color: colors.navy, fontSize: 21, fontWeight: '800' },
  emptyTitle: { color: colors.ink, fontSize: 15, fontWeight: '800' },
  emptyCopy: { color: colors.muted, fontSize: 12, lineHeight: 18, textAlign: 'center', marginTop: 6 },
  loadingMore: {
    alignItems: 'center',
    justifyContent: 'center',
    flexDirection: 'row',
    gap: 8,
    paddingVertical: 14,
  },
  loadMoreText: { color: colors.navy, fontSize: 13, fontWeight: '800' },
});
