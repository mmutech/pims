import { useCallback, useState } from 'react';
import { useFocusEffect, useLocalSearchParams, useRouter } from 'expo-router';
import {
  ActivityIndicator,
  Alert,
  RefreshControl,
  ScrollView,
  StyleSheet,
  Text,
  useWindowDimensions,
  View,
} from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { useAuth } from '../../../../auth/AuthProvider';
import { Message, StatusPill } from '../../../../components/CountUi';
import {
  ActionButton,
  ActionRow,
  ChoiceChips,
  DetailSection,
  DetailTopBar,
  EmptyState,
  InfoRow,
  ReasonDialog,
  TextField,
  formatDate,
  prettyValue,
  route,
} from '../../../../components/DistributionUi';
import {
  assessReturn,
  cancelReturn,
  getReturn,
  postReturn,
  type ReturnAssessmentInput,
} from '../../../../api';
import type { ReturnDetail } from '../../../../types';
import { colors } from '../../../../theme';

const CONDITIONS = [
  { value: 'good', label: 'Good' },
  { value: 'damaged', label: 'Damaged' },
  { value: 'defective', label: 'Defective' },
  { value: 'quarantined', label: 'Quarantined' },
  { value: 'repairable', label: 'Repairable' },
  { value: 'disposal_pending', label: 'Disposal pending' },
];

const ALL_DISPOSITIONS = [
  { value: 'return_to_stock', label: 'Return to stock' },
  { value: 'quarantine', label: 'Quarantine' },
  { value: 'repair', label: 'Repair' },
  { value: 'dispose', label: 'Dispose' },
  { value: 'return_to_supplier', label: 'Return to supplier' },
];

const DISPOSITIONS_BY_CONDITION: Record<string, string[]> = {
  good: ['return_to_stock'],
  damaged: ['quarantine', 'repair', 'dispose', 'return_to_supplier'],
  defective: ['quarantine', 'repair', 'dispose', 'return_to_supplier'],
  quarantined: ['quarantine', 'repair', 'dispose', 'return_to_supplier'],
  repairable: ['quarantine', 'repair', 'dispose', 'return_to_supplier'],
  disposal_pending: ['dispose', 'return_to_supplier'],
};

interface AssessmentDraft {
  condition: string;
  disposition: string;
  accepted: string;
  rejected: string;
  findings: string;
}

export default function ReturnDetailScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const returnId = Number(id);
  const isValidId = Number.isInteger(returnId) && returnId > 0;
  const router = useRouter();
  const { width } = useWindowDimensions();
  const horizontalPadding = width >= 900 ? 32 : width >= 600 ? 24 : 12;
  const { token, loading: authLoading, signOut } = useAuth();
  const [materialReturn, setMaterialReturn] = useState<ReturnDetail | null>(null);
  const [message, setMessage] = useState(
    isValidId ? '' : 'This material return link is invalid.',
  );
  const [loading, setLoading] = useState(isValidId);
  const [busy, setBusy] = useState(false);
  const [refreshing, setRefreshing] = useState(false);
  const [assessing, setAssessing] = useState(false);
  const [drafts, setDrafts] = useState<Record<string, AssessmentDraft>>({});
  const [cancelVisible, setCancelVisible] = useState(false);
  const [cancelReason, setCancelReason] = useState('');

  const load = useCallback(async () => {
    if (!token || !isValidId) return;
    try {
      const result = await getReturn(token, returnId);
      setMaterialReturn(result);
      setMessage('');
    } catch (error) {
      setMessage(errorMessage(error));
    } finally {
      setLoading(false);
    }
  }, [isValidId, returnId, token]);

  useFocusEffect(
    useCallback(() => {
      if (!authLoading) void load();
    }, [authLoading, load]),
  );

  const handleSignOut = async () => {
    await signOut();
    router.replace('/login');
  };

  const startAssessment = () => {
    if (!materialReturn) return;
    const next: Record<string, AssessmentDraft> = {};

    for (const line of materialReturn.assessment_lines) {
      next[String(line.material_return_item_id)] = {
        condition: line.condition,
        disposition: line.default_disposition,
        accepted: line.returned_quantity,
        rejected: '',
        findings: '',
      };
    }

    setDrafts(next);
    setAssessing(true);
    setMessage('');
  };

  const updateDraft = (
    lineId: number,
    patch: Partial<AssessmentDraft>,
  ) => {
    setDrafts((current) => {
      const key = String(lineId);
      const existing = current[key];
      if (!existing) return current;
      return { ...current, [key]: { ...existing, ...patch } };
    });
  };

  const submitAssessment = async () => {
    if (!token || !materialReturn) return;
    const payload: ReturnAssessmentInput[] = [];
    let error = '';

    for (const line of materialReturn.assessment_lines) {
      const draft = drafts[String(line.material_return_item_id)];
      if (!draft) continue;

      const accepted = Number(draft.accepted || '0');
      const rejected = Number(draft.rejected || '0');
      const returned = Number(line.returned_quantity);

      if (accepted < 0 || rejected < 0) {
        error = 'Assessment quantities cannot be negative.';
        break;
      }

      if (Math.abs(accepted + rejected - returned) > 0.00005) {
        error = `Accepted plus rejected must equal ${line.returned_quantity} for ${
          line.item_name ?? 'each line'
        }.`;
        break;
      }

      const allowed =
        DISPOSITIONS_BY_CONDITION[draft.condition] ?? ALL_DISPOSITIONS.map(
          (option) => option.value,
        );

      if (!allowed.includes(draft.disposition)) {
        error = `Choose a valid disposition for ${line.item_name ?? 'each line'}.`;
        break;
      }

      payload.push({
        material_return_item_id: line.material_return_item_id,
        condition: draft.condition,
        disposition: draft.disposition,
        accepted_quantity: accepted.toFixed(4),
        rejected_quantity: rejected.toFixed(4),
        ...(draft.findings.trim() !== ''
          ? { findings: draft.findings.trim() }
          : {}),
      });
    }

    if (error !== '') {
      setMessage(error);
      return;
    }

    setBusy(true);
    setMessage('');
    try {
      const result = await assessReturn(token, materialReturn.id, payload);
      setMaterialReturn(result);
      setAssessing(false);
      setMessage('Assessment saved. The return can now be posted.');
    } catch (caught) {
      setMessage(errorMessage(caught));
    } finally {
      setBusy(false);
    }
  };

  const confirmPost = () => {
    if (!token || !materialReturn) return;
    Alert.alert(
      'Post material return?',
      'Accepted quantities will re-enter stock according to their dispositions.',
      [
        { text: 'Not now', style: 'cancel' },
        {
          text: 'Post return',
          onPress: () => {
            setBusy(true);
            setMessage('');
            void postReturn(token, materialReturn.id)
              .then((result) => {
                setMaterialReturn(result);
                setMessage('Material return posted.');
              })
              .catch((caught) => setMessage(errorMessage(caught)))
              .finally(() => setBusy(false));
          },
        },
      ],
    );
  };

  const confirmCancel = () => {
    if (!token || !materialReturn) return;
    if (cancelReason.trim() === '') {
      setMessage('Enter a cancellation reason.');
      return;
    }
    const reason = cancelReason.trim();
    setCancelVisible(false);
    setBusy(true);
    setMessage('');
    void cancelReturn(token, materialReturn.id, reason)
      .then((result) => {
        setMaterialReturn(result);
        setMessage('Material return cancelled.');
      })
      .catch((caught) => setMessage(errorMessage(caught)))
      .finally(() => {
        setBusy(false);
        setCancelReason('');
      });
  };

  if (authLoading) {
    return (
      <View style={styles.centered}>
        <ActivityIndicator size="large" color={colors.navy} />
      </View>
    );
  }

  if (!token) return null;

  if (loading) {
    return (
      <View style={styles.centered}>
        <ActivityIndicator size="large" color={colors.navy} />
        <Text style={styles.loadingText}>Loading material return…</Text>
      </View>
    );
  }

  return (
    <SafeAreaView style={styles.safeArea}>
      <View style={[styles.page, { paddingHorizontal: horizontalPadding }]}>
        <DetailTopBar
          title="Material return"
          onBack={() => router.back()}
          onSignOut={() => void handleSignOut()}
        />

        {materialReturn === null ? (
          <ScrollView contentContainerStyle={styles.content}>
            <EmptyState
              title="Could not open this material return"
              copy={message || 'Try again in a moment.'}
            />
            <ActionButton
              label="Try again"
              loading={busy}
              onPress={() => {
                setBusy(true);
                void load().finally(() => setBusy(false));
              }}
            />
          </ScrollView>
        ) : (
          <ScrollView
            contentContainerStyle={styles.content}
            keyboardShouldPersistTaps="handled"
            refreshControl={
              <RefreshControl
                refreshing={refreshing}
                onRefresh={() => {
                  setRefreshing(true);
                  void load().finally(() => setRefreshing(false));
                }}
                tintColor={colors.navy}
              />
            }
          >
            <View style={styles.detailHeading}>
              <StatusPill status={materialReturn.status} />
              <Text style={styles.documentNumber}>
                {materialReturn.document_number}
              </Text>
              <Text style={styles.detailTitle}>
                {materialReturn.warehouse?.name ?? 'Return warehouse'}
              </Text>
              <Text style={styles.detailSubtitle}>
                {prettyValue(materialReturn.return_type)} return
                {materialReturn.original_issue
                  ? ` · against ${materialReturn.original_issue.document_number}`
                  : ''}
              </Text>
            </View>

            {message ? <Message text={message} /> : null}

            <ActionRow>
              {materialReturn.can_assess ? (
                <ActionButton
                  label={assessing ? 'Close assessment' : 'Assess material'}
                  tone="primary"
                  disabled={busy}
                  onPress={() =>
                    assessing ? setAssessing(false) : startAssessment()
                  }
                />
              ) : null}
              {materialReturn.can_post ? (
                <ActionButton
                  label="Post return"
                  tone="primary"
                  disabled={busy}
                  onPress={confirmPost}
                />
              ) : null}
              {materialReturn.original_issue ? (
                <ActionButton
                  label="Open issue"
                  disabled={busy}
                  onPress={() =>
                    router.push(
                      route(
                        `/documents/issues/${materialReturn.original_issue?.id}`,
                      ),
                    )
                  }
                />
              ) : null}
              {materialReturn.can_cancel ? (
                <ActionButton
                  label="Cancel"
                  tone="danger"
                  disabled={busy}
                  onPress={() => setCancelVisible(true)}
                />
              ) : null}
            </ActionRow>

            {assessing && materialReturn.can_assess ? (
              <DetailSection title="Assessment">
                <Text style={styles.panelHint}>
                  Accepted plus rejected must equal the returned quantity on each
                  line.
                </Text>

                {materialReturn.assessment_lines.map((line) => {
                  const key = String(line.material_return_item_id);
                  const draft = drafts[key];
                  if (!draft) return null;

                  const allowed =
                    DISPOSITIONS_BY_CONDITION[draft.condition] ??
                    ALL_DISPOSITIONS.map((option) => option.value);
                  const dispositionOptions = ALL_DISPOSITIONS.filter(
                    (option) => allowed.includes(option.value),
                  );

                  return (
                    <View key={key} style={styles.lineCard}>
                      <View style={styles.lineHeader}>
                        <View style={styles.itemCodeBadge}>
                          <Text style={styles.itemCodeText}>
                            {line.item_code ?? '—'}
                          </Text>
                        </View>
                        <Text style={styles.unitLabel}>
                          {line.returned_quantity} returned
                        </Text>
                      </View>
                      <Text style={styles.lineName}>
                        {line.item_name ?? 'Item'}
                      </Text>

                      <Text style={styles.fieldLabel}>Condition</Text>
                      <ChoiceChips
                        options={CONDITIONS}
                        value={draft.condition}
                        onChange={(value) => {
                          const condition = value ?? 'good';
                          const optionsFor =
                            DISPOSITIONS_BY_CONDITION[condition] ?? [];
                          const disposition = optionsFor.includes(
                            draft.disposition,
                          )
                            ? draft.disposition
                            : (optionsFor[0] ?? 'quarantine');
                          updateDraft(line.material_return_item_id, {
                            condition,
                            disposition,
                          });
                        }}
                      />

                      <Text style={styles.fieldLabel}>Disposition</Text>
                      <ChoiceChips
                        options={dispositionOptions}
                        value={draft.disposition}
                        onChange={(value) =>
                          updateDraft(line.material_return_item_id, {
                            disposition: value ?? 'quarantine',
                          })
                        }
                      />

                      <View style={styles.splitFields}>
                        <View style={styles.splitField}>
                          <TextField
                            label="Accepted"
                            placeholder="0"
                            keyboardType="decimal-pad"
                            value={draft.accepted}
                            onChangeText={(value) =>
                              updateDraft(line.material_return_item_id, {
                                accepted: value,
                              })
                            }
                          />
                        </View>
                        <View style={styles.splitField}>
                          <TextField
                            label="Rejected"
                            placeholder="0"
                            keyboardType="decimal-pad"
                            value={draft.rejected}
                            onChangeText={(value) =>
                              updateDraft(line.material_return_item_id, {
                                rejected: value,
                              })
                            }
                          />
                        </View>
                      </View>

                      <TextField
                        label="Findings"
                        placeholder="Optional inspection findings"
                        value={draft.findings}
                        onChangeText={(value) =>
                          updateDraft(line.material_return_item_id, {
                            findings: value,
                          })
                        }
                        multiline
                      />
                    </View>
                  );
                })}

                <ActionButton
                  label="Save assessment"
                  tone="primary"
                  loading={busy}
                  onPress={() => void submitAssessment()}
                />
              </DetailSection>
            ) : null}

            <DetailSection title="Return details">
              <InfoRow
                label="Returned by"
                value={materialReturn.returned_by?.name ?? '—'}
              />
              <InfoRow
                label="Received by"
                value={materialReturn.received_by?.name ?? '—'}
              />
              <InfoRow
                label="Reason"
                value={materialReturn.reason}
              />
              <InfoRow
                label="Posted"
                value={formatDate(materialReturn.posted_at)}
              />
              <InfoRow
                label="Created"
                value={formatDate(materialReturn.created_at)}
              />
            </DetailSection>

            <DetailSection
              title={`Items (${materialReturn.items.length})`}
            >
              {materialReturn.items.map((item) => (
                <View key={item.id} style={styles.lineCard}>
                  <View style={styles.lineHeader}>
                    <View style={styles.itemCodeBadge}>
                      <Text style={styles.itemCodeText}>
                        {item.item_code ?? '—'}
                      </Text>
                    </View>
                    {item.unit ? (
                      <Text style={styles.unitLabel}>{item.unit}</Text>
                    ) : null}
                  </View>
                  <Text style={styles.lineName}>{item.item_name ?? 'Item'}</Text>
                  <View style={styles.quantityGrid}>
                    <Quantity label="Returned" value={item.returned_quantity} />
                    <Quantity label="Accepted" value={item.accepted_quantity} />
                    <Quantity label="Rejected" value={item.rejected_quantity} />
                    <Quantity
                      label="Condition"
                      value={prettyValue(item.condition)}
                    />
                    {item.batch_number ? (
                      <Quantity label="Batch" value={item.batch_number} />
                    ) : null}
                  </View>
                  {item.assessment ? (
                    <View style={styles.assessmentBox}>
                      <Text style={styles.assessmentTitle}>
                        Assessment · {prettyValue(item.assessment.condition)}
                      </Text>
                      <Text style={styles.lineMeta}>
                        {prettyValue(item.assessment.disposition)} ·
                        accepted {item.assessment.accepted_quantity}, rejected{' '}
                        {item.assessment.rejected_quantity}
                      </Text>
                      {item.assessment.findings ? (
                        <Text style={styles.lineMeta}>
                          {item.assessment.findings}
                        </Text>
                      ) : null}
                      <Text style={styles.lineMeta}>
                        {item.assessment.assessor?.name ?? 'Inspector'} ·{' '}
                        {formatDate(item.assessment.assessed_at)}
                      </Text>
                    </View>
                  ) : null}
                  {item.notes ? (
                    <Text style={styles.lineNote}>{item.notes}</Text>
                  ) : null}
                </View>
              ))}
            </DetailSection>
          </ScrollView>
        )}

        <ReasonDialog
          visible={cancelVisible}
          title="Cancel material return"
          placeholder="Why is this return being cancelled?"
          confirmLabel="Cancel return"
          value={cancelReason}
          onChange={setCancelReason}
          onCancel={() => {
            setCancelVisible(false);
            setCancelReason('');
          }}
          onConfirm={confirmCancel}
          busy={busy}
        />
      </View>
    </SafeAreaView>
  );
}

function Quantity({
  label,
  value,
  emphasis = false,
}: {
  label: string;
  value: string;
  emphasis?: boolean;
}) {
  return (
    <View style={styles.quantityCell}>
      <Text style={styles.quantityLabel}>{label}</Text>
      <Text style={[styles.quantityValue, emphasis && styles.quantityEmphasis]}>
        {value}
      </Text>
    </View>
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
  centered: {
    flex: 1,
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: colors.background,
  },
  loadingText: { marginTop: 12, color: colors.muted, fontSize: 14 },
  content: { paddingBottom: 30 },
  detailHeading: {
    backgroundColor: colors.surface,
    borderColor: colors.border,
    borderWidth: 1,
    borderRadius: 18,
    padding: 18,
    marginTop: 4,
  },
  documentNumber: {
    color: colors.muted,
    fontWeight: '700',
    fontSize: 12,
    letterSpacing: 0.4,
    marginTop: 8,
  },
  detailTitle: { color: colors.ink, fontSize: 20, fontWeight: '800', marginTop: 6 },
  detailSubtitle: { color: colors.muted, fontSize: 13, marginTop: 6 },
  panelHint: { color: colors.muted, fontSize: 12, lineHeight: 18, marginTop: 6 },
  fieldLabel: {
    color: colors.muted,
    fontSize: 11,
    fontWeight: '800',
    textTransform: 'uppercase',
    letterSpacing: 0.5,
    marginTop: 14,
    marginBottom: 7,
  },
  lineCard: {
    backgroundColor: colors.background,
    borderRadius: 13,
    padding: 13,
    marginTop: 10,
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
  lineNote: {
    color: colors.muted,
    fontSize: 11,
    marginTop: 10,
    fontStyle: 'italic',
  },
  quantityGrid: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: 12,
    marginTop: 12,
  },
  quantityCell: { minWidth: 70 },
  quantityLabel: { color: colors.muted, fontSize: 10, fontWeight: '700' },
  quantityValue: { color: colors.ink, fontSize: 13, fontWeight: '700', marginTop: 3 },
  quantityEmphasis: { color: colors.navy, fontWeight: '800' },
  assessmentBox: {
    backgroundColor: colors.navySoft,
    borderRadius: 10,
    padding: 10,
    marginTop: 12,
  },
  assessmentTitle: { color: colors.navy, fontSize: 12, fontWeight: '800' },
  splitFields: { flexDirection: 'row', gap: 10, marginTop: 4 },
  splitField: { flex: 1, minWidth: 0 },
});
