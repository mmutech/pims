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
  DetailSection,
  DetailTopBar,
  EmptyState,
  InfoRow,
  ReasonDialog,
  formatDate,
  route,
} from '../../../../components/DistributionUi';
import {
  acknowledgeIssue,
  cancelIssue,
  getIssue,
  postIssue,
  reverseIssue,
} from '../../../../api';
import type { IssueDetail } from '../../../../types';
import { colors } from '../../../../theme';

type DialogKind = 'reverse' | 'cancel' | 'acknowledge' | null;

export default function IssueDetailScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const issueId = Number(id);
  const isValidId = Number.isInteger(issueId) && issueId > 0;
  const router = useRouter();
  const { width } = useWindowDimensions();
  const horizontalPadding = width >= 900 ? 32 : width >= 600 ? 24 : 12;
  const { token, loading: authLoading, signOut } = useAuth();
  const [issue, setIssue] = useState<IssueDetail | null>(null);
  const [message, setMessage] = useState(
    isValidId ? '' : 'This stock issue link is invalid.',
  );
  const [loading, setLoading] = useState(isValidId);
  const [busy, setBusy] = useState(false);
  const [refreshing, setRefreshing] = useState(false);
  const [dialog, setDialog] = useState<DialogKind>(null);
  const [dialogValue, setDialogValue] = useState('');

  const load = useCallback(async () => {
    if (!token || !isValidId) return;
    try {
      const result = await getIssue(token, issueId);
      setIssue(result);
      setMessage('');
    } catch (error) {
      setMessage(errorMessage(error));
    } finally {
      setLoading(false);
    }
  }, [isValidId, issueId, token]);

  useFocusEffect(
    useCallback(() => {
      if (!authLoading) void load();
    }, [authLoading, load]),
  );

  const handleSignOut = async () => {
    await signOut();
    router.replace('/login');
  };

  const run = async (action: () => Promise<IssueDetail>, success: string) => {
    setBusy(true);
    setMessage('');
    try {
      const result = await action();
      setIssue(result);
      setMessage(success);
    } catch (error) {
      setMessage(errorMessage(error));
    } finally {
      setBusy(false);
    }
  };

  const confirmPost = () => {
    if (!token || !issue) return;
    Alert.alert(
      'Post stock issue?',
      'Stock leaves the warehouse when the issue is posted. This cannot be undone except by a reversal.',
      [
        { text: 'Not now', style: 'cancel' },
        {
          text: 'Post issue',
          onPress: () =>
            void run(
              () => postIssue(token, issue.id),
              'Stock issue posted.',
            ),
        },
      ],
    );
  };

  const closeDialog = () => {
    setDialog(null);
    setDialogValue('');
  };

  const submitDialog = () => {
    if (!token || !issue || dialog === null) return;
    const value = dialogValue.trim();

    if (dialog !== 'acknowledge' && value === '') {
      setMessage('Enter a reason before continuing.');
      return;
    }

    const id = issue.id;
    setDialog(null);

    if (dialog === 'reverse') {
      void run(
        () => reverseIssue(token, id, value),
        'Issue reversed and stock restored.',
      );
    } else if (dialog === 'cancel') {
      void run(() => cancelIssue(token, id, value), 'Issue cancelled.');
    } else {
      void run(
        () => acknowledgeIssue(token, id, value),
        'Receipt acknowledged.',
      );
    }

    setDialogValue('');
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
        <Text style={styles.loadingText}>Loading stock issue…</Text>
      </View>
    );
  }

  return (
    <SafeAreaView style={styles.safeArea}>
      <View style={[styles.page, { paddingHorizontal: horizontalPadding }]}>
        <DetailTopBar
          title="Stock issue"
          onBack={() => router.back()}
          onSignOut={() => void handleSignOut()}
        />

        {issue === null ? (
          <ScrollView contentContainerStyle={styles.content}>
            <EmptyState
              title="Could not open this stock issue"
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
              <StatusPill status={issue.status} />
              <Text style={styles.documentNumber}>
                {issue.document_number}
              </Text>
              <Text style={styles.detailTitle}>
                {issue.warehouse?.name ?? 'Issuing warehouse'}
              </Text>
              <Text style={styles.detailSubtitle}>
                {issue.issued_to
                  ? `Issued to ${issue.issued_to.name}`
                  : 'Recipient pending'}
                {issue.requisition
                  ? ` · ${issue.requisition.document_number}`
                  : ''}
              </Text>
            </View>

            {message ? <Message text={message} /> : null}

            <ActionRow>
              {issue.can_post ? (
                <ActionButton
                  label="Post issue"
                  tone="primary"
                  disabled={busy}
                  onPress={confirmPost}
                />
              ) : null}
              {issue.can_acknowledge ? (
                <ActionButton
                  label="Acknowledge"
                  tone="primary"
                  disabled={busy}
                  onPress={() => {
                    setDialogValue('');
                    setDialog('acknowledge');
                  }}
                />
              ) : null}
              {issue.status === 'posted' ? (
                <ActionButton
                  label="Create return"
                  disabled={busy}
                  onPress={() =>
                    router.push(
                      route(`/documents/returns/new?issue=${issue.id}`),
                    )
                  }
                />
              ) : null}
              {issue.can_reverse ? (
                <ActionButton
                  label="Reverse"
                  tone="danger"
                  disabled={busy}
                  onPress={() => {
                    setDialogValue('');
                    setDialog('reverse');
                  }}
                />
              ) : null}
              {issue.can_cancel ? (
                <ActionButton
                  label="Cancel"
                  tone="danger"
                  disabled={busy}
                  onPress={() => {
                    setDialogValue('');
                    setDialog('cancel');
                  }}
                />
              ) : null}
            </ActionRow>

            <DetailSection title="Issue details">
              <InfoRow
                label="Issue date"
                value={formatDate(issue.issue_date)}
              />
              <InfoRow
                label="Issued by"
                value={issue.issued_by?.name ?? '—'}
              />
              <InfoRow
                label="Posted by"
                value={
                  issue.posted_by
                    ? `${issue.posted_by.name} · ${formatDate(issue.posted_at)}`
                    : '—'
                }
              />
              {issue.requisition ? (
                <InfoRow
                  label="Requisition"
                  value={issue.requisition.document_number}
                />
              ) : null}
              <InfoRow
                label="Acknowledged"
                value={issue.acknowledged ? 'Yes' : 'No'}
              />
              {issue.reversal_reason ? (
                <InfoRow
                  label="Reversal reason"
                  value={issue.reversal_reason}
                />
              ) : null}
              {issue.cancellation_reason ? (
                <InfoRow
                  label="Cancellation reason"
                  value={issue.cancellation_reason}
                />
              ) : null}
            </DetailSection>

            {issue.acknowledgement ? (
              <DetailSection title="Acknowledgement">
                <InfoRow
                  label="By"
                  value={
                    issue.acknowledgement.acknowledged_by?.name ?? '—'
                  }
                />
                <InfoRow
                  label="When"
                  value={formatDate(issue.acknowledgement.acknowledged_at)}
                />
                {issue.acknowledgement.comment ? (
                  <InfoRow
                    label="Comment"
                    value={issue.acknowledgement.comment}
                  />
                ) : null}
              </DetailSection>
            ) : null}

            <DetailSection title={`Items (${issue.items.length})`}>
              {issue.items.map((item) => (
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
                    <Quantity label="Issued" value={item.quantity} emphasis />
                    {item.batch_number ? (
                      <Quantity label="Batch" value={item.batch_number} />
                    ) : null}
                    {item.location ? (
                      <Quantity label="Location" value={item.location} />
                    ) : null}
                  </View>
                </View>
              ))}
            </DetailSection>
          </ScrollView>
        )}

        <ReasonDialog
          visible={dialog !== null}
          title={
            dialog === 'reverse'
              ? 'Reverse stock issue'
              : dialog === 'cancel'
                ? 'Cancel stock issue'
                : 'Acknowledge receipt'
          }
          placeholder={
            dialog === 'acknowledge'
              ? 'Optional comment about the material received'
              : 'Explain why this action is required'
          }
          confirmLabel={
            dialog === 'reverse'
              ? 'Reverse issue'
              : dialog === 'cancel'
                ? 'Cancel issue'
                : 'Acknowledge'
          }
          value={dialogValue}
          onChange={setDialogValue}
          onCancel={closeDialog}
          onConfirm={submitDialog}
          busy={busy}
          required={dialog !== 'acknowledge'}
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
});
