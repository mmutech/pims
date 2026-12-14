import { useCallback, useMemo, useRef, useState } from 'react';
import { useFocusEffect, useLocalSearchParams, useRouter } from 'expo-router';
import {
  ActivityIndicator,
  Alert,
  FlatList,
  KeyboardAvoidingView,
  Platform,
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
import { ChevronLeft, LogOut, Search } from 'lucide-react-native';
import { useAuth } from '../../../auth/AuthProvider';
import { CountLine, Message, PrimaryButton, StatusPill } from '../../../components/CountUi';
import { getCount, recordEntries, startCount } from '../../../api';
import type { CountEntry, CountItem, StockCount } from '../../../types';
import { colors } from '../../../theme';

export default function CountDetailScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const { width } = useWindowDimensions();
  const horizontalPadding = width >= 900 ? 32 : width >= 600 ? 24 : 12;
  const router = useRouter();
  const { token, loading: authLoading, signOut } = useAuth();
  const countId = Number(id);
  const isValidCountId = Number.isInteger(countId) && countId > 0;
  const [count, setCount] = useState<StockCount | null>(null);
  const [quantities, setQuantities] = useState<Record<number, string>>({});
  const [itemsById, setItemsById] = useState<Record<number, CountItem>>({});
  const [itemSearch, setItemSearch] = useState('');
  const [appliedItemSearch, setAppliedItemSearch] = useState('');
  const itemSearchRef = useRef('');
  const [message, setMessage] = useState(
    isValidCountId ? '' : 'This stock count link is invalid.',
  );
  const [loading, setLoading] = useState(isValidCountId);
  const [busy, setBusy] = useState(false);
  const [refreshing, setRefreshing] = useState(false);
  const listRef = useRef<FlatList<CountItem> | null>(null);
  const canEdit = count?.can_count ?? false;

  const detailSwipe = useMemo(
    () =>
      PanResponder.create({
        onMoveShouldSetPanResponder: (_, gesture) =>
          Math.abs(gesture.dx) > 12 &&
          Math.abs(gesture.dx) > Math.abs(gesture.dy) * 1.5,
        onPanResponderRelease: (_, gesture) => {
          if (gesture.dx > 80) router.back();
        },
      }),
    [router],
  );

  const loadCount = useCallback(async (search = itemSearchRef.current) => {
    if (!token || !isValidCountId) return false;
    try {
      const result = await getCount(token, countId, 1, search);
      setCount(result);
      setItemsById((current) => ({
        ...current,
        ...Object.fromEntries(result.items.map((item) => [item.id, item])),
      }));
      setQuantities((current) => ({
        ...current,
        ...Object.fromEntries(
          result.items.map((item) => [
            item.id,
            current[item.id] ?? item.counted_quantity ?? '',
          ]),
        ),
      }));
      setMessage('');
      return true;
    } catch (error) {
      setMessage(errorMessage(error));
      return false;
    } finally {
      setLoading(false);
    }
  }, [countId, isValidCountId, token]);

  useFocusEffect(
    useCallback(() => {
      if (!authLoading) void loadCount();
    }, [authLoading, loadCount]),
  );

  const handleSignOut = async () => {
    await signOut();
    router.replace('/login');
  };

  const beginCount = () => {
    if (!token || !count) return;
    Alert.alert(
      'Start this count?',
      'Starting captures the current stock snapshot and opens the count for physical entry.',
      [
        { text: 'Not now', style: 'cancel' },
        {
          text: 'Start count',
          onPress: () => {
            void (async () => {
              setBusy(true);
              setMessage('');
              try {
                const started = await startCount(token, count.id);
                setCount(started);
                setItemsById((current) => ({
                  ...current,
                  ...Object.fromEntries(started.items.map((item) => [item.id, item])),
                }));
                setQuantities((current) => ({
                  ...current,
                  ...Object.fromEntries(
                    started.items.map((item) => [
                      item.id,
                      item.counted_quantity ?? '',
                    ]),
                  ),
                }));
              } catch (error) {
                setMessage(errorMessage(error));
              } finally {
                setBusy(false);
              }
            })();
          },
        },
      ],
    );
  };

  const saveCounts = async () => {
    if (!token || !count) return;

    const entries: CountEntry[] = Object.values(itemsById)
      .filter((item) => quantities[item.id] !== (item.counted_quantity ?? ''))
      .filter((item) => quantities[item.id]?.trim() !== '')
      .map((item) => ({
        stock_count_item_id: item.id,
        counted_quantity: quantities[item.id].trim(),
        notes: item.notes ?? undefined,
      }));

    if (entries.length === 0) {
      setMessage('Enter a physical quantity before saving.');
      return;
    }

    setBusy(true);
    setMessage('');
    try {
      const updated = await recordEntries(
        token,
        count.id,
        entries,
        itemSearchRef.current,
      );
      const returnedItems = new Map(updated.items.map((item) => [item.id, item]));
      const submittedEntries = new Map(
        entries.map((entry) => [entry.stock_count_item_id, entry]),
      );
      setCount((current) =>
        current
          ? {
              ...updated,
              items_meta: current.items_meta,
              items: current.items.map((item) => {
                const returned = returnedItems.get(item.id);
                if (returned) return returned;

                const submitted = submittedEntries.get(item.id);
                return submitted
                  ? { ...item, counted_quantity: submitted.counted_quantity }
                  : item;
              }),
            }
          : updated,
      );
      setQuantities((current) => ({
        ...current,
        ...Object.fromEntries(
          entries.map((entry) => [
            entry.stock_count_item_id,
            entry.counted_quantity,
          ]),
        ),
      }));
      setItemsById((current) =>
        Object.fromEntries(
          Object.entries(current).map(([id, item]) => [
            id,
            submittedEntries.has(item.id)
              ? {
                  ...item,
                  counted_quantity:
                    submittedEntries.get(item.id)?.counted_quantity ??
                    item.counted_quantity,
                }
              : item,
          ]),
        ),
      );
      itemSearchRef.current = '';
      setItemSearch('');
      setAppliedItemSearch('');
      const refreshed = await loadCount('');
      listRef.current?.scrollToOffset({ offset: 0, animated: true });
      if (refreshed) {
        setMessage('Physical quantities saved.');
      } else {
        setMessage((current) =>
          `Physical quantities saved, but the list could not refresh. ${current}`,
        );
      }
    } catch (error) {
      setMessage(errorMessage(error));
    } finally {
      setBusy(false);
    }
  };

  const loadMoreItems = async () => {
    if (!token || !count) return;
    const nextPage = count.items_meta.current_page + 1;
    if (nextPage > count.items_meta.last_page) return;

    setBusy(true);
    setMessage('');
    try {
      const result = await getCount(
        token,
        count.id,
        nextPage,
        itemSearchRef.current,
      );
      setCount((current) =>
        current
          ? { ...result, items: [...current.items, ...result.items] }
          : result,
      );
      setItemsById((current) => ({
        ...current,
        ...Object.fromEntries(result.items.map((item) => [item.id, item])),
      }));
      setQuantities((current) => ({
        ...current,
        ...Object.fromEntries(
          result.items.map((item) => [
            item.id,
            current[item.id] ?? item.counted_quantity ?? '',
          ]),
        ),
      }));
    } catch (error) {
      setMessage(errorMessage(error));
    } finally {
      setBusy(false);
    }
  };

  const searchItems = async () => {
    if (!token || !count || busy) return;
    const term = itemSearch.trim();
    setItemSearch(term);
    setBusy(true);
    setMessage('');
    try {
      const result = await getCount(token, count.id, 1, term);
      itemSearchRef.current = term;
      setAppliedItemSearch(term);
      setCount(result);
      setItemsById((current) => ({
        ...current,
        ...Object.fromEntries(result.items.map((item) => [item.id, item])),
      }));
      setQuantities((current) => ({
        ...current,
        ...Object.fromEntries(
          result.items.map((item) => [
            item.id,
            current[item.id] ?? item.counted_quantity ?? '',
          ]),
        ),
      }));
    } catch (error) {
      setMessage(errorMessage(error));
    } finally {
      setBusy(false);
    }
  };

  const refreshCount = async () => {
    setRefreshing(true);
    setMessage('');
    try {
      await loadCount();
    } finally {
      setRefreshing(false);
    }
  };

  if (authLoading) {
    return (
      <View style={styles.centered}>
        <ActivityIndicator size="large" color={colors.navy} />
        <Text style={styles.loadingText}>Loading count details…</Text>
      </View>
    );
  }

  if (!token) return null;
  if (loading) {
    return (
      <View style={styles.centered}>
        <ActivityIndicator size="large" color={colors.navy} />
        <Text style={styles.loadingText}>Loading count details…</Text>
      </View>
    );
  }

  const hasChanges = Object.values(itemsById).some(
    (item) => quantities[item.id] !== (item.counted_quantity ?? ''),
  );
  const canStart = count?.can_start === true && count.started_at === null;

  return (
    <SafeAreaView style={styles.safeArea}>
      <View
        style={[styles.page, { paddingHorizontal: horizontalPadding }]}
        {...detailSwipe.panHandlers}
      >
        <View style={styles.topBar}>
          <Pressable
            accessibilityRole="button"
            accessibilityLabel="Back to stock counts"
            onPress={() => router.back()}
            style={styles.backButton}
          >
            <ChevronLeft size={30} color={colors.ink} strokeWidth={2} />
          </Pressable>
          <Text style={styles.topBarTitle}>Count details</Text>
          {/* <Pressable onPress={() => void handleSignOut()} style={styles.signOutButton}>
            <LogOut size={20} color={colors.muted} strokeWidth={2} />
          </Pressable> */}
        </View>

        <KeyboardAvoidingView
          style={styles.keyboardArea}
          behavior={Platform.OS === 'ios' ? 'padding' : undefined}
        >
          <FlatList
            ref={listRef}
            data={count?.items ?? []}
            keyExtractor={(item) => String(item.id)}
            contentContainerStyle={[
              styles.detailContent,
              { width: '100%', maxWidth: 720, alignSelf: 'center' },
            ]}
            keyboardShouldPersistTaps="handled"
            onEndReached={() => {
              if (
                count &&
                !busy &&
                count.items_meta.current_page < count.items_meta.last_page
              ) {
                void loadMoreItems();
              }
            }}
            onEndReachedThreshold={0.35}
            refreshControl={
              <RefreshControl
                refreshing={refreshing}
                onRefresh={() => void refreshCount()}
                tintColor={colors.navy}
              />
            }
            ListHeaderComponent={
              count ? (
                <>
                  <View style={styles.detailHeading}>
                  <StatusPill status={count.status} />
                  <Text style={styles.documentNumber}>{count.document_number}</Text>
                  <Text style={styles.detailTitle}>{count.warehouse}</Text>
                  <Text style={styles.detailSubtitle}>
                    {count.scope_description || 'Full warehouse count'}
                  </Text>
                  <View style={styles.detailMeta}>
                    <Text style={styles.metaText}>
                      {count.count_type.replace('_', ' ')} count
                    </Text>
                    <Text style={styles.metaDivider}>·</Text>
                    <Text style={styles.metaText}>
                      {count.counted_item_count} of {count.item_count} counted
                    </Text>
                  </View>
                  </View>

                  {message ? (
                    <Message
                      text={message}
                      tone={message === 'Physical quantities saved.' ? 'success' : 'error'}
                    />
                  ) : null}

                  {canStart ? (
                    <View style={styles.startPanel}>
                      <Text style={styles.startPanelTitle}>Ready when you are</Text>
                      <Text style={styles.startPanelCopy}>
                        Starting snapshots the stock in scope. You can then enter
                        what you find on the floor.
                      </Text>
                      <PrimaryButton
                        disabled={busy}
                        label="Start stock count"
                        loading={busy}
                        onPress={beginCount}
                      />
                    </View>
                  ) : (
                    <>
                      <View style={styles.itemSearchRow}>
                        <TextInput
                          accessibilityLabel="Search count items by name or code"
                          placeholder="Search item name or code"
                          placeholderTextColor={colors.muted}
                          value={itemSearch}
                          onChangeText={setItemSearch}
                          onSubmitEditing={() => void searchItems()}
                          returnKeyType="search"
                          style={styles.itemSearchInput}
                        />
                        <Pressable
                          accessibilityRole="button"
                          accessibilityLabel="Search items"
                          disabled={busy}
                          onPress={() => void searchItems()}
                          style={styles.itemSearchButton}
                        >
                          {busy ? (
                            <ActivityIndicator size="small" color="#FFFFFF" />
                          ) : (
                            <Search size={18} color="#FFFFFF" />
                          )}
                        </Pressable>
                      </View>
                      <View style={styles.linesHeading}>
                        <Text style={styles.sectionTitle}>Items to count</Text>
                        <Text style={styles.linesCount}>
                          {appliedItemSearch
                            ? `${count.items_meta.total} matches`
                            : `${count.item_count} lines`}
                        </Text>
                      </View>
                    </>
                  )}
                </>
              ) : undefined
            }
            renderItem={({ item }) => (
              <CountLine
                item={item}
                canEdit={canEdit}
                value={quantities[item.id] ?? ''}
                onChange={(value) =>
                  setQuantities((current) => ({
                    ...current,
                    [item.id]: value,
                  }))
                }
              />
            )}
            ListEmptyComponent={
              count ? (
                canStart ? undefined : (
                  <View style={styles.emptyState}>
                    <Text style={styles.emptyTitle}>
                      {appliedItemSearch ? 'No matching items' : 'Search for an item'}
                    </Text>
                    <Text style={styles.emptyCopy}>
                      {appliedItemSearch
                        ? 'Try another item name or code.'
                        : 'Search by item name or code to load matching count items.'}
                    </Text>
                  </View>
                )
              ) : (
                <View style={styles.emptyState}>
                  <Text style={styles.emptyTitle}>Could not open this count</Text>
                  {message ? <Message text={message} /> : null}
                  <PrimaryButton
                    disabled={busy}
                    label="Try again"
                    loading={busy}
                    onPress={() => {
                      setBusy(true);
                      void loadCount().finally(() => setBusy(false));
                    }}
                  />
                </View>
              )
            }
            ListFooterComponent={
              count ? (
                <>
                  {count.items_meta.current_page < count.items_meta.last_page ? (
                    <View style={styles.loadingMore}>
                      <ActivityIndicator size="small" color={colors.navy} />
                      <Text style={styles.loadMoreText}>Loading more items…</Text>
                    </View>
                  ) : null}
                  {canEdit && count.items.length > 0 ? (
                    <PrimaryButton
                      disabled={busy || !hasChanges}
                      label="Save physical counts"
                      loading={busy}
                      onPress={() => void saveCounts()}
                    />
                  ) : null}
                </>
              ) : undefined
            }
          />
        </KeyboardAvoidingView>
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
  page: { flex: 1, width: '100%', maxWidth: 1100, alignSelf: 'center' },
  centered: {
    flex: 1,
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: colors.background,
  },
  loadingText: { marginTop: 12, color: colors.muted, fontSize: 14 },
  topBar: {
    height: 58,
    flexDirection: 'row',
    alignItems: 'center',
    // justifyContent: 'space-between',
  },
  backButton: { width: 40, height: 40, justifyContent: 'center' },
  backButtonText: { color: colors.ink, fontSize: 38, lineHeight: 42, fontWeight: '300' },
  topBarTitle: { color: colors.ink, fontWeight: '800', fontSize: 16 },
  signOutButton: { paddingVertical: 8, paddingLeft: 8 },
  signOutText: { color: colors.muted, fontSize: 13, fontWeight: '700' },
  keyboardArea: { flex: 1 },
  detailContent: { paddingBottom: 30 },
  detailHeading: {
    backgroundColor: colors.surface,
    borderColor: colors.border,
    borderWidth: 1,
    borderRadius: 18,
    padding: 18,
    marginTop: 4,
  },
  documentNumber: { color: colors.muted, fontWeight: '700', fontSize: 12, letterSpacing: 0.4 },
  detailTitle: { color: colors.ink, fontSize: 22, fontWeight: '800', marginTop: 8 },
  detailSubtitle: { color: colors.muted, fontSize: 13, lineHeight: 19, marginTop: 4 },
  detailMeta: { flexDirection: 'row', alignItems: 'center', marginTop: 12 },
  metaText: { color: colors.muted, fontSize: 12, textTransform: 'capitalize' },
  metaDivider: { color: colors.muted, paddingHorizontal: 8 },
  startPanel: {
    backgroundColor: colors.surface,
    borderWidth: 1,
    borderColor: colors.border,
    borderRadius: 18,
    padding: 18,
    marginTop: 16,
  },
  startPanelTitle: { color: colors.ink, fontSize: 17, fontWeight: '800' },
  startPanelCopy: { color: colors.muted, lineHeight: 21, fontSize: 13, marginTop: 7 },
  itemSearchRow: {
    flexDirection: 'row',
    gap: 8,
    marginTop: 16,
  },
  itemSearchInput: {
    flex: 1,
    minWidth: 0,
    height: 46,
    backgroundColor: colors.surface,
    borderRadius: 11,
    borderColor: colors.border,
    borderWidth: 1,
    paddingHorizontal: 13,
    fontSize: 13,
    color: colors.ink,
  },
  itemSearchButton: {
    width: 46,
    height: 46,
    alignItems: 'center',
    justifyContent: 'center',
    borderRadius: 11,
    backgroundColor: colors.navy,
  },
  linesHeading: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    marginTop: 22,
    marginBottom: 10,
  },
  sectionTitle: { color: colors.ink, fontWeight: '800', fontSize: 17 },
  linesCount: { color: colors.muted, fontSize: 12 },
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
