import { useState } from 'react';
import {
  ActivityIndicator,
  Pressable,
  StyleSheet,
  Text,
  TextInput,
  View,
} from 'react-native';
import { Plus, Search } from 'lucide-react-native';
import { Message } from './CountUi';
import { searchCatalogItems } from '../api';
import type { CatalogItem } from '../types';
import { colors } from '../theme';

export function ItemPicker({
  token,
  onPick,
  disabled = false,
  selectedIds = [],
}: {
  token: string;
  onPick: (item: CatalogItem) => void;
  disabled?: boolean;
  selectedIds?: number[];
}) {
  const [search, setSearch] = useState('');
  const [results, setResults] = useState<CatalogItem[]>([]);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState('');
  const [searched, setSearched] = useState(false);

  const runSearch = async () => {
    const term = search.trim();
    if (term === '') {
      setMessage('Type an item code or name to search.');
      return;
    }

    setBusy(true);
    setMessage('');
    try {
      const response = await searchCatalogItems(token, term);
      setResults(response.data);
      setSearched(true);
      if (response.data.length === 0) {
        setMessage(`No active items matched "${term}".`);
      }
    } catch (error) {
      setMessage(errorMessage(error));
    } finally {
      setBusy(false);
    }
  };

  const pick = (item: CatalogItem) => {
    onPick(item);
    setResults((current) => current.filter((entry) => entry.id !== item.id));
    setMessage('');
  };

  return (
    <View style={styles.container}>
      <Text style={styles.label}>Find item</Text>
      <Text style={styles.help}>Search by item code or item name.</Text>
      <View style={styles.searchRow}>
        <View style={styles.inputWrap}>
          <Search size={16} color={colors.muted} strokeWidth={2} />
          <TextInput
            accessibilityLabel="Search catalog items"
            placeholder="e.g. CABLE-001 or Copper cable"
            placeholderTextColor={colors.muted}
            value={search}
            onChangeText={(value) => {
              setSearch(value);
              if (searched) {
                setSearched(false);
                setResults([]);
              }
            }}
            onSubmitEditing={() => void runSearch()}
            returnKeyType="search"
            style={styles.searchInput}
          />
        </View>
        <Pressable
          accessibilityRole="button"
          accessibilityLabel="Search items"
          disabled={busy || disabled}
          onPress={() => void runSearch()}
          style={[styles.searchButton, (busy || disabled) && styles.disabled]}
        >
          {busy ? (
            <ActivityIndicator size="small" color="#FFFFFF" />
          ) : (
            <Text style={styles.searchButtonText}>Search</Text>
          )}
        </Pressable>
      </View>

      {message ? <Message text={message} /> : null}

      {results.length > 0 ? (
        <View style={styles.results}>
          <Text style={styles.resultsLabel}>Results</Text>
          {results.map((item) => {
            const alreadyAdded = selectedIds.includes(item.id);
            return (
              <Pressable
                key={item.id}
                accessibilityRole="button"
                accessibilityLabel={`Add ${item.name}`}
                disabled={alreadyAdded}
                onPress={() => pick(item)}
                style={({ pressed }) => [
                  styles.result,
                  alreadyAdded && styles.resultAdded,
                  pressed && !alreadyAdded && styles.pressed,
                ]}
              >
                <View style={styles.resultMain}>
                  <View style={styles.resultTop}>
                    <View style={styles.resultBadge}>
                      <Text style={styles.resultCode}>{item.code}</Text>
                    </View>
                    {item.unit ? (
                      <Text style={styles.resultUnit}>{item.unit}</Text>
                    ) : null}
                  </View>
                  <Text style={styles.resultName}>{item.name}</Text>
                  {item.tracking_type === 'batch' || item.tracking_type === 'serial' ? (
                    <Text style={styles.trackLabel}>{item.tracking_type} tracked</Text>
                  ) : null}
                </View>
                <View style={[styles.addPill, alreadyAdded && styles.addPillDone]}>
                  {alreadyAdded ? (
                    <Text style={styles.addPillDoneText}>Added</Text>
                  ) : (
                    <>
                      <Plus size={13} color={colors.navy} strokeWidth={2.4} />
                      <Text style={styles.addPillText}>Add</Text>
                    </>
                  )}
                </View>
              </Pressable>
            );
          })}
        </View>
      ) : null}
    </View>
  );
}

function errorMessage(error: unknown): string {
  return error instanceof Error
    ? error.message
    : 'Search failed. Please try again.';
}

const styles = StyleSheet.create({
  container: { marginTop: 6 },
  label: {
    color: colors.muted,
    fontSize: 11,
    fontWeight: '800',
    textTransform: 'uppercase',
    letterSpacing: 0.5,
  },
  help: { color: colors.muted, fontSize: 12, marginTop: 4, marginBottom: 10 },
  searchRow: { flexDirection: 'row', gap: 8, alignItems: 'stretch' },
  inputWrap: {
    flex: 1,
    minWidth: 0,
    minHeight: 46,
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    backgroundColor: colors.field,
    borderRadius: 11,
    borderColor: colors.border,
    borderWidth: 1,
    paddingHorizontal: 12,
  },
  searchInput: {
    flex: 1,
    minWidth: 0,
    color: colors.ink,
    fontSize: 13,
    paddingVertical: 10,
  },
  searchButton: {
    minWidth: 84,
    paddingHorizontal: 14,
    borderRadius: 11,
    backgroundColor: colors.navy,
    alignItems: 'center',
    justifyContent: 'center',
  },
  searchButtonText: { color: '#FFFFFF', fontSize: 13, fontWeight: '800' },
  disabled: { opacity: 0.45 },
  pressed: { opacity: 0.78 },
  results: { marginTop: 14 },
  resultsLabel: {
    color: colors.muted,
    fontSize: 11,
    fontWeight: '800',
    textTransform: 'uppercase',
    letterSpacing: 0.5,
    marginBottom: 8,
  },
  result: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 12,
    padding: 12,
    borderWidth: 1,
    borderColor: colors.border,
    borderRadius: 12,
    backgroundColor: colors.background,
    marginBottom: 8,
  },
  resultAdded: { opacity: 0.55 },
  resultMain: { flex: 1, minWidth: 0 },
  resultTop: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    marginBottom: 6,
  },
  resultBadge: {
    backgroundColor: colors.navySoft,
    paddingHorizontal: 8,
    paddingVertical: 4,
    borderRadius: 6,
  },
  resultCode: { color: colors.navy, fontSize: 10, fontWeight: '800' },
  resultUnit: { color: colors.muted, fontSize: 11, fontWeight: '700' },
  resultName: { color: colors.ink, fontSize: 14, fontWeight: '700' },
  trackLabel: { color: colors.muted, fontSize: 11, marginTop: 4 },
  addPill: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 4,
    paddingHorizontal: 10,
    paddingVertical: 8,
    borderRadius: 999,
    backgroundColor: colors.navySoft,
  },
  addPillText: { color: colors.navy, fontSize: 12, fontWeight: '800' },
  addPillDone: { backgroundColor: colors.field },
  addPillDoneText: { color: colors.muted, fontSize: 12, fontWeight: '700' },
});