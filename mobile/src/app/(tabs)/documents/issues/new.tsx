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
import { createIssue, getIssueCreateOptions } from '../../../../api';
import type { IssueCreateOption } from '../../../../types';
import { colors } from '../../../../theme';

export default function NewIssueScreen() {
  const router = useRouter();
  const { requisition: requisitionParam } = useLocalSearchParams<{
    requisition?: string;
  }>();
  const { width } = useWindowDimensions();
  const horizontalPadding = width >= 900 ? 32 : width >= 600 ? 24 : 12;
  const { token, loading: authLoading, signOut } = useAuth();
  const [options, setOptions] = useState<IssueCreateOption[]>([]);
  const [loading, setLoading] = useState(true);
  const [message, setMessage] = useState('');
  const [busy, setBusy] = useState(false);
  const [selectedId, setSelectedId] = useState<string | null>(null);
  const [issueDate, setIssueDate] = useState('');
  const [quantities, setQuantities] = useState<Record<string, string>>({});

  useEffect(() => {
    if (authLoading || !token) return;
    let active = true;

    void (async () => {
      try {
        const result = await getIssueCreateOptions(token);
        if (!active) return;
        setOptions(result.data);
        const preferred =
          result.data.find((option) => String(option.id) === requisitionParam) ??
          result.data[0];
        setSelectedId(preferred ? String(preferred.id) : null);
        setQuantities({});
        setMessage('');
      } catch (error) {
        if (active) setMessage(errorMessage(error));
      } finally {
        if (active) setLoading(false);
      }
    })();

    return () => {
      active = false;
    };
  }, [authLoading, requisitionParam, token]);

  const selected = options.find((option) => String(option.id) === selectedId);

  const submit = async () => {
    if (!token || !selected) return;

    const items = selected.lines
      .map((line) => ({
        material_requisition_item_id: line.material_requisition_item_id,
        stock_reservation_item_id: line.stock_reservation_item_id,
        quantity: (quantities[String(line.material_requisition_item_id)] ?? '').trim(),
      }))
      .filter((line) => line.quantity !== '');

    if (items.length === 0) {
      setMessage('Enter a quantity for at least one item line.');
      return;
    }

    if (items.some((line) => !(Number(line.quantity) > 0))) {
      setMessage('Quantities must be greater than zero.');
      return;
    }

    setBusy(true);
    setMessage('');
    try {
      const created = await createIssue(token, {
        material_requisition_id: selected.id,
        ...(issueDate.trim() !== '' ? { issue_date: issueDate.trim() } : {}),
        items,
      });
      router.replace(route(`/documents/issues/${created.id}`));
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
        <Text style={styles.loadingText}>Loading reserved requisitions…</Text>
      </View>
    );
  }

  if (!token) return null;

  return (
    <SafeAreaView style={styles.safeArea}>
      <View style={[styles.page, { paddingHorizontal: horizontalPadding }]}>
        <DetailTopBar
          title="New stock issue"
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

            {options.length === 0 ? (
              <EmptyState
                title="No requisitions ready to issue"
                copy="Reserve stock against an approved requisition before creating a stock issue."
              />
            ) : (
              <>
                <View style={styles.section}>
                  <Text style={styles.sectionTitle}>Reserved requisition</Text>
                  <ChoiceChips
                    options={options.map((option) => ({
                      value: String(option.id),
                      label: option.document_number,
                    }))}
                    value={selectedId}
                    onChange={(value) => {
                      setSelectedId(value);
                      setQuantities({});
                      setMessage('');
                    }}
                  />

                  {selected ? (
                    <View style={styles.selectedSummary}>
                      <Text style={styles.selectedTitle}>
                        {selected.destination_warehouse?.name ??
                          'Destination warehouse'}
                      </Text>
                      <Text style={styles.selectedMeta}>
                        {[
                          selected.requesting_department?.name,
                          selected.requester?.name
                            ? `Requested by ${selected.requester.name}`
                            : null,
                          selected.project?.name,
                        ]
                          .filter(Boolean)
                          .join(' · ')}
                      </Text>
                    </View>
                  ) : null}

                  <TextField
                    label="Issue date"
                    placeholder="YYYY-MM-DD (defaults to today)"
                    value={issueDate}
                    onChangeText={setIssueDate}
                    autoCapitalize="none"
                  />
                </View>

                {selected ? (
                  <View style={styles.section}>
                    <View style={styles.sectionHeader}>
                      <Text style={styles.sectionTitle}>Issue lines</Text>
                      <Text style={styles.sectionCount}>
                        {selected.lines.length} line
                        {selected.lines.length === 1 ? '' : 's'}
                      </Text>
                    </View>

                    {selected.lines.map((line) => {
                      const key = String(line.material_requisition_item_id);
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
                            {[
                              line.batch_number
                                ? `Batch ${line.batch_number}`
                                : null,
                              line.location,
                              `Reserved ${line.outstanding_quantity}`,
                            ]
                              .filter(Boolean)
                              .join(' · ')}
                          </Text>
                          <TextField
                            label={`Quantity to issue${
                              line.unit ? ` (${line.unit})` : ''
                            }`}
                            placeholder={`Up to ${line.outstanding_quantity}`}
                            keyboardType="decimal-pad"
                            value={quantities[key] ?? ''}
                            onChangeText={(value) =>
                              setQuantities((current) => ({
                                ...current,
                                [key]: value,
                              }))
                            }
                          />
                        </View>
                      );
                    })}
                  </View>
                ) : null}

                <ActionButton
                  label="Create stock issue"
                  tone="primary"
                  loading={busy}
                  disabled={selected === undefined}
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
  selectedSummary: {
    backgroundColor: colors.background,
    borderRadius: 12,
    padding: 12,
    marginTop: 12,
  },
  selectedTitle: { color: colors.ink, fontSize: 14, fontWeight: '700' },
  selectedMeta: { color: colors.muted, fontSize: 11, marginTop: 4 },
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
});