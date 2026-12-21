import { useCallback, useState } from 'react';
import { useFocusEffect, useLocalSearchParams, useRouter } from 'expo-router';
import { ActivityIndicator, Alert, ScrollView, StyleSheet, Text, TextInput, View, useWindowDimensions } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { useAuth } from '../../../auth/AuthProvider';
import { Message, StatusPill } from '../../../components/CountUi';
import { ActionButton, DetailTopBar } from '../../../components/DistributionUi';
import { cancelGrn, getGrn, postGrn, reverseGrn } from '../../../api';
import type { GoodsReceivedNoteDetail } from '../../../types';
import { colors } from '../../../theme';

export default function GrnDetailScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const router = useRouter();
  const { width } = useWindowDimensions();
  const horizontalPadding = width >= 900 ? 32 : width >= 600 ? 24 : 12;
  const { token, loading: authLoading } = useAuth();
  const [grn, setGrn] = useState<GoodsReceivedNoteDetail | null>(null);
  const [message, setMessage] = useState('');
  const [busy, setBusy] = useState('');
  const [reason, setReason] = useState('');

  const load = useCallback(async () => {
    if (!token || !id) return;
    try { setGrn(await getGrn(token, Number(id))); setMessage(''); }
    catch (e) { setMessage(e instanceof Error ? e.message : 'Unable to load GRN.'); }
  }, [id, token]);

  useFocusEffect(useCallback(() => { void load(); }, [load]));

  const run = async (key: string, fn: () => Promise<GoodsReceivedNoteDetail>) => {
    if (!token) return;
    setBusy(key);
    try { setGrn(await fn()); setMessage(''); }
    catch (e) { setMessage(e instanceof Error ? e.message : 'Action failed.'); }
    finally { setBusy(''); }
  };

  if (authLoading || (!grn && !message)) return <View style={styles.centered}><ActivityIndicator size="large" color={colors.navy} /><Text style={styles.loadingText}>Loading GRN…</Text></View>;
  if (!token || !id) return null;

  return (
    <SafeAreaView style={styles.safeArea}>
      <ScrollView contentContainerStyle={[styles.page, { paddingHorizontal: horizontalPadding }]}>
        <DetailTopBar title={grn?.document_number ?? 'Goods received note'} onBack={() => router.back()} />
        {message ? <Message text={message} /> : null}
        {grn ? (
          <>
            <View style={styles.card}>
              <View style={styles.row}><Text style={styles.title}>{grn.document_number}</Text><StatusPill status={grn.status} /></View>
              <Text style={styles.meta}>{grn.purchase_order?.document_number ?? grn.sra?.document_number ?? 'Receipt'} • {grn.supplier?.name ?? 'Supplier'} • {grn.warehouse?.name ?? 'Warehouse'}</Text>
              {grn.reversal_of ? <Text style={styles.meta}>Reversal of {grn.reversal_of.document_number}</Text> : null}
            </View>
            <View style={styles.card}>
              <Text style={styles.sectionTitle}>Items</Text>
              {grn.items.map((item) => (
                <View key={item.id} style={styles.line}>
                  <Text style={styles.lineTitle}>{item.item_name ?? 'Item'} <Text style={styles.code}>({item.item_code})</Text></Text>
                  <Text style={styles.meta}>Accepted {item.accepted_quantity} {item.unit ?? ''} • Rejected {item.rejected_quantity} • Unit cost {item.unit_cost}</Text>
                </View>
              ))}
            </View>
            <View style={styles.card}>
              <Text style={styles.sectionTitle}>Actions</Text>
              {grn.can_post ? <ActionButton label="Post GRN" loading={busy === 'post'} onPress={() => Alert.alert('Post GRN?', 'This will post stock into inventory.', [{ text: 'Cancel', style: 'cancel' }, { text: 'Post', onPress: () => void run('post', () => postGrn(token, grn.id)) }])} /> : null}
              {(grn.can_cancel || grn.can_reverse) ? (
                <View style={{ gap: 8 }}>
                  <TextInput style={styles.input} value={reason} onChangeText={setReason} placeholder="Reason (required for cancel/reverse)" placeholderTextColor={colors.muted} />
                  {grn.can_cancel ? <ActionButton label="Cancel GRN" tone="danger" loading={busy === 'cancel'} onPress={() => { if (!reason.trim()) { setMessage('Reason is required.'); return; } void run('cancel', () => cancelGrn(token, grn.id, reason.trim())); }} /> : null}
                  {grn.can_reverse ? <ActionButton label="Reverse GRN" tone="danger" loading={busy === 'reverse'} onPress={() => { if (!reason.trim()) { setMessage('Reason is required.'); return; } void run('reverse', () => reverseGrn(token, grn.id, reason.trim())); }} /> : null}
                </View>
              ) : null}
              {!grn.can_post && !grn.can_cancel && !grn.can_reverse ? <Text style={styles.meta}>No actions available.</Text> : null}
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
  line: { borderTopWidth: 1, borderTopColor: colors.border, paddingTop: 8 },
  lineTitle: { color: colors.ink, fontSize: 13, fontWeight: '700' },
  code: { color: colors.muted, fontWeight: '500' },
  input: { borderWidth: 1, borderColor: colors.border, borderRadius: 12, paddingHorizontal: 12, paddingVertical: 10, color: colors.ink, backgroundColor: colors.background },
});
