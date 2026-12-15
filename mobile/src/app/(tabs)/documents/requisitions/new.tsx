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
import { Package, Trash2 } from 'lucide-react-native';
import { useAuth } from '../../../../auth/AuthProvider';
import { Message } from '../../../../components/CountUi';
import {
  ActionButton,
  ChoiceChips,
  DatePickerField,
  DetailTopBar,
  EmptyState,
  TextField,
  route,
} from '../../../../components/DistributionUi';
import { ItemPicker } from '../../../../components/ItemPicker';
import { createRequisition, getRequisitionOptions } from '../../../../api';
import type { CatalogItem, DistributionOptions } from '../../../../types';
import { colors } from '../../../../theme';

interface Line {
  key: string;
  item: CatalogItem;
  quantity: string;
}

export default function NewRequisitionScreen() {
  const router = useRouter();
  const { width } = useWindowDimensions();
  const horizontalPadding = width >= 900 ? 32 : width >= 600 ? 24 : 12;
  const { token, loading: authLoading, signOut } = useAuth();
  const [options, setOptions] = useState<DistributionOptions | null>(null);
  const [loading, setLoading] = useState(true);
  const [message, setMessage] = useState('');
  const [busy, setBusy] = useState(false);
  const [departmentId, setDepartmentId] = useState<string | null>(null);
  const [priority, setPriority] = useState<string | null>('normal');
  const [requiredBy, setRequiredBy] = useState('');
  const [purpose, setPurpose] = useState('');
  const [lines, setLines] = useState<Line[]>([]);
  const lineCounter = useRef(0);

  useEffect(() => {
    if (!token) return;
    let active = true;

    void (async () => {
      try {
        const result = await getRequisitionOptions(token);
        if (!active) return;
        setOptions(result);
        setDepartmentId(
          result.default_department_id
            ? String(result.default_department_id)
            : result.departments[0]
              ? String(result.departments[0].id)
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
        setMessage(`${item.name} is already on this requisition.`);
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

    if (!departmentId) {
      setMessage('Choose the requesting department.');
      return;
    }
    if (purpose.trim() === '') {
      setMessage('Describe the purpose of this requisition.');
      return;
    }
    if (lines.length === 0) {
      setMessage('Add at least one item to the requisition.');
      return;
    }
    if (lines.some((line) => !(Number(line.quantity) > 0))) {
      setMessage('Enter a quantity greater than zero for every item line.');
      return;
    }

    setBusy(true);
    setMessage('');
    try {
      const created = await createRequisition(token, {
        requesting_department_id: Number(departmentId),
        purpose: purpose.trim(),
        priority: priority ?? 'normal',
        ...(requiredBy.trim() !== '' ? { required_by: requiredBy.trim() } : {}),
        items: lines.map((line) => ({
          item_id: line.item.id,
          unit_of_measure_id: line.item.unit_of_measure_id,
          requested_quantity: line.quantity.trim(),
        })),
      });
      router.replace(route(`/documents/requisitions/${created.id}`));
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
        <Text style={styles.loadingText}>Preparing requisition form…</Text>
      </View>
    );
  }

  if (!token) return null;

  return (
    <SafeAreaView style={styles.safeArea}>
      <View style={[styles.page, { paddingHorizontal: horizontalPadding }]}>
        <DetailTopBar
          title="New requisition"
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
                copy="The requisition form could not load departments."
              />
            ) : (
              <>
                <View style={styles.section}>
                  <Text style={styles.sectionTitle}>Request details</Text>

                  <Text style={styles.fieldLabel}>Requesting department</Text>
                  {options.default_department ? (
                    <View style={styles.detectedDepartmentBox}>
                      <Text style={styles.detectedDepartmentName}>
                        {options.default_department.name}
                      </Text>
                      <Text style={styles.detectedDepartmentHint}>
                        Auto-detected from your profile
                      </Text>
                    </View>
                  ) : (
                    <ChoiceChips
                      options={options.departments.map((department) => ({
                        value: String(department.id),
                        label: department.name,
                      }))}
                      value={departmentId}
                      onChange={setDepartmentId}
                    />
                  )}

                  <Text style={styles.fieldLabel}>Priority</Text>
                  <ChoiceChips
                    options={options.priorities}
                    value={priority}
                    onChange={setPriority}
                  />

                  <DatePickerField
                    label="Required by"
                    value={requiredBy}
                    onChange={setRequiredBy}
                    placeholder="Choose required date"
                  />

                  <TextField
                    label="Purpose"
                    placeholder="What is this material needed for?"
                    value={purpose}
                    onChangeText={setPurpose}
                    multiline
                  />
                </View>

                <View style={styles.section}>
                  <View style={styles.sectionHeader}>
                    <View>
                      <Text style={styles.sectionTitle}>Request items</Text>
                      <Text style={styles.sectionHint}>
                        Search by code or name, then set quantities below.
                      </Text>
                    </View>
                    <View style={styles.countPill}>
                      <Text style={styles.countPillText}>
                        {lines.length} line{lines.length === 1 ? '' : 's'}
                      </Text>
                    </View>
                  </View>

                  <ItemPicker
                    token={token}
                    onPick={addItem}
                    selectedIds={lines.map((line) => line.item.id)}
                  />

                  <View style={styles.linesBlock}>
                    <Text style={styles.linesLabel}>Selected lines</Text>
                    {lines.length === 0 ? (
                      <View style={styles.emptyLines}>
                        <Package size={18} color={colors.muted} strokeWidth={1.8} />
                        <Text style={styles.emptyLinesTitle}>No items added yet</Text>
                        <Text style={styles.emptyLinesCopy}>
                          Search above and tap Add to include an item.
                        </Text>
                      </View>
                    ) : (
                      lines.map((line, index) => (
                        <View key={line.key} style={styles.lineCard}>
                          <View style={styles.lineTop}>
                            <View style={styles.lineIndex}>
                              <Text style={styles.lineIndexText}>{index + 1}</Text>
                            </View>
                            <View style={styles.lineIdentity}>
                              <View style={styles.lineMetaRow}>
                                <View style={styles.itemCodeBadge}>
                                  <Text style={styles.itemCodeText}>
                                    {line.item.code}
                                  </Text>
                                </View>
                                {line.item.unit ? (
                                  <Text style={styles.unitMeta}>{line.item.unit}</Text>
                                ) : null}
                              </View>
                              <Text style={styles.lineName}>{line.item.name}</Text>
                            </View>
                            <Pressable
                              accessibilityRole="button"
                              accessibilityLabel={`Remove ${line.item.name}`}
                              onPress={() =>
                                setLines((current) =>
                                  current.filter((entry) => entry.key !== line.key),
                                )
                              }
                              style={({ pressed }) => [
                                styles.removeButton,
                                pressed && styles.pressed,
                              ]}
                            >
                              <Trash2 size={16} color={colors.red} strokeWidth={2} />
                            </Pressable>
                          </View>

                          <View style={styles.quantityRow}>
                            <TextField
                              label={`Quantity${line.item.unit ? ` (${line.item.unit})` : ''}`}
                              placeholder="0.00"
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
                        </View>
                      ))
                    )}
                  </View>
                </View>

                <ActionButton
                  label="Create requisition"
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
    alignItems: 'flex-start',
    justifyContent: 'space-between',
    gap: 12,
  },
  sectionTitle: { color: colors.ink, fontSize: 16, fontWeight: '800' },
  sectionHint: { color: colors.muted, fontSize: 12, marginTop: 4, lineHeight: 17 },
  countPill: {
    backgroundColor: colors.navySoft,
    paddingHorizontal: 10,
    paddingVertical: 6,
    borderRadius: 999,
  },
  countPillText: { color: colors.navy, fontSize: 11, fontWeight: '800' },
  fieldLabel: {
    color: colors.muted,
    fontSize: 11,
    fontWeight: '800',
    textTransform: 'uppercase',
    letterSpacing: 0.5,
    marginTop: 16,
    marginBottom: 7,
  },
  linesBlock: { marginTop: 18 },
  linesLabel: {
    color: colors.muted,
    fontSize: 11,
    fontWeight: '800',
    textTransform: 'uppercase',
    letterSpacing: 0.5,
    marginBottom: 10,
  },
  emptyLines: {
    alignItems: 'center',
    justifyContent: 'center',
    paddingVertical: 24,
    paddingHorizontal: 16,
    borderRadius: 14,
    borderWidth: 1,
    borderColor: colors.border,
    borderStyle: 'dashed',
    backgroundColor: colors.background,
  },
  emptyLinesTitle: { color: colors.ink, fontSize: 14, fontWeight: '700', marginTop: 10 },
  emptyLinesCopy: { color: colors.muted, fontSize: 12, marginTop: 4, textAlign: 'center' },
  lineCard: {
    backgroundColor: colors.background,
    borderRadius: 14,
    padding: 13,
    marginBottom: 10,
    borderWidth: 1,
    borderColor: colors.border,
  },
  lineTop: { flexDirection: 'row', alignItems: 'flex-start', gap: 10 },
  lineIndex: {
    width: 24,
    height: 24,
    borderRadius: 12,
    backgroundColor: colors.navy,
    alignItems: 'center',
    justifyContent: 'center',
    marginTop: 2,
  },
  lineIndexText: { color: '#FFFFFF', fontSize: 11, fontWeight: '800' },
  lineIdentity: { flex: 1, minWidth: 0 },
  lineMetaRow: { flexDirection: 'row', alignItems: 'center', gap: 8, flexWrap: 'wrap' },
  itemCodeBadge: {
    backgroundColor: colors.navySoft,
    paddingHorizontal: 8,
    paddingVertical: 5,
    borderRadius: 6,
  },
  itemCodeText: { color: colors.navy, fontSize: 10, fontWeight: '800' },
  unitMeta: { color: colors.muted, fontSize: 11, fontWeight: '700' },
  removeButton: {
    width: 32,
    height: 32,
    alignItems: 'center',
    justifyContent: 'center',
    borderRadius: 10,
    backgroundColor: colors.redSoft,
  },
  pressed: { opacity: 0.78 },
  lineName: { color: colors.ink, fontSize: 14, fontWeight: '700', marginTop: 8, lineHeight: 20 },
  quantityRow: { marginTop: 4 },
  detectedDepartmentBox: {
    backgroundColor: colors.background,
    borderRadius: 11,
    borderWidth: 1,
    borderColor: colors.border,
    paddingHorizontal: 13,
    paddingVertical: 11,
  },
  detectedDepartmentName: { color: colors.ink, fontSize: 14, fontWeight: '700' },
  detectedDepartmentHint: { color: colors.muted, fontSize: 11, marginTop: 2 },
});