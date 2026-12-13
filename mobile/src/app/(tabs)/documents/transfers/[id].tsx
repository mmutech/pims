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
} from '../../../../components/DistributionUi';
import {
  cancelTransfer,
  dispatchTransfer,
  getTransfer,
  receiveTransfer,
  resolveTransferDiscrepancy,
  submitTransfer,
} from '../../../../api';
import type { TransferDetail } from '../../../../types';
import { colors } from '../../../../theme';

const RESOLUTIONS = [
  { value: 'write_off', label: 'Write off' },
  { value: 'return_to_source', label: 'Return to source' },
  { value: 'claim', label: 'Carrier claim' },
  { value: 'replacement', label: 'Replacement' },
];

export default function TransferDetailScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const transferId = Number(id);
  const isValidId = Number.isInteger(transferId) && transferId > 0;
  const router = useRouter();
  const { width } = useWindowDimensions();
  const horizontalPadding = width >= 900 ? 32 : width >= 600 ? 24 : 12;
  const { token, loading: authLoading, signOut } = useAuth();
  const [transfer, setTransfer] = useState<TransferDetail | null>(null);
  const [message, setMessage] = useState(
    isValidId ? '' : 'This stock transfer link is invalid.',
  );
  const [loading, setLoading] = useState(isValidId);
  const [busy, setBusy] = useState(false);
  const [refreshing, setRefreshing] = useState(false);
  const [panel, setPanel] = useState<'dispatch' | 'receive' | null>(null);
  const [cancelVisible, setCancelVisible] = useState(false);
  const [cancelReason, setCancelReason] = useState('');

  // Dispatch form
  const [dispatchQuantities, setDispatchQuantities] = useState<
    Record<string, string>
  >({});
  const [dispatchBatches, setDispatchBatches] = useState<
    Record<string, string>
  >({});
  const [vehicleNumber, setVehicleNumber] = useState('');
  const [driverName, setDriverName] = useState('');

  // Receive form
  const [selectedDispatchId, setSelectedDispatchId] = useState<string | null>(
    null,
  );
  const [receivedQuantities, setReceivedQuantities] = useState<
    Record<string, string>
  >({});
  const [damagedQuantities, setDamagedQuantities] = useState<
    Record<string, string>
  >({});
  const [missingQuantities, setMissingQuantities] = useState<
    Record<string, string>
  >({});
  const [receiptNotes, setReceiptNotes] = useState('');

  // Discrepancy resolution
  const [resolvingId, setResolvingId] = useState<number | null>(null);
  const [resolution, setResolution] = useState<string | null>(null);
  const [resolutionNotes, setResolutionNotes] = useState('');

  const load = useCallback(async () => {
    if (!token || !isValidId) return;
    try {
      const result = await getTransfer(token, transferId);
      setTransfer(result);
      setMessage('');
    } catch (error) {
      setMessage(errorMessage(error));
    } finally {
      setLoading(false);
    }
  }, [isValidId, transferId, token]);

  useFocusEffect(
    useCallback(() => {
      if (!authLoading) void load();
    }, [authLoading, load]),
  );

  const handleSignOut = async () => {
    await signOut();
    router.replace('/login');
  };

  const run = async (
    action: () => Promise<TransferDetail>,
    success: string,
    closePanel = false,
  ) => {
    setBusy(true);
    setMessage('');
    try {
      const result = await action();
      setTransfer(result);
      setMessage(success);
      if (closePanel) {
        setPanel(null);
      }
    } catch (error) {
      setMessage(errorMessage(error));
    } finally {
      setBusy(false);
    }
  };

  const confirmSubmit = () => {
    if (!token || !transfer) return;
    Alert.alert(
      'Submit transfer?',
      'The transfer goes to the approval flow. You can dispatch stock once it is approved.',
      [
        { text: 'Not now', style: 'cancel' },
        {
          text: 'Submit',
          onPress: () =>
            void run(
              () => submitTransfer(token, transfer.id),
              'Transfer submitted for approval.',
            ),
        },
      ],
    );
  };

  const confirmCancel = () => {
    if (!token || !transfer) return;
    if (cancelReason.trim() === '') {
      setMessage('Enter a cancellation reason.');
      return;
    }
    const reason = cancelReason.trim();
    setCancelVisible(false);
    void run(
      () => cancelTransfer(token, transfer.id, reason),
      'Transfer cancelled.',
    ).finally(() => setCancelReason(''));
  };

  const openDispatch = () => {
    const quantities: Record<string, string> = {};
    const batches: Record<string, string> = {};

    for (const line of transfer?.dispatch_lines ?? []) {
      quantities[String(line.stock_transfer_item_id)] = '';
      batches[String(line.stock_transfer_item_id)] = '';
    }

    setDispatchQuantities(quantities);
    setDispatchBatches(batches);
    setPanel('dispatch');
    setMessage('');
  };

  const submitDispatch = () => {
    if (!token || !transfer) return;

    const lines = (transfer.dispatch_lines ?? [])
      .map((line) => {
        const key = String(line.stock_transfer_item_id);
        const quantity = (dispatchQuantities[key] ?? '').trim();
        const batchId = dispatchBatches[key];

        return {
          line,
          quantity,
          batchId: batchId ? Number(batchId) : undefined,
        };
      })
      .filter((entry) => entry.quantity !== '');

    if (lines.length === 0) {
      setMessage('Enter a dispatch quantity for at least one line.');
      return;
    }

    for (const entry of lines) {
      if (!(Number(entry.quantity) > 0)) {
        setMessage('Dispatch quantities must be greater than zero.');
        return;
      }
      if (Number(entry.quantity) > Number(entry.line.remaining)) {
        setMessage(
          `Quantity for ${entry.line.item_name ?? 'an item'} exceeds the ${entry.line.remaining} still to dispatch.`,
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

    void run(
      () =>
        dispatchTransfer(token, transfer.id, {
          ...(vehicleNumber.trim() !== ''
            ? { vehicle_number: vehicleNumber.trim() }
            : {}),
          ...(driverName.trim() !== ''
            ? { driver_name: driverName.trim() }
            : {}),
          lines: lines.map((entry) => ({
            stock_transfer_item_id: entry.line.stock_transfer_item_id,
            quantity: entry.quantity,
            ...(entry.batchId ? { batch_id: entry.batchId } : {}),
          })),
        }),
      'Stock dispatched.',
      true,
    );
  };

  const openReceive = () => {
    const first = transfer?.receive_dispatches[0];
    setSelectedDispatchId(first ? String(first.id) : null);
    setReceiptNotes('');
    prefillReceipt(first ? String(first.id) : null);
    setPanel('receive');
    setMessage('');
  };

  const prefillReceipt = (dispatchId: string | null) => {
    const dispatch = (transfer?.receive_dispatches ?? []).find(
      (entry) => String(entry.id) === dispatchId,
    );
    const received: Record<string, string> = {};
    const damaged: Record<string, string> = {};
    const missing: Record<string, string> = {};

    for (const line of dispatch?.lines ?? []) {
      received[String(line.dispatch_item_id)] = line.remaining;
      damaged[String(line.dispatch_item_id)] = '';
      missing[String(line.dispatch_item_id)] = '';
    }

    setReceivedQuantities(received);
    setDamagedQuantities(damaged);
    setMissingQuantities(missing);
  };

  const submitReceipt = () => {
    if (!token || !transfer || !selectedDispatchId) return;
    const dispatch = (transfer.receive_dispatches ?? []).find(
      (entry) => String(entry.id) === selectedDispatchId,
    );
    if (!dispatch) return;

    const lines = dispatch.lines.map((line) => {
      const key = String(line.dispatch_item_id);
      const received = (receivedQuantities[key] ?? '').trim() || '0';
      const damaged = (damagedQuantities[key] ?? '').trim() || '0';
      const missing = (missingQuantities[key] ?? '').trim() || '0';

      return {
        dispatch_item_id: line.dispatch_item_id,
        received_quantity: received,
        damaged_quantity: damaged,
        missing_quantity: missing,
      };
    });

    const accounted = lines.some(
      (line) =>
        Number(line.received_quantity) > 0 ||
        Number(line.damaged_quantity) > 0 ||
        Number(line.missing_quantity) > 0,
    );

    if (!accounted) {
      setMessage('Record a received, damaged or missing quantity.');
      return;
    }

    for (const line of lines) {
      const total =
        Number(line.received_quantity) +
        Number(line.damaged_quantity) +
        Number(line.missing_quantity);
      if (total < 0) {
        setMessage('Receipt quantities cannot be negative.');
        return;
      }
      if (
        total >
        Number(
          dispatch.lines.find(
            (entry) => entry.dispatch_item_id === line.dispatch_item_id,
          )?.remaining ?? '0',
        )
      ) {
        setMessage(
          'Received, damaged and missing quantities cannot exceed the quantity outstanding on a dispatch line.',
        );
        return;
      }
    }

    void run(
      () =>
        receiveTransfer(token, transfer.id, {
          dispatch_id: dispatch.id,
          ...(receiptNotes.trim() !== ''
            ? { notes: receiptNotes.trim() }
            : {}),
          lines,
        }),
      'Stock received and reconciled.',
      true,
    );
  };

  const openResolve = (discrepancyId: number) => {
    setResolvingId(discrepancyId);
    setResolution(null);
    setResolutionNotes('');
  };

  const submitResolution = () => {
    if (!token || !transfer || resolvingId === null) return;
    if (!resolution) {
      setMessage('Choose how the discrepancy should be resolved.');
      return;
    }

    void run(
      () =>
        resolveTransferDiscrepancy(
          token,
          transfer.id,
          resolvingId,
          resolution,
          resolutionNotes.trim(),
        ),
      'Discrepancy resolved.',
      false,
    ).finally(() => {
      setResolvingId(null);
      setResolution(null);
      setResolutionNotes('');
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
        <Text style={styles.loadingText}>Loading stock transfer…</Text>
      </View>
    );
  }

  return (
    <SafeAreaView style={styles.safeArea}>
      <View style={[styles.page, { paddingHorizontal: horizontalPadding }]}>
        <DetailTopBar
          title="Stock transfer"
          onBack={() => router.back()}
          onSignOut={() => void handleSignOut()}
        />

        {transfer === null ? (
          <ScrollView contentContainerStyle={styles.content}>
            <EmptyState
              title="Could not open this stock transfer"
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
              <StatusPill status={transfer.status} />
              <Text style={styles.documentNumber}>
                {transfer.document_number}
              </Text>
              <Text style={styles.detailTitle}>
                {transfer.source_warehouse?.name ?? 'Source'} to{' '}
                {transfer.destination_warehouse?.name ?? 'Destination'}
              </Text>
              <Text style={styles.detailSubtitle}>{transfer.reason}</Text>
            </View>

            {message ? <Message text={message} /> : null}

            <ActionRow>
              {transfer.can_submit ? (
                <ActionButton
                  label="Submit"
                  tone="primary"
                  disabled={busy}
                  onPress={confirmSubmit}
                />
              ) : null}
              {transfer.can_dispatch ? (
                <ActionButton
                  label="Dispatch stock"
                  tone="primary"
                  disabled={busy}
                  onPress={openDispatch}
                />
              ) : null}
              {transfer.can_receive ? (
                <ActionButton
                  label="Receive stock"
                  tone="primary"
                  disabled={busy}
                  onPress={openReceive}
                />
              ) : null}
              {transfer.can_cancel ? (
                <ActionButton
                  label="Cancel"
                  tone="danger"
                  disabled={busy}
                  onPress={() => setCancelVisible(true)}
                />
              ) : null}
            </ActionRow>

            {panel === 'dispatch' ? (
              <DetailSection
                title="Dispatch stock"
                action={
                  <ActionButton
                    label="Close"
                    disabled={busy}
                    onPress={() => setPanel(null)}
                  />
                }
              >
                <Text style={styles.panelHint}>
                  Enter the quantity leaving the source warehouse for each line.
                </Text>

                {(transfer.dispatch_lines ?? []).map((line) => {
                  const key = String(line.stock_transfer_item_id);
                  return (
                    <View key={key} style={styles.lineCard}>
                      <View style={styles.lineHeader}>
                        <View style={styles.itemCodeBadge}>
                          <Text style={styles.itemCodeText}>
                            {line.item_code ?? '—'}
                          </Text>
                        </View>
                        <Text style={styles.unitLabel}>{line.unit ?? ''}</Text>
                      </View>
                      <Text style={styles.lineName}>{line.item_name ?? 'Item'}</Text>
                      <Text style={styles.lineMeta}>
                        {line.remaining} remaining to dispatch
                      </Text>
                      <TextField
                        label={`Quantity${line.unit ? ` (${line.unit})` : ''}`}
                        placeholder={`Up to ${line.remaining}`}
                        keyboardType="decimal-pad"
                        value={dispatchQuantities[key] ?? ''}
                        onChangeText={(value) =>
                          setDispatchQuantities((current) => ({
                            ...current,
                            [key]: value,
                          }))
                        }
                      />
                      {line.requires_batch ? (
                        <>
                          <Text style={styles.fieldLabel}>Batch</Text>
                          {line.batches.length === 0 ? (
                            <Text style={styles.panelHint}>
                              No batch stock is available at the source warehouse.
                            </Text>
                          ) : (
                            <ChoiceChips
                              options={line.batches.map((batch) => ({
                                value: String(batch.id),
                                label: batch.label,
                              }))}
                              value={dispatchBatches[key] || null}
                              onChange={(value) =>
                                setDispatchBatches((current) => ({
                                  ...current,
                                  [key]: value ?? '',
                                }))
                              }
                            />
                          )}
                        </>
                      ) : null}
                    </View>
                  );
                })}

                <TextField
                  label="Vehicle number"
                  placeholder="Optional"
                  value={vehicleNumber}
                  onChangeText={setVehicleNumber}
                />
                <TextField
                  label="Driver name"
                  placeholder="Optional"
                  value={driverName}
                  onChangeText={setDriverName}
                />

                <ActionButton
                  label="Confirm dispatch"
                  tone="primary"
                  loading={busy}
                  onPress={submitDispatch}
                />
              </DetailSection>
            ) : null}

            {panel === 'receive' ? (
              <DetailSection
                title="Receive stock"
                action={
                  <ActionButton
                    label="Close"
                    disabled={busy}
                    onPress={() => setPanel(null)}
                  />
                }
              >
                {(transfer.receive_dispatches ?? []).length === 0 ? (
                  <Text style={styles.panelHint}>
                    No posted dispatches are waiting to be received.
                  </Text>
                ) : (
                  <>
                    <Text style={styles.fieldLabel}>Dispatch</Text>
                    <ChoiceChips
                      options={transfer.receive_dispatches.map((dispatch) => ({
                        value: String(dispatch.id),
                        label: dispatch.document_number,
                      }))}
                      value={selectedDispatchId}
                      onChange={(value) => {
                        setSelectedDispatchId(value);
                        prefillReceipt(value);
                      }}
                    />

                    {transfer.receive_dispatches
                      .filter(
                        (dispatch) =>
                          String(dispatch.id) === selectedDispatchId,
                      )
                      .map((dispatch) => (
                        <View key={dispatch.id}>
                          {dispatch.vehicle_number ? (
                            <Text style={styles.lineMeta}>
                              Vehicle {dispatch.vehicle_number}
                              {dispatch.driver_name
                                ? ` · ${dispatch.driver_name}`
                                : ''}
                            </Text>
                          ) : null}

                          {dispatch.lines.map((line) => {
                            const key = String(line.dispatch_item_id);
                            return (
                              <View key={key} style={styles.lineCard}>
                                <View style={styles.lineHeader}>
                                  <View style={styles.itemCodeBadge}>
                                    <Text style={styles.itemCodeText}>
                                      {line.item_code ?? '—'}
                                    </Text>
                                  </View>
                                  <Text style={styles.unitLabel}>
                                    {line.unit ?? ''}
                                  </Text>
                                </View>
                                <Text style={styles.lineName}>
                                  {line.item_name ?? 'Item'}
                                </Text>
                                <Text style={styles.lineMeta}>
                                  {line.remaining} remaining on this dispatch
                                </Text>
                                <TextField
                                  label="Received"
                                  placeholder={line.remaining}
                                  keyboardType="decimal-pad"
                                  value={receivedQuantities[key] ?? ''}
                                  onChangeText={(value) =>
                                    setReceivedQuantities((current) => ({
                                      ...current,
                                      [key]: value,
                                    }))
                                  }
                                />
                                <View style={styles.splitFields}>
                                  <View style={styles.splitField}>
                                    <TextField
                                      label="Damaged"
                                      placeholder="0"
                                      keyboardType="decimal-pad"
                                      value={damagedQuantities[key] ?? ''}
                                      onChangeText={(value) =>
                                        setDamagedQuantities((current) => ({
                                          ...current,
                                          [key]: value,
                                        }))
                                      }
                                    />
                                  </View>
                                  <View style={styles.splitField}>
                                    <TextField
                                      label="Missing"
                                      placeholder="0"
                                      keyboardType="decimal-pad"
                                      value={missingQuantities[key] ?? ''}
                                      onChangeText={(value) =>
                                        setMissingQuantities((current) => ({
                                          ...current,
                                          [key]: value,
                                        }))
                                      }
                                    />
                                  </View>
                                </View>
                              </View>
                            );
                          })}
                        </View>
                      ))}

                    <TextField
                      label="Receipt notes"
                      placeholder="Optional notes about the delivery"
                      value={receiptNotes}
                      onChangeText={setReceiptNotes}
                      multiline
                    />

                    <ActionButton
                      label="Confirm receipt"
                      tone="primary"
                      loading={busy}
                      onPress={submitReceipt}
                    />
                  </>
                )}
              </DetailSection>
            ) : null}

            <DetailSection title="Transfer details">
              <InfoRow
                label="Requested by"
                value={transfer.requester?.name ?? '—'}
              />
              <InfoRow
                label="Required by"
                value={formatDate(transfer.required_by)}
              />
              <InfoRow
                label="Approved by"
                value={
                  transfer.approved_by
                    ? `${transfer.approved_by.name} · ${formatDate(
                        transfer.approved_at,
                      )}`
                    : '—'
                }
              />
              <InfoRow
                label="Completed"
                value={formatDate(transfer.completed_at)}
              />
              {transfer.cancellation_reason ? (
                <InfoRow
                  label="Cancellation reason"
                  value={transfer.cancellation_reason}
                />
              ) : null}
            </DetailSection>

            <DetailSection title={`Items (${transfer.items.length})`}>
              {transfer.items.map((item) => (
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
                    <Quantity label="Dispatched" value={item.dispatched_quantity} />
                    <Quantity label="Received" value={item.received_quantity} />
                    <Quantity
                      label="Variance"
                      value={item.variance_quantity}
                      emphasis={Number(item.variance_quantity) !== 0}
                    />
                  </View>
                </View>
              ))}
            </DetailSection>

            {transfer.dispatches.length > 0 ? (
              <DetailSection title="Dispatches">
                {transfer.dispatches.map((dispatch) => (
                  <View key={dispatch.id} style={styles.lineCard}>
                    <View style={styles.lineHeader}>
                      <Text style={styles.linkTitle}>
                        {dispatch.document_number}
                      </Text>
                      <StatusPill status={dispatch.status} />
                    </View>
                    <Text style={styles.lineMeta}>
                      {formatDate(dispatch.dispatched_at)}
                      {dispatch.vehicle_number
                        ? ` · ${dispatch.vehicle_number}`
                        : ''}
                      {dispatch.dispatched_by
                        ? ` · ${dispatch.dispatched_by.name}`
                        : ''}
                    </Text>
                    {dispatch.items.map((item) => (
                      <View key={item.id} style={styles.dispatchLine}>
                        <Text style={styles.dispatchLineName}>
                          {item.item_name ?? 'Item'}
                        </Text>
                        <Text style={styles.dispatchLineMeta}>
                          {item.quantity} sent · {item.received_quantity} received
                          {item.remaining !== '0'
                            ? ` · ${item.remaining} outstanding`
                            : ''}
                        </Text>
                      </View>
                    ))}
                  </View>
                ))}
              </DetailSection>
            ) : null}

            {transfer.receipts.length > 0 ? (
              <DetailSection title="Receipts">
                {transfer.receipts.map((receipt) => (
                  <View key={receipt.id} style={styles.linkRow}>
                    <View style={styles.linkCopy}>
                      <Text style={styles.linkTitle}>
                        {receipt.document_number}
                      </Text>
                      <Text style={styles.linkSubtitle}>
                        {formatDate(receipt.received_at)}
                        {receipt.received_by
                          ? ` · ${receipt.received_by.name}`
                          : ''}
                      </Text>
                      {receipt.notes ? (
                        <Text style={styles.lineMeta}>{receipt.notes}</Text>
                      ) : null}
                    </View>
                  </View>
                ))}
              </DetailSection>
            ) : null}

            {transfer.discrepancies.length > 0 ? (
              <DetailSection title="Discrepancies">
                {transfer.discrepancies.map((discrepancy) => (
                  <View key={discrepancy.id} style={styles.lineCard}>
                    <View style={styles.lineHeader}>
                      <Text style={styles.linkTitle}>
                        {discrepancy.item_name ?? 'Dispatch line'}
                      </Text>
                      <StatusPill status={discrepancy.resolution} />
                    </View>
                    <Text style={styles.lineMeta}>
                      {prettyValue(discrepancy.variance_type)} ·{' '}
                      {discrepancy.quantity}
                    </Text>
                    {discrepancy.notes ? (
                      <Text style={styles.lineMeta}>{discrepancy.notes}</Text>
                    ) : null}
                    {discrepancy.resolved_by ? (
                      <Text style={styles.lineMeta}>
                        Resolved by {discrepancy.resolved_by.name} ·{' '}
                        {formatDate(discrepancy.resolved_at)}
                      </Text>
                    ) : null}

                    {discrepancy.resolution === 'pending' ? (
                      resolvingId === discrepancy.id ? (
                        <View style={styles.resolveBox}>
                          <Text style={styles.fieldLabel}>Resolution</Text>
                          <ChoiceChips
                            options={RESOLUTIONS}
                            value={resolution}
                            onChange={setResolution}
                          />
                          <TextField
                            label="Notes"
                            placeholder="Optional resolution notes"
                            value={resolutionNotes}
                            onChangeText={setResolutionNotes}
                            multiline
                          />
                          <ActionRow>
                            <ActionButton
                              label="Cancel"
                              disabled={busy}
                              onPress={() => {
                                setResolvingId(null);
                                setResolution(null);
                                setResolutionNotes('');
                              }}
                            />
                            <ActionButton
                              label="Resolve"
                              tone="primary"
                              loading={busy}
                              onPress={submitResolution}
                            />
                          </ActionRow>
                        </View>
                      ) : (
                        <ActionButton
                          label="Resolve discrepancy"
                          disabled={busy}
                          onPress={() => openResolve(discrepancy.id)}
                        />
                      )
                    ) : null}
                  </View>
                ))}
              </DetailSection>
            ) : null}
          </ScrollView>
        )}

        <ReasonDialog
          visible={cancelVisible}
          title="Cancel stock transfer"
          placeholder="Why is this transfer being cancelled?"
          confirmLabel="Cancel transfer"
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
    gap: 8,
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
  splitFields: { flexDirection: 'row', gap: 10 },
  splitField: { flex: 1, minWidth: 0 },
  quantityGrid: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: 12,
    marginTop: 12,
  },
  quantityCell: { minWidth: 70 },
  quantityLabel: { color: colors.muted, fontSize: 10, fontWeight: '700' },
  quantityValue: { color: colors.ink, fontSize: 13, fontWeight: '700', marginTop: 3 },
  quantityEmphasis: { color: colors.red, fontWeight: '800' },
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
  dispatchLine: {
    paddingVertical: 8,
    borderBottomWidth: 1,
    borderBottomColor: colors.border,
  },
  dispatchLineName: { color: colors.ink, fontSize: 12, fontWeight: '700' },
  dispatchLineMeta: { color: colors.muted, fontSize: 11, marginTop: 2 },
  resolveBox: { marginTop: 10 },
});
