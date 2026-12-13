import { useEffect, useState } from 'react';
import { useLocalSearchParams, useRouter } from 'expo-router';
import {
  ActivityIndicator,
  KeyboardAvoidingView,
  Platform,
  ScrollView,
  StyleSheet,
  Text,
  useWindowDimensions,
  View,
} from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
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
import {
  createReturn,
  getIssueReturnLines,
  getReturnOptions,
} from '../../../../api';
import type { IssueReturnLine, ReturnOptions } from '../../../../types';
import { colors } from '../../../../theme';

interface LineState {
  line: IssueReturnLine;
  quantity: string;
  condition: string;
  batchId: string;
  serialNumberId: string;
  notes: string;
}

export default function NewReturnScreen() {
  const router = useRouter();
  const { issue: issueParam } = useLocalSearchParams<{ issue?: string }>();
  const { width } = useWindowDimensions();
  const horizontalPadding = width >= 900 ? 32 : width >= 600 ? 24 : 12;
  const { token, loading: authLoading, signOut } = useAuth();
  const [options, setOptions] = useState<ReturnOptions | null>(null);
  const [loading, setLoading] = useState(true);
  const [message, setMessage] = useState('');
  const [busy, setBusy] = useState(false);
  const [returnType, setReturnType] = useState<string | null>('project');
  const [warehouseId, setWarehouseId] = useState<string | null>(null);
  const [issueId, setIssueId] = useState<string | null>(null);
  const [reason, setReason] = useState('');
  const [lines, setLines] = useState<LineState[]>([]);

  useEffect(() => {
    if (!token) return;
    let active = true;

    void (async () => {
      try {
        const result = await getReturnOptions(token);
        if (!active) return;
        setOptions(result);
        const preferred =
          result.issues.find((issue) => String(issue.id) === issueParam) ??
          result.issues[0];
        if (preferred) {
          setIssueId(String(preferred.id));
          setWarehouseId(
            preferred.warehouse ? String(preferred.warehouse.id) : null,
          );
        }
      } catch (error) {
        if (active) setMessage(errorMessage(error));
      } finally {
        if (active) setLoading(false);
      }
    })();

    return () => {
      active = false;
    };
  }, [issueParam, token]);

  useEffect(() => {
    if (authLoading || !token || !issueId) return;
    let active = true;

    void (async () => {
      try {
        const result = await getIssueReturnLines(token, Number(issueId));
        if (!active) return;
        setWarehouseId(
          result.issue.warehouse ? String(result.issue.warehouse.id) : null,
        );
        setLines(
          result.data.map((line) => ({
            line,
            quantity: '',
            condition: line.condition || 'good',
            batchId: line.batch_id ?? '',
            serialNumberId: line.serial_number_id
              ? String(line.serial_number_id)
              : '',
            notes: '',
          })),
        );
        setMessage('');
      } catch (error) {
        if (active) setMessage(errorMessage(error));
      }
    })();

    return () => {
      active = false;
    };
  }, [authLoading, issueId, token]);

  const selectedIssue = options?.issues.find(
    (issue) => String(issue.id) === issueId,
  );

  const submit = async () => {
    if (!token) return;

    if (!returnType) {
      setMessage('Choose the return type.');
      return;
    }
    if (!issueId || !warehouseId) {
      setMessage('Choose the original stock issue being returned against.');
      return;
    }
    if (reason.trim() === '') {
      setMessage('Explain why the material is being returned.');
      return;
    }

    const active = lines.filter((entry) => entry.quantity.trim() !== '');

    if (active.length === 0) {
      setMessage('Enter a returned quantity for at least one item.');
      return;
    }

    for (const entry of active) {
      const quantity = Number(entry.quantity);
      if (!(quantity > 0)) {
        setMessage('Returned quantities must be greater than zero.');
        return;
      }
      if (quantity > Number(entry.line.max_returnable)) {
        setMessage(
          `Quantity for ${entry.line.item_name ?? 'an item'} exceeds the ${entry.line.max_returnable} still returnable.`,
        );
        return;
      }
      if (entry.line.requires_batch && !entry.batchId) {
        setMessage(
          `Select a batch for ${entry.line.item_name ?? 'a batch-tracked item'}.`,
        );
        return;
      }
    }

    setBusy(true);
    setMessage('');
    try {
      const created = await createReturn(token, {
        return_type: returnType,
        warehouse_id: Number(warehouseId),
        original_issue_id: Number(issueId),
        reason: reason.trim(),
        items: active.map((entry) => ({
          item_id: entry.line.item_id,
          unit_of_measure_id: entry.line.unit_of_measure_id,
          returned_quantity: entry.quantity.trim(),
          condition: entry.condition,
          ...(entry.batchId ? { batch_id: Number(entry.batchId) } : {}),
          ...(entry.serialNumberId
            ? { serial_number_id: Number(entry.serialNumberId) }
            : {}),
          ...(entry.notes.trim() !== ''
            ? { notes: entry.notes.trim() }
            : {}),
        })),
      });
      router.replace(route(`/documents/returns/${created.id}`));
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

  const updateLine = (index: number, patch: Partial<LineState>) => {
    setLines((current) =>
      current.map((entry, position) =>
        position === index ? { ...entry, ...patch } : entry,
      ),
    );
  };

  if (authLoading || loading) {
    return (
      <View style={styles.centered}>
        <ActivityIndicator size="large" color={colors.navy} />
        <Text style={styles.loadingText}>Preparing return form…</Text>
      </View>
    );
  }

  if (!token) return null;

  return (
    <SafeAreaView style={styles.safeArea}>
      <View style={[styles.page, { paddingHorizontal: horizontalPadding }]}>
        <DetailTopBar
          title="New material return"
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
                copy="The return form could not load warehouses and stock issues."
              />
            ) : options.issues.length === 0 ? (
              <EmptyState
                title="No posted stock issues"
                copy="Material can only be returned against a posted stock issue."
              />
            ) : (
              <>
                <View style={styles.section}>
                  <Text style={styles.sectionTitle}>Return details</Text>

                  <Text style={styles.fieldLabel}>Return type</Text>
                  <ChoiceChips
                    options={options.return_types}
                    value={returnType}
                    onChange={setReturnType}
                  />

                  <Text style={styles.fieldLabel}>Original stock issue</Text>
                  <ChoiceChips
                    options={options.issues.map((issue) => ({
                      value: String(issue.id),
                      label: issue.document_number,
                    }))}
                    value={issueId}
                    onChange={(value) => {
                      setIssueId(value);
                      setLines([]);
                      setMessage('');
                    }}
                  />

                  {selectedIssue ? (
                    <View style={styles.selectedSummary}>
                      <Text style={styles.selectedTitle}>
                        {selectedIssue.warehouse?.name ??
                          'Return warehouse'}
                      </Text>
                      <Text style={styles.selectedMeta}>
                        {[
                          selectedIssue.issued_to
                            ? `Issued to ${selectedIssue.issued_to.name}`
                            : null,
                          selectedIssue.requisition
                            ? `Requisition ${selectedIssue.requisition.document_number}`
                            : null,
                        ]
                          .filter(Boolean)
                          .join(' · ')}
                      </Text>
                    </View>
                  ) : null}

                  <TextField
                    label="Reason"
                    placeholder="Why is this material being returned?"
                    value={reason}
                    onChangeText={setReason}
                    multiline
                  />
                </View>

                <View style={styles.section}>
                  <View style={styles.sectionHeader}>
                    <Text style={styles.sectionTitle}>Return lines</Text>
                    <Text style={styles.sectionCount}>
                      {lines.length} line{lines.length === 1 ? '' : 's'}
                    </Text>
                  </View>

                  {lines.length === 0 ? (
                    <Text style={styles.panelHint}>
                      This issue has no material left to return.
                    </Text>
                  ) : (
                    lines.map((entry, index) => (
                      <View key={entry.line.item_id} style={styles.lineCard}>
                        <View style={styles.lineHeader}>
                          <View style={styles.itemCodeBadge}>
                            <Text style={styles.itemCodeText}>
                              {entry.line.item_code ?? '—'}
                            </Text>
                          </View>
                          <Text style={styles.unitLabel}>
                            {entry.line.unit ?? ''}
                          </Text>
                        </View>
                        <Text style={styles.lineName}>
                          {entry.line.item_name ?? 'Item'}
                        </Text>
                        <Text style={styles.lineMeta}>
                          {entry.line.max_returnable} returnable
                        </Text>

                        <TextField
                          label={`Returned quantity${
                            entry.line.unit ? ` (${entry.line.unit})` : ''
                          }`}
                          placeholder={`Up to ${entry.line.max_returnable}`}
                          keyboardType="decimal-pad"
                          value={entry.quantity}
                          onChangeText={(value) =>
                            updateLine(index, { quantity: value })
                          }
                        />

                        <Text style={styles.fieldLabel}>Condition</Text>
                        <ChoiceChips
                          options={options.conditions}
                          value={entry.condition}
                          onChange={(value) =>
                            updateLine(index, {
                              condition: value ?? 'good',
                            })
                          }
                        />

                        {entry.line.requires_batch ? (
                          <>
                            <Text style={styles.fieldLabel}>Batch</Text>
                            {entry.line.batches.length === 0 ? (
                              <Text style={styles.panelHint}>
                                No batches are available for this item.
                              </Text>
                            ) : (
                              <ChoiceChips
                                options={entry.line.batches.map((batch) => ({
                                  value: String(batch.id),
                                  label: batch.label,
                                }))}
                                value={entry.batchId || null}
                                onChange={(value) =>
                                  updateLine(index, { batchId: value ?? '' })
                                }
                              />
                            )}
                          </>
                        ) : null}

                        <TextField
                          label="Line notes"
                          placeholder="Optional"
                          value={entry.notes}
                          onChangeText={(value) =>
                            updateLine(index, { notes: value })
                          }
                        />
                      </View>
                    ))
                  )}
                </View>

                <ActionButton
                  label="Create return"
                  tone="primary"
                  loading={busy}
                  disabled={lines.length === 0}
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
  selectedSummary: {
    backgroundColor: colors.background,
    borderRadius: 12,
    padding: 12,
    marginTop: 12,
  },
  selectedTitle: { color: colors.ink, fontSize: 14, fontWeight: '700' },
  selectedMeta: { color: colors.muted, fontSize: 11, marginTop: 4 },
  panelHint: { color: colors.muted, fontSize: 12, lineHeight: 18, marginTop: 8 },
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
  unitLabel: {
    color: colors.muted,
    fontSize: 11,
    fontWeight: '700',
    textTransform: 'uppercase',
  },
  lineName: { color: colors.ink, fontSize: 14, fontWeight: '700', marginTop: 8 },
  lineMeta: { color: colors.muted, fontSize: 11, marginTop: 4 },
});
