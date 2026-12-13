import { useState } from 'react';
import {
  ActivityIndicator,
  Pressable,
  StyleSheet,
  Text,
  TextInput,
  View,
} from 'react-native';
import { Search } from 'lucide-react-native';
import { Message } from './CountUi';
import { searchCatalogItems } from '../api';
import type { CatalogItem } from '../types';
import { colors } from '../theme';

export function ItemPicker({
  token,
  onPick,
  disabled = false,
}: {
  token: string;
  onPick: (item: CatalogItem) => void;
  disabled?: boolean;
}) {
  const [search, setSearch] = useState('');
  const [results, setResults] = useState<CatalogItem[]>([]);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState('');
  const [searched, setSearched] = useState(false);

  const runSearch = async () => {
    const term = search.trim();
    if (term === '') {
      setMessage('Enter an item name or code to search.');
      return;
    }

    setBusy(true);
    setMessage('');
    try {
      const response = await searchCatalogItems(token, term);
      setResults(response.data);
      setSearched(true);
      if (response.data.length === 0) {
        setMessage('No active items matched that search.');
      }
    } catch (error) {
      setMessage(errorMessage(error));
    } finally {
      setBusy(false);
    }
  };

  const pick = (item: CatalogItem) => {
    onPick(item);
    setSearch('');
    setResults([]);
    setSearched(false);
    setMessage('');
  };

  return (
    <View>
      <View style={styles.searchRow}>
        <TextInput
          accessibilityLabel="Search catalog items"
          placeholder="Search item name or code"
          placeholderTextColor={colors.muted}
          value={search}
          onChangeText={setSearch}
          onSubmitEditing={() => void runSearch()}
          returnKeyType="search"
          style={styles.searchInput}
        />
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
            <Search size={17} color="#FFFFFF" strokeWidth={2.2} />
          )}
        </Pressable>
      </View>

      {message ? <Message text={message} /> : null}

      {results.map((item) => (
        <Pressable
          key={item.id}
          accessibilityRole="button"
          onPress={() => pick(item)}
          style={({ pressed }) => [styles.result, pressed && styles.pressed]}
        >
          <View style={styles.resultBadge}>
            <Text style={styles.resultCode}>{item.code}</Text>
          </View>
          <View style={styles.resultCopy}>
            <Text style={styles.resultName}>{item.name}</Text>
            <Text style={styles.resultUnit}>
              Unit: {item.unit ?? '—'}
              {item.tracking_type === 'batch' || item.tracking_type === 'serial'
                ? ` · ${item.tracking_type} tracked`
                : ''}
            </Text>
          </View>
          <Text style={styles.addLabel}>Add</Text>
        </Pressable>
      ))}

      {searched && results.length === 0 && !message ? (
        <Text style={styles.hint}>No matching items.</Text>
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
  searchRow: { flexDirection: 'row', gap: 8, marginTop: 6 },
  searchInput: {
    flex: 1,
    minWidth: 0,
    height: 44,
    backgroundColor: colors.field,
    borderRadius: 11,
    borderColor: colors.border,
    borderWidth: 1,
    paddingHorizontal: 12,
    fontSize: 13,
    color: colors.ink,
  },
  searchButton: {
    width: 44,
    height: 44,
    borderRadius: 11,
    backgroundColor: colors.navy,
    alignItems: 'center',
    justifyContent: 'center',
  },
  disabled: { opacity: 0.45 },
  pressed: { opacity: 0.78 },
  result: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 10,
    paddingVertical: 10,
    borderBottomWidth: 1,
    borderBottomColor: colors.border,
  },
  resultBadge: {
    backgroundColor: colors.navySoft,
    paddingHorizontal: 8,
    paddingVertical: 5,
    borderRadius: 6,
  },
  resultCode: { color: colors.navy, fontSize: 10, fontWeight: '800' },
  resultCopy: { flex: 1 },
  resultName: { color: colors.ink, fontSize: 13, fontWeight: '700' },
  resultUnit: { color: colors.muted, fontSize: 11, marginTop: 2 },
  addLabel: { color: colors.navy, fontSize: 12, fontWeight: '800' },
  hint: { color: colors.muted, fontSize: 12, marginTop: 10 },
});