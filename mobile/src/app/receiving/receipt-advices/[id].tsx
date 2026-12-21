import { useCallback, useState } from 'react';
import { useFocusEffect, useLocalSearchParams, useRouter } from 'expo-router';
import { ActivityIndicator, Alert, ScrollView, StyleSheet, Text, TextInput, View, useWindowDimensions } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { useAuth } from '../../../auth/AuthProvider';
import { Message, StatusPill } from '../../../components/CountUi';
import { ActionButton, DetailTopBar, route } from '../../../components/DistributionUi';
import { cancelReceiptAdvice, getReceiptAdvice, startReceiptAdviceInspection, submitReceiptAdvice } from '../../../api';
import type { ReceiptAdviceDetail } from '../../../types';
import { colors } from '../../../theme';

export default function ReceiptAdviceDetailScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const router = useRouter();
  const { width } = useWindowDimensions();
  const horizontalPadding = width >= 900 ? 32 : width >= 600 ? 24 : 12;
  const { token, loading: authLoading } = useAuth();
  const [sra, setSra] = useState<ReceiptAdviceDetail | null>(null);
  const [message, setMessage] = useState('');
  const [busy, setBusy] = useState('');
  const [reason, setReason] = useState('');

  const load = useCallback(async () => {
    if (!token || !id) return;
    try {
      setSra(await getReceiptAdvice(token, Number(id)));
      setMessage('');
    } catch (error) {
      setMessage(error instanceof Error ? error.message : 'Unable to load receipt advice.');
    }
  }, [id, token]);

  useFocusEffect(useCallback(() => { void load(); }, [load]));

  const run = async (key: string, fn: () => Promise<ReceiptAdviceDetail>) => {
    if (!token) return;
    setBusy(key);
    try {
      setSra(await fn());
      setMessage('');
    } catch (error) {
      setMessage(error instanceof Error ? error.message : 'Action failed.');
    } finally {
      setBusy('');
    }
  };

  if (authLoading || (!sra && !message)) {
    return <View style={styles.centered}><ActivityIndicator size="large" color={colors.navy} /><Text style={styles.loadingText}>Loading receipt advice…</Text></View>;
  }
  if (!token || !id) return null;

  return (
    <SafeAreaView style={styles.safeArea}>
      <ScrollView contentContainerStyle={[styles.page, { paddingHorizontal: horizontalPadding }]}>
        <DetailTopBar title={sra?.document_number ?? 'Receipt advice'} onBack={() => router.back()} />
        {message ? <Message text={message} /> : null}
        {sra ? (
          <>
            <View style={styles.card}>
              <View style={styles.row}><Text style={styles.title}>{sra.document_number}</Text><StatusPill status={sra.status} /></View>
              <Text style={styles.meta}>{sra.purchase_order?.document_number ?? 'No PO'} • {sra.supplier?.name ?? 'Supplier'} • {sra.warehouse?.name ?? 'Warehouse'}</Text>
              {sra.delivery_note_number ? <Text style={styles.meta}>Delivery note: {sra.delivery_note_number}</Text> : null}
              {sra.cancellation_reason ? <Text style={styles.danger}>Cancellation: {sra.cancellation_reason}</Text> : null}
            </View>

            <View style={styles.card}>
              <Text style={styles.sectionTitle}>Items</Text>
              {sra.items.map((item) => (
                <View key={item.id} style={styles.line}>
                  <Text style={styles.lineTitle}>{item.item_name ?? 'Item'} <Text style={styles.code}>({item.item_code})</Text></Text>
                  <Text style={styles.meta}>Delivered {item.delivered_quantity} {item.unit ?? ''} • Expected {item.expected_quantity}</Text>
                </View>
              ))}
            </View>

            {sra.verification ? (
              <View style={styles.card}>
                <Text style={styles.sectionTitle}>Verification</Text>
                <Text style={styles.meta}>Status: {sra.verification.status}</Text>
                {sra.verification.discrepancy_summary ? <Text style={styles.meta}>{sra.verification.discrepancy_summary}</Text> : null}
              </View>
            ) : null}

            {sra.inspections.length > 0 ? (
              <View style={styles.card}>
                <Text style={styles.sectionTitle}>Inspections</Text>
                {sra.inspections.map((inspection) => (
                  <Text key={inspection.id} style={styles.meta}>#{inspection.id} • {inspection.status}{inspection.method ? ` • ${inspection.method}` : ''}</Text>
                ))}
              </View>
            ) : null}

            {sra.grns.length > 0 ? (
              <View style={styles.card}>
                <Text style={styles.sectionTitle}>Goods received notes</Text>
                {sra.grns.map((grn) => (
                  <Text key={grn.id} style={styles.meta}>{grn.document_number}</Text>
                ))}
              </View>
            ) : null}

            <View style={styles.card}>
              <Text style={styles.sectionTitle}>Actions</Text>
              {sra.can_submit ? <ActionButton label="Submit for verification" loading={busy === 'submit'} onPress={() => void run('submit', () => submitReceiptAdvice(token, sra.id))} /> : null}
              {sra.can_verify ? <ActionButton label="Verify delivery" tone="secondary" onPress={() => router.push(route(`/receiving/receipt-advices/verify?id=${sra.id}`))} /> : null}
              {sra.can_start_inspection ? <ActionButton label="Start inspection" tone="secondary" loading={busy === 'inspect'} onPress={() => void run('inspect', () => startReceiptAdviceInspection(token, sra.id, {}))} /> : null}
              {sra.can_start_inspection ? <ActionButton label="Record inspection" tone="secondary" onPress={() => router.push(route(`/receiving/receipt-advices/inspection?id=${sra.id}`))} /> : null}
              {sra.can_create_grn ? <ActionButton label="Create GRN" onPress={() => router.push(route(`/receiving/goods-received-notes/new?sra=${sra.id}`))} /> : null}
              {sra.can_cancel ? (
                <View style={{ gap: 8 }}>
                  <TextInput style={styles.input} value={reason} onChangeText={setReason} placeholder="Cancellation reason" placeholderTextColor={colors.muted} />
                  <ActionButton label="Cancel SRA" tone="danger" loading={busy === 'cancel'} onPress={() => {
                    if (!reason.trim()) { setMessage('Cancellation reason is required.'); return; }
                    Alert.alert('Cancel receipt advice?', 'This cannot be undone.', [
                      { text: 'Keep', style: 'cancel' },
                      { text: 'Cancel SRA', style: 'destructive', onPress: () => void run('cancel', () => cancelReceiptAdvice(token, sra.id, reason.trim())) },
                    ]);
                  }} />
                </View>
              ) : null}
              {!sra.can_submit && !sra.can_verify && !sra.can_start_inspection && !sra.can_create_grn && !sra.can_cancel ? <Text style={styles.meta}>No actions available.</Text> : null}
            </View>
          </>
        ) : null}
      </ScrollView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safeArea: { flex: 1, backgroundColor: colors.background },
  page: { paddingTop: 22, paddingBottom: 30, gap: 12, maxWidth: 1100, width: '100%', alignSelf: 'center' },
  centered: { flex: 1, alignItems: 'center', justifyContent: 'center', backgroundColor: colors.background },
  loadingText: { marginTop: 12, color: colors.muted, fontSize: 14 },
  card: { backgroundColor: colors.surface, borderWidth: 1, borderColor: colors.border, borderRadius: 16, padding: 15, gap: 8 },
  row: { flexDirection: 'row', justifyContent: 'space-between', gap: 12, alignItems: 'center' },
  title: { color: colors.ink, fontSize: 18, fontWeight: '800', flex: 1 },
  sectionTitle: { color: colors.ink, fontSize: 15, fontWeight: '800' },
  meta: { color: colors.muted, fontSize: 12, lineHeight: 18 },
  danger: { color: colors.red, fontSize: 12, lineHeight: 18 },
  line: { borderTopWidth: 1, borderTopColor: colors.border, paddingTop: 8 },
  lineTitle: { color: colors.ink, fontSize: 13, fontWeight: '700' },
  code: { color: colors.muted, fontWeight: '500' },
  input: { borderWidth: 1, borderColor: colors.border, borderRadius: 12, paddingHorizontal: 12, paddingVertical: 10, color: colors.ink, backgroundColor: colors.background },
});
