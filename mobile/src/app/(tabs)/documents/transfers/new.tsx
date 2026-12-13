import { useEffect, useRef, useState } from 'react';
import { useRouter } from 'expo-router';
import {
  ActivityIndicator,
  KeyboardAvoidingView,
  Platform,
  Pressable,
  ScrollView,
  StyleSheet,
  Text,
  useWindowDimensions,
  View,
} from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { X } from 'lucide-react-native';
import { useAuth } from '../../../../auth/AuthProvider';
import { Message } from '../../../../components/CountUi';
import {
  ActionButton,
  ChoiceChips,
  DetailTopBar,
  EmptyState,
  TextField,
  route,
} from '../../../../components/DistributionUi';
import { ItemPicker } from '../../../../components/ItemPicker';
import { createTransfer, getTransferOptions } from '../../../../api';
import type { CatalogItem, DistributionOptions } from '../../../../types';
import { colors } from '../../../../theme';

interface Line {
  key: string;
  item: CatalogItem;
  quantity: string;
}

export default function NewTransferScreen() {
  const router = useRouter();
  const { width } = useWindowDimensions();
  const horizontalPadding = width >= 900 ? 32 : width >= 600 ? 24 : 12;
  const { token, loading: authLoading, signOut } = useAuth();
  const [options, setOptions] = useState<DistributionOptions | null>(null);
  const [loading, setLoading] = useState(true);
  const [message, setMessage] = useState('');
  const [busy, setBusy] = useState(false);
  const [sourceId, setSourceId] = useState<string | null>(null);
  const [destinationId, setDestinationId] = useState<string | null>(null);
  const [reason, setReason] = useState('');
  const [requiredBy, setRequiredBy] = useState('');
  const [lines, setLines] = useState<Line[]>([]);
  const lineCounter = useRef(0);

  useEffect(() => {
    if (!token) return;
    let active = true;

    void (async () => {
      try {
        const result = await getTransferOptions(token);
        if (!active) return;
        setOptions(result);
        setSourceId(result.warehouses[0] ? String(result.warehouses[0].id) : null);
        setDestinationId(
          result.warehouses[1]
            ? String(result.warehouses[1].id)
            : result.warehouses[0]
              ? String(result.warehouses[0].id)
              : null,
        );
      } catch (error) {
        if (active) setMessage(errorMessage(error));
      } finally {
        if (active) setLoading(false);
      }
    })();

    return () => {
      active = false;
    };
  }, [token]);

  const addItem = (item: CatalogItem) => {
    setLines((current) => {
      if (current.some((line) => line.item.id === item.id)) {
        setMessage(`${item.name} is already on this transfer.`);
        return current;
      }
      lineCounter.current += 1;
      return [
        ...current,
        { key: `${item.id}-${lineCounter.current}`, item, quantity: '' },
      ];
    });
  };

  const submit = async () => {
    if (!token) return;

    if (!sourceId || !destinationId) {
      setMessage('Choose both the source and destination warehouse.');
      return;
    }
    if (sourceId === destinationId) {
      setMessage('The destination warehouse must be different from the source.');
      return;
    }
    if (reason.trim() === '') {
      setMessage('Explain why this transfer is needed.');
      return;
    }
    if (lines.length === 0) {
      setMessage('Add at least one item to the transfer.');
      return;
    }
    if (lines.some((line) => !(Number(line.quantity) > 0))) {
      setMessage('Enter a quantity greater than zero for every item line.');
      return;
    }

    setBusy(true);
    setMessage('');
    try {
      const created = await createTransfer(token, {
        source_warehouse_id: Number(sourceId),
        destination_warehouse_id: Number(destinationId),
        reason: reason.trim(),
        ...(requiredBy.trim() !== '' ? { required_by: requiredBy.trim() } : {}),
        items: lines.map((line) => ({
          item_id: line.item.id,
          unit_of_measure_id: line.item.unit_of_measure_id,
          requested_quantity: line.quantity.trim(),
        })),
      });
      router.replace(route(`/documents/transfers/${created.id}`));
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

  if (authLoading || loading) {
    return (
      <View style={styles.centered}>
        <ActivityIndicator size="large" color={colors.navy} />
        <Text style={styles.loadingText}>Preparing transfer form…</Text>
      </View>
    );
  }

  if (!token) return null;

  const warehouses = options?.warehouses ?? [];

  return (
    <SafeAreaView style={styles.safeArea}>
      <View style={[styles.page, { paddingHorizontal: horizontalPadding }]}>
        <DetailTopBar
          title="New transfer"
          onBack={() => router.back()}
          onSignOut={() => void handleSignOut()}
        />
        <KeyboardAvoidingView
          style={styles.flex}
          behavior={Platform.OS === 'ios' ? 'padding' : undefined}
        >
          <ScrollView
            contentContainerStyle={styles.content}
            keyboardShouldPersistTaps="handled"
          >
            {message ? <Message text={message} /> : null}

            {options === null ? (
              <EmptyState
                title="Options unavailable"
                copy="The transfer form could not load warehouses."
              />
            ) : (
              <>
                <View style={styles.section}>
                  <Text style={styles.sectionTitle}>Transfer route</Text>

                  <Text style={styles.fieldLabel}>From warehouse</Text>
                  <ChoiceChips
                    options={warehouses.map((warehouse) => ({
                      value: String(warehouse.id),
                      label: warehouse.name,
                    }))}
                    value={sourceId}
                    onChange={setSourceId}
                  />

                  <Text style={styles.fieldLabel}>To warehouse</Text>
                  <ChoiceChips
                    options={warehouses
                      .filter((warehouse) => String(warehouse.id) !== sourceId)
                      .map((warehouse) => ({
                        value: String(warehouse.id),
                        label: warehouse.name,
                      }))}
                    value={destinationId}
                    onChange={setDestinationId}
                  />

                  <TextField
                    label="Required by"
                    placeholder="YYYY-MM-DD"
                    value={requiredBy}
                    onChangeText={setRequiredBy}
                    autoCapitalize="none"
                  />

                  <TextField
                    label="Reason"
                    placeholder="Why is stock moving between warehouses?"
                    value={reason}
                    onChangeText={setReason}
                    multiline
                  />
                </View>

                <View style={styles.section}>
                  <View style={styles.sectionHeader}>
                    <Text style={styles.sectionTitle}>Items</Text>
                    <Text style={styles.sectionCount}>
                      {lines.length} line{lines.length === 1 ? '' : 's'}
                    </Text>
                  </View>

                  <ItemPicker token={token} onPick={addItem} />

                  {lines.map((line) => (
                    <View key={line.key} style={styles.lineCard}>
                      <View style={styles.lineHeader}>
                        <View style={styles.itemCodeBadge}>
                          <Text style={styles.itemCodeText}>
                            {line.item.code}
                          </Text>
                        </View>
                        <Pressable
                          accessibilityRole="button"
                          accessibilityLabel={`Remove ${line.item.name}`}
                          onPress={() =>
                            setLines((current) =>
                              current.filter((entry) => entry.key !== line.key),
                            )
                          }
                          style={styles.removeButton}
                        >
                          <X size={16} color={colors.red} strokeWidth={2.4} />
                        </Pressable>
                      </View>
                      <Text style={styles.lineName}>{line.item.name}</Text>
                      <TextField
                        label={`Quantity${line.item.unit ? ` (${line.item.unit})` : ''}`}
                        placeholder="0"
                        keyboardType="decimal-pad"
                        value={line.quantity}
                        onChangeText={(value) =>
                          setLines((current) =>
                            current.map((entry) =>
                              entry.key === line.key
                                ? { ...entry, quantity: value }
                                : entry,
                            ),
                          )
                        }
                      />
                    </View>
                  ))}
                </View>

                <ActionButton
                  label="Create transfer"
                  tone="primary"
                  loading={busy}
                  onPress={() => void submit()}
                />
              </>
            )}
          </ScrollView>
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
  page: { flex: 1, width: '100%', maxWidth: 900, alignSelf: 'center' },
  flex: { flex: 1 },
  centered: {
    flex: 1,
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: colors.background,
  },
  loadingText: { marginTop: 12, color: colors.muted, fontSize: 14 },
  content: { paddingBottom: 30 },
  section: {
    backgroundColor: colors.surface,
    borderWidth: 1,
    borderColor: colors.border,
    borderRadius: 16,
    padding: 15,
    marginTop: 12,
  },
  sectionHeader: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
  },
  sectionTitle: { color: colors.ink, fontSize: 16, fontWeight: '800' },
  sectionCount: { color: colors.muted, fontSize: 12 },
  fieldLabel: {
    color: colors.muted,
    fontSize: 11,
    fontWeight: '800',
    textTransform: 'uppercase',
    letterSpacing: 0.5,
    marginTop: 16,
    marginBottom: 7,
  },
  lineCard: {
    backgroundColor: colors.background,
    borderRadius: 13,
    padding: 13,
    marginTop: 12,
  },
  lineHeader: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
  },
  itemCodeBadge: {
    backgroundColor: colors.navySoft,
    paddingHorizontal: 8,
    paddingVertical: 5,
    borderRadius: 6,
  },
  itemCodeText: { color: colors.navy, fontSize: 10, fontWeight: '800' },
  removeButton: {
    width: 30,
    height: 30,
    alignItems: 'center',
    justifyContent: 'center',
    borderRadius: 9,
    backgroundColor: colors.redSoft,
  },
  lineName: { color: colors.ink, fontSize: 14, fontWeight: '700', marginTop: 8 },
});
