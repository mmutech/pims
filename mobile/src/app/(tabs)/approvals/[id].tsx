import { useCallback, useState } from 'react';
import {
  Redirect,
  useFocusEffect,
  useLocalSearchParams,
  useRouter,
} from 'expo-router';
import {
  ActivityIndicator,
  Alert,
  Pressable,
  RefreshControl,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  View,
} from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import {
  ArrowLeft,
  Check,
  RotateCcw,
  X,
} from 'lucide-react-native';
import { useAuth } from '../../../auth/AuthProvider';
import { Message, StatusPill } from '../../../components/CountUi';
import { actOnApproval, getApproval } from '../../../api';
import type { ApprovalActionType, ApprovalDetail } from '../../../types';
import { colors } from '../../../theme';

const ACTION_LABELS: Record<ApprovalActionType, string> = {
  approve: 'Approve',
  reject: 'Reject',
  return: 'Return for correction',
};

export default function ApprovalDetailScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const router = useRouter();
  const { token, loading: authLoading } = useAuth();
  const approvalId = Number(id);
  const validId = Number.isInteger(approvalId) && approvalId > 0;
  const [approval, setApproval] = useState<ApprovalDetail | null>(null);
  const [comment, setComment] = useState('');
  const [message, setMessage] = useState(validId ? '' : 'This approval link is invalid.');
  const [success, setSuccess] = useState('');
  const [loading, setLoading] = useState(validId);
  const [refreshing, setRefreshing] = useState(false);
  const [busy, setBusy] = useState(false);

  const loadApproval = useCallback(async () => {
    if (!token || !validId) {
      setLoading(false);
      return;
    }

    setRefreshing(true);
    setMessage('');
    try {
      setApproval(await getApproval(token, approvalId));
    } catch (error) {
      setMessage(errorMessage(error));
    } finally {
      setLoading(false);
      setRefreshing(false);
    }
  }, [approvalId, token, validId]);

  useFocusEffect(
    useCallback(() => {
      if (!authLoading) void loadApproval();
    }, [authLoading, loadApproval]),
  );

  const saveDecision = async (
    action: ApprovalActionType,
    decisionComment: string,
  ) => {
    if (!token) return;
    setBusy(true);
    setMessage('');
    setSuccess('');
    try {
      const updated = await actOnApproval(
        token,
        approvalId,
        action,
        decisionComment || undefined,
      );
      setApproval(updated);
      setComment('');
      setSuccess(`${ACTION_LABELS[action]} decision recorded.`);
    } catch (error) {
      setMessage(errorMessage(error));
    } finally {
      setBusy(false);
    }
  };

  const confirmDecision = (action: ApprovalActionType) => {
    const decisionComment = comment.trim();
    if (
      (action === 'reject' || action === 'return') &&
      decisionComment.length === 0
    ) {
      setSuccess('');
      setMessage(
        action === 'reject'
          ? 'Add a reason before rejecting this document.'
          : 'Explain what needs to be corrected before returning this document.',
      );
      return;
    }

    Alert.alert(
      `${ACTION_LABELS[action]}?`,
      action === 'approve'
        ? 'Record your approval for this document?'
        : 'This decision will be recorded in the approval history.',
      [
        { text: 'Cancel', style: 'cancel' },
        {
          text: ACTION_LABELS[action],
          style: action === 'reject' ? 'destructive' : 'default',
          onPress: () => void saveDecision(action, decisionComment),
        },
      ],
    );
  };

  if (authLoading) {
    return (
      <View style={styles.centered}>
        <ActivityIndicator size="large" color={colors.navy} />
      </View>
    );
  }

  if (!token) return <Redirect href="/login" />;

  return (
    <SafeAreaView style={styles.safeArea}>
      <View style={styles.page}>
        <View style={styles.header}>
          <Pressable
            accessibilityRole="button"
            accessibilityLabel="Back to approvals"
            onPress={() =>
              router.canGoBack() ? router.back() : router.replace('/approvals')
            }
            style={({ pressed }) => [styles.backButton, pressed && styles.pressed]}
          >
            <ArrowLeft size={20} color={colors.navy} strokeWidth={2.2} />
          </Pressable>
          <View style={styles.headerCopy}>
            <Text style={styles.eyebrow}>WORKFLOW</Text>
            <Text style={styles.headerTitle}>Review approval</Text>
          </View>
        </View>

        {loading && !approval ? (
          <View style={styles.centered}>
            <ActivityIndicator size="large" color={colors.navy} />
            <Text style={styles.loadingText}>Loading approval…</Text>
          </View>
        ) : (
          <ScrollView
            contentContainerStyle={styles.content}
            refreshControl={
              <RefreshControl
                refreshing={refreshing}
                onRefresh={() => void loadApproval()}
                tintColor={colors.navy}
              />
            }
          >
            {message ? <Message text={message} /> : null}
            {success ? <Message text={success} tone="success" /> : null}

            {approval ? (
              <>
                <View style={styles.documentCard}>
                  <View style={styles.documentHeading}>
                    <View style={styles.documentCopy}>
                      <Text style={styles.documentType}>
                        {formatLabel(approval.document_type)}
                      </Text>
                      <Text style={styles.documentNumber}>
                        {approval.document_number}
                      </Text>
                    </View>
                    <StatusPill status={approval.status} />
                  </View>
                  <View style={styles.separator} />
                  <InfoRow
                    label="Requested by"
                    value={approval.requester?.name ?? 'Unknown'}
                  />
                  <InfoRow
                    label="Requested"
                    value={formatDate(approval.requested_at)}
                  />
                  <InfoRow
                    label="Amount"
                    value={
                      approval.amount
                        ? `${approval.amount}${approval.currency ? ` ${approval.currency}` : ''}`
                        : '—'
                    }
                  />
                  <InfoRow
                    label="Approval flow"
                    value={
                      approval.flow
                        ? `${approval.flow.name} · v${approval.flow.version}`
                        : '—'
                    }
                    last
                  />
                </View>

                {approval.stage ? (
                  <View style={styles.currentStageCard}>
                    <View style={styles.sectionHeading}>
                      <Text style={styles.sectionTitle}>Current stage</Text>
                      <StatusPill status={approval.stage.status} />
                    </View>
                    <Text style={styles.stageName}>
                      {approval.stage.sequence}. {approval.stage.name}
                    </Text>
                    <Text style={styles.stageMeta}>
                      {formatLabel(approval.stage.approval_mode)} ·{' '}
                      {approval.stage.received_approvals}/
                      {approval.stage.required_approvals} approvals
                    </Text>
                    {approval.stage.is_overdue ? (
                      <Text style={styles.overdue}>This approval is overdue.</Text>
                    ) : approval.stage.sla_due_at ? (
                      <Text style={styles.stageMeta}>
                        Due {formatDate(approval.stage.sla_due_at)}
                      </Text>
                    ) : null}
                    {approval.stage.blocked_reason ? (
                      <Message text={approval.stage.blocked_reason} />
                    ) : null}
                  </View>
                ) : null}

                {approval.can_act ? (
                  <View style={styles.decisionCard}>
                    <Text style={styles.sectionTitle}>Your decision</Text>
                    <Text style={styles.decisionHint}>
                      A reason is required when rejecting or returning.
                    </Text>
                    <TextInput
                      accessibilityLabel="Decision comment"
                      multiline
                      numberOfLines={4}
                      placeholder="Add a comment or decision reason"
                      placeholderTextColor={colors.muted}
                      value={comment}
                      onChangeText={setComment}
                      textAlignVertical="top"
                      style={styles.commentInput}
                    />
                    <View style={styles.decisionActions}>
                      {approval.available_actions.map((action) => (
                        <DecisionButton
                          key={action}
                          action={action}
                          busy={busy}
                          onPress={() => confirmDecision(action)}
                        />
                      ))}
                    </View>
                  </View>
                ) : null}

                <View style={styles.sectionHeading}>
                  <Text style={styles.sectionTitle}>Approval routing</Text>
                </View>
                {approval.stages.map((stage) => (
                  <View key={stage.sequence} style={styles.stageCard}>
                    <View style={styles.stageTop}>
                      <View style={styles.stageCopy}>
                        <Text style={styles.stageName}>
                          {stage.sequence}. {stage.name}
                        </Text>
                        <Text style={styles.stageMeta}>
                          {formatLabel(stage.approval_mode)} ·{' '}
                          {stage.received_approvals}/{stage.required_approvals}{' '}
                          approvals
                        </Text>
                      </View>
                      <StatusPill status={stage.status} />
                    </View>
                    {stage.blocked_reason ? (
                      <Text style={styles.blockedReason}>{stage.blocked_reason}</Text>
                    ) : null}
                    {stage.assignees.length > 0 ? (
                      <Text style={styles.assignees}>
                        {stage.assignees
                          .map((assignee) => `${assignee.name} · ${formatLabel(assignee.status)}`)
                          .join('\n')}
                      </Text>
                    ) : null}
                  </View>
                ))}

                <View style={styles.sectionHeading}>
                  <Text style={styles.sectionTitle}>Decision history</Text>
                </View>
                <View style={styles.historyCard}>
                  {approval.actions.length > 0 ? (
                    approval.actions.map((action, index) => (
                      <View
                        key={`${action.acted_at ?? 'action'}-${index}`}
                        style={[
                          styles.historyRow,
                          index === approval.actions.length - 1 &&
                            styles.lastHistoryRow,
                        ]}
                      >
                        <View style={styles.historyMarker} />
                        <View style={styles.historyCopy}>
                          <Text style={styles.historyTitle}>
                            {action.actor} · {formatLabel(action.action)}
                          </Text>
                          {action.stage ? (
                            <Text style={styles.historyMeta}>{action.stage}</Text>
                          ) : null}
                          {action.comment ? (
                            <Text style={styles.historyComment}>
                              {action.comment}
                            </Text>
                          ) : null}
                          <Text style={styles.historyMeta}>
                            {formatDate(action.acted_at)}
                          </Text>
                        </View>
                      </View>
                    ))
                  ) : (
                    <Text style={styles.emptyHistory}>
                      No decisions have been recorded yet.
                    </Text>
                  )}
                </View>
              </>
            ) : null}
          </ScrollView>
        )}
      </View>
    </SafeAreaView>
  );
}

function InfoRow({
  label,
  value,
  last = false,
}: {
  label: string;
  value: string;
  last?: boolean;
}) {
  return (
    <View style={[styles.infoRow, last && styles.lastInfoRow]}>
      <Text style={styles.infoLabel}>{label}</Text>
      <Text style={styles.infoValue}>{value}</Text>
    </View>
  );
}

function DecisionButton({
  action,
  busy,
  onPress,
}: {
  action: ApprovalActionType;
  busy: boolean;
  onPress: () => void;
}) {
  const Icon = action === 'approve' ? Check : action === 'reject' ? X : RotateCcw;
  const buttonStyle =
    action === 'approve'
      ? styles.approveButton
      : action === 'reject'
        ? styles.rejectButton
        : styles.returnButton;
  const textStyle =
    action === 'return' ? styles.returnButtonText : styles.decisionButtonText;

  return (
    <Pressable
      accessibilityRole="button"
      accessibilityState={{ disabled: busy, busy }}
      disabled={busy}
      onPress={onPress}
      style={({ pressed }) => [
        styles.decisionButton,
        buttonStyle,
        pressed && styles.pressed,
        busy && styles.disabled,
      ]}
    >
      {busy ? (
        <ActivityIndicator
          size="small"
          color={action === 'return' ? colors.navy : '#FFFFFF'}
        />
      ) : (
        <Icon
          size={16}
          color={action === 'return' ? colors.navy : '#FFFFFF'}
          strokeWidth={2.4}
        />
      )}
      <Text style={textStyle}>{ACTION_LABELS[action]}</Text>
    </Pressable>
  );
}

function formatLabel(value: string): string {
  return value
    .replaceAll('_', ' ')
    .replace(/\b\w/g, (letter) => letter.toUpperCase());
}

function formatDate(value: string | null): string {
  if (!value) return '—';
  const date = new Date(value);
  return Number.isNaN(date.getTime()) ? '—' : date.toLocaleString();
}

function errorMessage(error: unknown): string {
  return error instanceof Error
    ? error.message
    : 'Something went wrong. Please try again.';
}

const styles = StyleSheet.create({
  safeArea: { flex: 1, backgroundColor: colors.background },
  page: { flex: 1, width: '100%', maxWidth: 850, alignSelf: 'center' },
  content: { paddingHorizontal: 16, paddingBottom: 30 },
  centered: {
    flex: 1,
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: colors.background,
  },
  loadingText: { marginTop: 12, color: colors.muted, fontSize: 14 },
  header: {
    flexDirection: 'row',
    alignItems: 'center',
    paddingHorizontal: 16,
    paddingTop: 12,
    paddingBottom: 10,
  },
  backButton: {
    width: 40,
    height: 40,
    borderRadius: 13,
    backgroundColor: colors.navySoft,
    alignItems: 'center',
    justifyContent: 'center',
    marginRight: 12,
  },
  headerCopy: { flex: 1 },
  eyebrow: { color: colors.navy, fontSize: 10, fontWeight: '800', letterSpacing: 1.3 },
  headerTitle: { color: colors.ink, fontSize: 21, fontWeight: '800', marginTop: 3 },
  documentCard: {
    backgroundColor: colors.surface,
    borderRadius: 17,
    borderWidth: 1,
    borderColor: colors.border,
    padding: 16,
    marginTop: 6,
  },
  documentHeading: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    justifyContent: 'space-between',
    gap: 8,
  },
  documentCopy: { flex: 1 },
  documentType: { color: colors.ink, fontSize: 17, fontWeight: '800' },
  documentNumber: { color: colors.muted, fontSize: 12, marginTop: 4 },
  separator: { height: 1, backgroundColor: colors.border, marginVertical: 13 },
  infoRow: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    gap: 12,
    paddingVertical: 7,
  },
  lastInfoRow: { paddingBottom: 0 },
  infoLabel: { color: colors.muted, fontSize: 12 },
  infoValue: { flex: 1, color: colors.ink, fontSize: 12, fontWeight: '700', textAlign: 'right' },
  currentStageCard: {
    backgroundColor: colors.navySoft,
    borderRadius: 16,
    padding: 15,
    marginTop: 12,
  },
  sectionHeading: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    marginTop: 21,
    marginBottom: 10,
  },
  sectionTitle: { color: colors.ink, fontSize: 16, fontWeight: '800' },
  stageName: { color: colors.ink, fontSize: 14, fontWeight: '800' },
  stageMeta: { color: colors.muted, fontSize: 11, lineHeight: 16, marginTop: 5 },
  overdue: { color: colors.red, fontSize: 11, fontWeight: '800', marginTop: 6 },
  decisionCard: {
    backgroundColor: colors.surface,
    borderRadius: 17,
    borderWidth: 1,
    borderColor: colors.border,
    padding: 15,
    marginTop: 12,
  },
  decisionHint: { color: colors.muted, fontSize: 11, marginTop: 5 },
  commentInput: {
    minHeight: 88,
    borderWidth: 1,
    borderColor: colors.border,
    borderRadius: 11,
    backgroundColor: colors.field,
    color: colors.ink,
    fontSize: 13,
    lineHeight: 18,
    paddingHorizontal: 12,
    paddingVertical: 10,
    marginTop: 13,
  },
  decisionActions: { gap: 9, marginTop: 13 },
  decisionButton: {
    minHeight: 46,
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'center',
    gap: 8,
    borderRadius: 11,
    paddingHorizontal: 12,
  },
  approveButton: { backgroundColor: colors.navy },
  rejectButton: { backgroundColor: colors.red },
  returnButton: {
    backgroundColor: colors.surface,
    borderWidth: 1,
    borderColor: colors.border,
  },
  decisionButtonText: { color: '#FFFFFF', fontSize: 13, fontWeight: '800' },
  returnButtonText: { color: colors.navy, fontSize: 13, fontWeight: '800' },
  disabled: { opacity: 0.6 },
  stageCard: {
    backgroundColor: colors.surface,
    borderRadius: 15,
    borderWidth: 1,
    borderColor: colors.border,
    padding: 14,
    marginBottom: 9,
  },
  stageTop: {
    flexDirection: 'row',
    alignItems: 'flex-start',
    justifyContent: 'space-between',
    gap: 8,
  },
  stageCopy: { flex: 1 },
  blockedReason: { color: colors.red, fontSize: 11, lineHeight: 16, marginTop: 8 },
  assignees: { color: colors.muted, fontSize: 11, lineHeight: 17, marginTop: 8 },
  historyCard: {
    backgroundColor: colors.surface,
    borderRadius: 15,
    borderWidth: 1,
    borderColor: colors.border,
    paddingHorizontal: 14,
  },
  historyRow: {
    flexDirection: 'row',
    borderBottomWidth: 1,
    borderBottomColor: colors.border,
    paddingVertical: 13,
  },
  lastHistoryRow: { borderBottomWidth: 0 },
  historyMarker: {
    width: 8,
    height: 8,
    borderRadius: 4,
    backgroundColor: colors.navy,
    marginTop: 5,
    marginRight: 11,
  },
  historyCopy: { flex: 1 },
  historyTitle: { color: colors.ink, fontSize: 12, fontWeight: '800' },
  historyMeta: { color: colors.muted, fontSize: 10, marginTop: 4 },
  historyComment: { color: colors.ink, fontSize: 12, lineHeight: 17, marginTop: 6 },
  emptyHistory: { color: colors.muted, fontSize: 12, paddingVertical: 15 },
  pressed: { opacity: 0.76 },
});
