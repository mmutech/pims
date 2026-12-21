import { useCallback, useState } from 'react';
import { useFocusEffect, useLocalSearchParams, useRouter } from 'expo-router';
import {
  ActivityIndicator,
  Alert,
  Pressable,
  RefreshControl,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  useWindowDimensions,
  View,
} from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { useAuth } from '../../../auth/AuthProvider';
import { Message, StatusPill } from '../../../components/CountUi';
import {
  ActionButton,
  ActionRow,
  DetailSection,
  DetailTopBar,
  EmptyState,
  InfoRow,
  ReasonDialog,
  formatDate,
  prettyValue,
  route,
} from '../../../components/DistributionUi';
import {
  assignRequisitionWarehouse,
  cancelRequisition,
  getRequisition,
  reserveRequisition,
  submitRequisition,
} from '../../../api';
import type { RequisitionDetail } from '../../../types';
import { colors } from '../../../theme';

export default function RequisitionDetailScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const requisitionId = Number(id);
  const isValidId = Number.isInteger(requisitionId) && requisitionId > 0;
  const router = useRouter();
  const { width } = useWindowDimensions();
  const horizontalPadding = width >= 900 ? 32 : width >= 600 ? 24 : 12;
  const { token, loading: authLoading } = useAuth();
  const [requisition, setRequisition] = useState<RequisitionDetail | null>(null);
  const [message, setMessage] = useState(
    isValidId ? '' : 'This requisition link is invalid.',
  );
  const [loading, setLoading] = useState(isValidId);
  const [busy, setBusy] = useState(false);
  const [refreshing, setRefreshing] = useState(false);
  const [cancelVisible, setCancelVisible] = useState(false);
  const [cancelReason, setCancelReason] = useState('');
  const [selectedWarehouses, setSelectedWarehouses] = useState<
    Record<number, boolean>
  >({});
  const [allocations, setAllocations] = useState<
    Record<number, Record<number, string>>
  >({});

  const load = useCallback(async () => {
    if (!token || !isValidId) return;
    try {
      const result = await getRequisition(token, requisitionId);
      setRequisition(result);
      setSelectedWarehouses({});
      setAllocations({});
      setMessage('');
    } catch (error) {
      setMessage(errorMessage(error));
    } finally {
      setLoading(false);
    }
  }, [isValidId, requisitionId, token]);

  useFocusEffect(
    useCallback(() => {
      if (!authLoading) void load();
    }, [authLoading, load]),
  );

  const run = async (action: () => Promise<RequisitionDetail>, success: string) => {
    setBusy(true);
    setMessage('');
    try {
      const result = await action();
      setRequisition(result);
      setMessage(success);
    } catch (error) {
      setMessage(errorMessage(error));
    } finally {
      setBusy(false);
    }
  };

  const confirmSubmit = () => {
    Alert.alert(
      'Submit requisition?',
      'The requisition will go to the approval flow and can no longer be edited from the mobile app.',
      [
        { text: 'Not now', style: 'cancel' },
        {
          text: 'Submit',
          onPress: () => {
            if (!token || !requisition) return;
            void run(
              () => submitRequisition(token, requisition.id),
              'Requisition submitted for approval.',
            );
          },
        },
      ],
    );
  };

  const confirmReserve = () => {
    Alert.alert(
      'Reserve stock?',
      'Available stock at the destination warehouse will be reserved for this requisition.',
      [
        { text: 'Not now', style: 'cancel' },
        {
          text: 'Reserve',
          onPress: () => {
            if (!token || !requisition) return;
            void run(
              () => reserveRequisition(token, requisition.id),
              'Stock reserved for this requisition.',
            );
          },
        },
      ],
    );
  };

  const confirmCancel = () => {
    if (!token || !requisition) return;
    if (cancelReason.trim() === '') {
      setMessage('Enter a cancellation reason.');
      return;
    }
    const reason = cancelReason.trim();
    setCancelVisible(false);
    void run(
      () => cancelRequisition(token, requisition.id, reason),
      'Requisition cancelled.',
    ).finally(() => setCancelReason(''));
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
        <Text style={styles.loadingText}>Loading requisition…</Text>
      </View>
    );
  }

  return (
    <SafeAreaView style={styles.safeArea}>
      <View style={[styles.page, { paddingHorizontal: horizontalPadding }]}>
        <DetailTopBar
          title="Requisition"
          onBack={() => router.back()}
        />

        {requisition === null ? (
          <ScrollView contentContainerStyle={styles.content}>
            <EmptyState
              title="Could not open this requisition"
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
              <StatusPill status={requisition.status} />
              <Text style={styles.documentNumber}>
                {requisition.document_number}
              </Text>
              <Text style={styles.detailTitle}>{requisition.purpose}</Text>
              {requisition.can_view_destination_warehouse ? (
                <Text style={styles.detailSubtitle}>
                  {requisition.destinations.length > 0
                    ? requisition.destinations
                        .map((d) => d.warehouse?.name)
                        .filter(Boolean)
                        .join(', ')
                    : (requisition.destination_warehouse?.name ??
                      'Destination warehouse pending assignment')}
                </Text>
              ) : null}
            </View>

            {message ? <Message text={message} /> : null}

            <ActionRow>
              {requisition.can_submit ? (
                <ActionButton
                  label="Submit"
                  tone="primary"
                  disabled={busy}
                  onPress={confirmSubmit}
                />
              ) : null}
              {requisition.can_reserve ? (
                <ActionButton
                  label="Reserve stock"
                  tone="primary"
                  disabled={busy}
                  onPress={confirmReserve}
                />
              ) : null}
              {requisition.can_create_issue ? (
                <ActionButton
                  label="Create stock issue"
                  disabled={busy}
                  onPress={() =>
                    router.push(
                      route(
                        `/documents/issues/new?requisition=${requisition.id}`,
                      ),
                    )
                  }
                />
              ) : null}
              {requisition.can_cancel ? (
                <ActionButton
                  label="Cancel"
                  tone="danger"
                  disabled={busy}
                  onPress={() => setCancelVisible(true)}
                />
              ) : null}
            </ActionRow>

            <DetailSection title="Request details">
              <InfoRow
                label="Department"
                value={requisition.requesting_department?.name ?? '—'}
              />
              {requisition.can_view_destination_warehouse ? (
                <InfoRow
                  label="Destination warehouse(s)"
                  value={
                    requisition.destinations.length > 0
                      ? requisition.destinations
                          .map(
                            (d) =>
                              `${d.warehouse?.name ?? 'Warehouse'} (${d.allocated_quantity})`,
                          )
                          .join(', ')
                      : (requisition.destination_warehouse?.name ??
                        'Pending inventory officer assignment')
                  }
                />
              ) : null}
              <InfoRow
                label="Requested by"
                value={requisition.requester?.name ?? '—'}
              />
              <InfoRow
                label="Priority"
                value={prettyValue(requisition.priority)}
              />
              <InfoRow
                label="Required by"
                value={formatDate(requisition.required_by)}
              />
              <InfoRow label="Project" value={requisition.project?.name ?? '—'} />
              <InfoRow
                label="Cost centre"
                value={requisition.cost_center?.name ?? '—'}
              />
              <InfoRow
                label="Approved by"
                value={
                  requisition.approved_by
                    ? `${requisition.approved_by.name} · ${formatDate(
                        requisition.approved_at,
                      )}`
                    : '—'
                }
              />
              {requisition.cancellation_reason ? (
                <InfoRow
                  label="Cancellation reason"
                  value={requisition.cancellation_reason}
                />
              ) : null}
            </DetailSection>

            {requisition.can_assign_warehouse ? (
              <DetailSection title={requisition.status === 'submitted' ? 'Issuing store (required before approval)' : 'Destination warehouses & quantities'}>
                {requisition.status === 'submitted' ? (
                  <Text style={styles.lineNote}>
                    Select the store(s) that will issue the items and the quantity to provide from each. Saving automatically reserves the selected quantities from available stock.
                  </Text>
                ) : null}
                {requisition.available_destinations.length === 0 ? (
                  <Text style={styles.lineNote}>
                    No active warehouses with operate access are available.
                  </Text>
                ) : (
                  <>
                    {requisition.available_destinations.map((option) => {
                      const whId = option.warehouse_id;
                      const active = Boolean(selectedWarehouses[whId]);
                      const toggleWarehouse = () => {
                        if (
                          option.already_assigned ||
                          option.matched_items_count === 0
                        ) {
                          return;
                        }
                        if (active) {
                          setSelectedWarehouses((prev) => ({
                            ...prev,
                            [whId]: false,
                          }));
                          return;
                        }
                        const suggested: Record<number, string> = {};
                        for (const line of option.items) {
                          let usedElsewhere = 0;
                          for (const [otherId, isOn] of Object.entries(
                            selectedWarehouses,
                          )) {
                            if (!isOn || Number(otherId) === whId) continue;
                            const val = Number(
                              allocations[Number(otherId)]?.[
                                line.material_requisition_item_id
                              ] ?? '0',
                            );
                            if (Number.isFinite(val) && val > 0) {
                              usedElsewhere += val;
                            }
                          }
                          const remaining = Math.max(
                            0,
                            Number(line.required_quantity) - usedElsewhere,
                          );
                          const avail = Number(line.available_quantity);
                          const qty = Math.min(avail, remaining);
                          suggested[line.material_requisition_item_id] =
                            qty > 0 ? String(qty) : '0';
                        }
                        setAllocations((prev) => ({
                          ...prev,
                          [whId]: suggested,
                        }));
                        setSelectedWarehouses((prev) => ({
                          ...prev,
                          [whId]: true,
                        }));
                      };

                      return (
                        <View
                          key={whId}
                          style={[
                            styles.lineCard,
                            active && styles.selectedWarehouseCard,
                          ]}
                        >
                          <Pressable
                            accessibilityRole="checkbox"
                            accessibilityState={{ checked: active }}
                            onPress={toggleWarehouse}
                            style={styles.lineHeader}
                          >
                            <Text style={styles.linkTitle}>
                              {active ? '☑ ' : '☐ '}
                              {option.name}
                            </Text>
                            <Text style={styles.unitLabel}>
                              {option.already_assigned
                                ? 'Already issued'
                                : option.fulfillment_status === 'full'
                                  ? 'Full stock'
                                  : option.fulfillment_status === 'partial'
                                    ? 'Partial stock'
                                    : 'No stock'}
                            </Text>
                          </Pressable>
                          {option.items.map((line) => (
                            <View key={line.item_id} style={styles.allocRow}>
                              <Text style={styles.linkSubtitle}>
                                {line.item_code} ({line.item_name}):{' '}
                                {line.available_quantity} /{' '}
                                {line.required_quantity} {line.unit}
                              </Text>
                              {active && Number(line.available_quantity) > 0 ? (
                                <TextInput
                                  keyboardType="decimal-pad"
                                  placeholder="0"
                                  value={
                                    allocations[whId]?.[
                                      line.material_requisition_item_id
                                    ] ?? ''
                                  }
                                  onChangeText={(value) =>
                                    setAllocations((prev) => ({
                                      ...prev,
                                      [whId]: {
                                        ...(prev[whId] ?? {}),
                                        [line.material_requisition_item_id]:
                                          value,
                                      },
                                    }))
                                  }
                                  style={styles.qtyInput}
                                />
                              ) : null}
                            </View>
                          ))}
                        </View>
                      );
                    })}
                    <View style={styles.assignButtonWrap}>
                      <ActionButton
                        label={requisition.status === 'submitted' ? 'Save issuing store & reserve stock' : 'Assign destinations & create issues'}
                        tone="primary"
                        disabled={
                          busy ||
                          !Object.values(selectedWarehouses).some(Boolean)
                        }
                        onPress={() => {
                          if (!token || !requisition) return;
                          const payload = Object.entries(selectedWarehouses)
                            .filter(([, isOn]) => isOn)
                            .map(([whKey]) => {
                              const whId = Number(whKey);
                              const itemMap = allocations[whId] ?? {};
                              return {
                                warehouse_id: whId,
                                items: Object.entries(itemMap).map(
                                  ([reqItemId, quantity]) => ({
                                    material_requisition_item_id:
                                      Number(reqItemId),
                                    quantity: quantity.trim() || '0',
                                  }),
                                ),
                              };
                            });

                          void run(
                            () =>
                              assignRequisitionWarehouse(
                                token,
                                requisition.id,
                                payload,
                              ),
                            requisition.status === 'submitted'
                              ? 'Issuing store selected and stock reserved.'
                              : 'Destination(s) assigned and draft stock issue(s) created.',
                          );
                        }}
                      />
                    </View>
                  </>
                )}
              </DetailSection>
            ) : null}

            <DetailSection title={`Items (${requisition.items.length})`}>
              {requisition.items.map((item) => (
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
                    <Quantity label="Requested" value={item.requested_quantity} />
                    <Quantity label="Approved" value={item.approved_quantity} />
                    <Quantity label="Reserved" value={item.reserved_quantity} />
                    <Quantity label="Issued" value={item.issued_quantity} />
                    <Quantity
                      label="Outstanding"
                      value={item.outstanding_quantity}
                      emphasis
                    />
                  </View>
                  {item.notes ? (
                    <Text style={styles.lineNote}>{item.notes}</Text>
                  ) : null}
                </View>
              ))}
            </DetailSection>

            {requisition.issues.length > 0 ? (
              <DetailSection title="Stock issues">
                {requisition.issues.map((issue) => (
                  <Pressable
                    key={issue.id}
                    accessibilityRole="button"
                    onPress={() =>
                      router.push(route(`/documents/issues/${issue.id}`))
                    }
                    style={({ pressed }) => [
                      styles.linkRow,
                      pressed && styles.pressed,
                    ]}
                  >
                    <View style={styles.linkCopy}>
                      <Text style={styles.linkTitle}>
                        {issue.document_number}
                      </Text>
                      <Text style={styles.linkSubtitle}>
                        {formatDate(issue.issue_date)} ·{' '}
                        {prettyValue(issue.status)}
                        {issue.warehouse ? ` · ${issue.warehouse.name}` : ''}
                      </Text>
                    </View>
                    <Text style={styles.linkAction}>Open →</Text>
                  </Pressable>
                ))}
              </DetailSection>
            ) : null}
          </ScrollView>
        )}

        <ReasonDialog
          visible={cancelVisible}
          title="Cancel requisition"
          placeholder="Why is this requisition being cancelled?"
          confirmLabel="Cancel requisition"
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
  selectedWarehouseCard: {
    borderWidth: 1.5,
    borderColor: colors.navy,
  },
  assignButtonWrap: {
    marginTop: 12,
  },
  allocRow: {
    marginTop: 8,
    flexDirection: 'column',
    alignItems: 'center',
    justifyContent: 'space-between',
    gap: 8,
  },
  qtyInput: {
    width: 78,
    minHeight: 36,
    borderRadius: 8,
    borderWidth: 1,
    borderColor: colors.border,
    backgroundColor: colors.surface,
    paddingHorizontal: 10,
    paddingVertical: 4,
    fontSize: 13,
    color: colors.ink,
    textAlign: 'right',
  },
  quantityGrid: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: 12,
    marginTop: 12,
  },
  quantityCell: { minWidth: 74 },
  quantityLabel: { color: colors.muted, fontSize: 10, fontWeight: '700' },
  quantityValue: { color: colors.ink, fontSize: 13, fontWeight: '700', marginTop: 3 },
  quantityEmphasis: { color: colors.navy, fontWeight: '800' },
  lineNote: { color: colors.muted, fontSize: 11, marginTop: 10, fontStyle: 'italic' },
  linkRow: {
    flexDirection: 'row',
    alignItems: 'center',
    paddingVertical: 10,
    borderBottomWidth: 1,
    borderBottomColor: colors.border,
  },
  linkCopy: { flex: 1 },
  linkTitle: { color: colors.ink, fontSize: 13, fontWeight: '700' },
  linkSubtitle: { color: colors.muted, fontSize: 11, marginTop: 3 },
  linkAction: { color: colors.navy, fontSize: 12, fontWeight: '800' },
  pressed: { opacity: 0.7 },
});