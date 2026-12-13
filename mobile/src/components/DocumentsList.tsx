import { useCallback, useState, type ReactNode } from 'react';
import { useFocusEffect, useRouter } from 'expo-router';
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
import { LogOut, Search } from 'lucide-react-native';
import { useAuth } from '../auth/AuthProvider';
import { FilterButton, Message, StatusPill } from './CountUi';
import { route } from './DistributionUi';
import type { DocumentList } from '../types';
import { colors } from '../theme';

export interface DocumentCard {
  document: string;
  status: string;
  title: string;
  subtitle?: string;
  meta?: string;
  hint?: string;
}

interface DocumentsListProps<T extends { id: number }> {
  eyebrow: string;
  title: string;
  subtitle: string;
  icon: ReactNode;
  summaryTitle: string;
  summarySubtitle: string;
  filters: { label: string; value: string | null }[];
  fetchPage: (
    token: string,
    page: number,
    search: string,
    status: string | null,
  ) => Promise<DocumentList<T>>;
  card: (item: T) => DocumentCard;
  onOpen: (item: T) => void;
  create?: { label: string; href: string };
  emptyTitle: string;
  emptyCopy: string;
}

export function DocumentsList<T extends { id: number }>({
  eyebrow,
  title,
  subtitle,
  icon,
  summaryTitle,
  summarySubtitle,
  filters,
  fetchPage,
  card,
  onOpen,
  create,
  emptyTitle,
  emptyCopy,
}: DocumentsListProps<T>) {
  const router = useRouter();
  const { width } = useWindowDimensions();
  const compact = width < 380;
  const horizontalPadding = width >= 900 ? 32 : width >= 600 ? 24 : compact ? 12 : 20;
  const isWide = width >= 700;
  const { token, loading, message: sessionMessage, signOut } = useAuth();
  const [documents, setDocuments] = useState<T[]>([]);
  const [filter, setFilter] = useState<string | null>(null);
  const [search, setSearch] = useState('');
  const [serverSearch, setServerSearch] = useState('');
  const [message, setMessage] = useState('');
  const [refreshing, setRefreshing] = useState(false);
  const [busy, setBusy] = useState(false);
  const [page, setPage] = useState(1);
  const [lastPage, setLastPage] = useState(1);
  const [total, setTotal] = useState(0);
  const [canCreate, setCanCreate] = useState(false);

  const applyResult = useCallback(
    (result: DocumentList<T>, append: boolean) => {
      setDocuments((current) =>
        append ? [...current, ...result.data] : result.data,
      );
      setPage(result.meta.current_page);
      setLastPage(result.meta.last_page);
      setTotal(result.meta.total);
      setCanCreate(result.can_create);
    },
    [],
  );

  const load = useCallback(
    async (term: string, status: string | null, append = false) => {
      if (!token) return;
      if (append) {
        setBusy(true);
      } else {
        setRefreshing(true);
      }
      setMessage('');
      try {
        const result = await fetchPage(
          token,
          append ? page + 1 : 1,
          term,
          status,
        );
        applyResult(result, append);
      } catch (error) {
        setMessage(errorMessage(error));
      } finally {
        if (append) {
          setBusy(false);
        } else {
          setRefreshing(false);
        }
      }
    },
    [applyResult, fetchPage, page, token],
  );

  useFocusEffect(
    useCallback(() => {
      void load(serverSearch, filter);
      // Re-running on focus keeps documents fresh after lifecycle actions.
      // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [serverSearch, filter, token]),
  );

  const applySearch = () => {
    const term = search.trim();
    if (term === serverSearch) {
      void load(term, filter);
      return;
    }
    setServerSearch(term);
  };

  const handleSignOut = async () => {
    await signOut();
    router.replace('/login');
  };

  if (loading) {
    return (
      <View style={styles.centered}>
        <ActivityIndicator size="large" color={colors.navy} />
        <Text style={styles.loadingText}>Loading…</Text>
      </View>
    );
  }

  if (!token) return null;

  return (
    <SafeAreaView style={styles.safeArea}>
      <View style={[styles.page, { paddingHorizontal: horizontalPadding }]}>
        <View style={styles.listHeader}>
          <View style={styles.headerCopy}>
            <Text style={styles.eyebrow}>{eyebrow}</Text>
            <Text style={styles.title}>{title}</Text>
            <Text style={styles.subtitle}>{subtitle}</Text>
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
          <View style={styles.summaryIcon}>{icon}</View>
          <View style={styles.summaryCopy}>
            <Text style={styles.summaryTitle}>{summaryTitle}</Text>
            <Text style={styles.summarySubtitle}>{summarySubtitle}</Text>
          </View>
          <Text style={styles.summaryTotal}>{total}</Text>
        </View>

        <View style={styles.searchRow}>
          <TextInput
            placeholder="Search document or warehouse"
            placeholderTextColor={colors.muted}
            value={search}
            onChangeText={setSearch}
            onSubmitEditing={applySearch}
            returnKeyType="search"
            style={styles.searchInput}
          />
          <Pressable
            accessibilityRole="button"
            disabled={busy}
            onPress={applySearch}
            style={styles.searchButton}
          >
            <Search size={16} color="#FFFFFF" strokeWidth={2.2} />
            {!compact ? (
              <Text style={styles.searchButtonText}>Search</Text>
            ) : null}
          </Pressable>
        </View>

        <View style={styles.filterRow}>
          {filters.map((option) => (
            <FilterButton
              key={option.label}
              label={option.label}
              active={filter === option.value}
              onPress={() => setFilter(option.value)}
            />
          ))}
        </View>

        {create && canCreate ? (
          <Pressable
            accessibilityRole="button"
            onPress={() => router.push(route(create.href))}
            style={styles.createButton}
          >
            <Text style={styles.createButtonText}>+ {create.label}</Text>
          </Pressable>
        ) : null}

        {sessionMessage ? <Message text={sessionMessage} /> : null}
        {message ? <Message text={message} /> : null}

        <FlatList
          data={documents}
          key={isWide ? 'wide-grid' : 'single-column'}
          numColumns={isWide ? 2 : 1}
          columnWrapperStyle={isWide ? styles.cardRow : undefined}
          keyExtractor={(item) => String(item.id)}
          contentContainerStyle={styles.listContent}
          onEndReached={() => {
            if (page < lastPage && !busy) void load(serverSearch, filter, true);
          }}
          onEndReachedThreshold={0.35}
          refreshControl={
            <RefreshControl
              refreshing={refreshing}
              onRefresh={() => void load(serverSearch, filter)}
              tintColor={colors.navy}
            />
          }
          ListHeaderComponent={
            <View style={styles.listSectionHeading}>
              <Text style={styles.sectionTitle}>Documents</Text>
              <Text style={styles.documentsTotal}>{documents.length} shown</Text>
            </View>
          }
          renderItem={({ item }) => {
            const data = card(item);
            return (
              <Pressable
                accessibilityRole="button"
                onPress={() => onOpen(item)}
                style={({ pressed }) => [
                  styles.documentCard,
                  isWide && styles.wideCard,
                  pressed && styles.pressed,
                ]}
              >
                <View style={styles.cardTop}>
                  <Text style={styles.documentNumber}>{data.document}</Text>
                  <StatusPill status={data.status} />
                </View>
                <Text style={styles.cardTitle}>{data.title}</Text>
                {data.subtitle ? (
                  <Text numberOfLines={1} style={styles.cardSubtitle}>
                    {data.subtitle}
                  </Text>
                ) : null}
                {data.meta ? (
                  <Text numberOfLines={1} style={styles.cardMeta}>
                    {data.meta}
                  </Text>
                ) : null}
                {data.hint ? (
                  <Text style={styles.cardAction}>{data.hint}</Text>
                ) : null}
              </Pressable>
            );
          }}
          ListEmptyComponent={
            <View style={styles.emptyState}>
              <Text style={styles.emptyTitle}>{emptyTitle}</Text>
              <Text style={styles.emptyCopy}>{emptyCopy}</Text>
            </View>
          }
          ListFooterComponent={
            page < lastPage ? (
              <View style={styles.loadingMore}>
                <ActivityIndicator size="small" color={colors.navy} />
                <Text style={styles.loadMoreText}>Loading more…</Text>
              </View>
            ) : undefined
          }
        />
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
  listHeader: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    paddingTop: 18,
    paddingBottom: 14,
  },
  headerCopy: { flex: 1, paddingRight: 12 },
  eyebrow: { color: colors.navy, fontWeight: '800', fontSize: 11, letterSpacing: 1.5 },
  title: { color: colors.ink, fontSize: 24, fontWeight: '800', marginTop: 6 },
  subtitle: { color: colors.muted, fontSize: 13, marginTop: 4 },
  avatar: {
    width: 43,
    height: 43,
    borderRadius: 15,
    backgroundColor: colors.navySoft,
    alignItems: 'center',
    justifyContent: 'center',
  },
  summaryCard: {
    minHeight: 78,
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
  summaryCopy: { flex: 1, marginLeft: 11 },
  summaryTitle: { color: '#FFFFFF', fontWeight: '800', fontSize: 14 },
  summarySubtitle: { color: '#d7e1ef', fontSize: 11, marginTop: 4 },
  summaryTotal: { color: '#FFFFFF', fontSize: 23, fontWeight: '800', paddingLeft: 8 },
  searchRow: { flexDirection: 'row', gap: 8 },
  searchInput: {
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
  filterRow: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: 8,
    marginTop: 12,
    marginBottom: 10,
  },
  createButton: {
    minHeight: 46,
    borderRadius: 12,
    backgroundColor: colors.navy,
    alignItems: 'center',
    justifyContent: 'center',
    marginBottom: 4,
  },
  createButtonText: { color: '#FFFFFF', fontSize: 14, fontWeight: '800' },
  listContent: { paddingBottom: 24 },
  listSectionHeading: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    marginTop: 10,
    marginBottom: 10,
  },
  sectionTitle: { color: colors.ink, fontWeight: '800', fontSize: 17 },
  documentsTotal: { color: colors.muted, fontSize: 12 },
  documentCard: {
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
  cardTitle: { color: colors.ink, fontSize: 16, fontWeight: '800', marginTop: 12 },
  cardSubtitle: { color: colors.muted, fontSize: 12, marginTop: 4 },
  cardMeta: { color: colors.muted, fontSize: 11, marginTop: 8 },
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
  emptyTitle: { color: colors.ink, fontSize: 15, fontWeight: '800' },
  emptyCopy: {
    color: colors.muted,
    fontSize: 12,
    lineHeight: 18,
    textAlign: 'center',
    marginTop: 6,
  },
  loadingMore: {
    alignItems: 'center',
    justifyContent: 'center',
    flexDirection: 'row',
    gap: 8,
    paddingVertical: 14,
  },
  loadMoreText: { color: colors.navy, fontSize: 13, fontWeight: '800' },
});