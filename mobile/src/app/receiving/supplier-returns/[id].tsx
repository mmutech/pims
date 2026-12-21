import { useCallback, useState } from 'react';
import { useFocusEffect, useLocalSearchParams, useRouter } from 'expo-router';
import { ActivityIndicator, Alert, ScrollView, StyleSheet, Text, TextInput, View, useWindowDimensions } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { useAuth } from '../../../auth/AuthProvider';
import { Message, StatusPill } from '../../../components/CountUi';
import { ActionButton, DetailTopBar } from '../../../components/DistributionUi';
import { cancelSupplierReturn, getSupplierReturn, postSupplierReturn } from '../../../api';
import type { SupplierReturnDetail } from '../../../types';
import { colors } from '../../../theme';

export default function SupplierReturnDetailScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const router = useRouter();
  const { width } = useWindowDimensions();
  const horizontalPadding = width >= 900 ? 32 : width >= 600 ? 24 : 12;
  const { token, loading: authLoading } = useAuth();
  const [doc, setDoc] = useState<SupplierReturnDetail | null>(null);
  const [message, setMessage] = useState('');
  const [busy, setBusy] = useState('');
  const [reason, setReason] = useState('');

  const load = useCallback(async () => {
    if (!token || !id) return;
    try { setDoc(await getSupplierReturn(token, Number(id))); setMessage(''); }
    catch (e) { setMessage(e instanceof Error ? e.message : 'Unable to load supplier return.'); }
  }, [id, token]);
  useFocusEffect(useCallback(() => { void load(); }, [load]));

  const run = async (key: string, fn: () => Promise<SupplierReturnDetail>) => {
    if (!token) return;
    setBusy(key);
    try { setDoc(await fn()); setMessage(''); }
    catch (e) { setMessage(e instanceof Error ? e.message : 'Action failed.'); }
    finally { setBusy(''); }
  };

  if (authLoading || (!doc && !message)) return <View style={styles.centered}><ActivityIndicator size="large" color={colors.navy} /><Text style={styles.loadingText}>Loading supplier return…</Text></View>;
  if (!token || !id) return null;

  return (
    <SafeAreaView style={styles.safeArea}>
      <ScrollView contentContainerStyle={[styles.page, { paddingHorizontal: horizontalPadding }]}>
        <DetailTopBar title={doc?.document_number ?? 'Supplier return'} onBack={() => router.back()} />
        {message ? <Message text={message} /> : null}
        {doc ? (
          <>
            <View style={styles.card}>
              <View style={styles.row}><Text style={styles.title}>{doc.document_number}</Text><StatusPill status={doc.status} /></View>
              <Text style={styles.meta}>{doc.supplier?.name ?? 'Supplier'} • {doc.warehouse?.name ?? 'Warehouse'}</Text>
              {doc.grn ? <Text style={styles.meta}>GRN: {doc.grn.document_number}</Text> : null}
              <Text style={styles.meta}>Reason: {doc.reason}</Text>
            </View>
            <View style={styles.card}>
              <Text style={styles.sectionTitle}>Items</Text>
              {doc.items.map((item) => (
                <View key={item.id} style={styles.line}>
                  <Text style={styles.lineTitle}>{item.item_name ?? 'Item'} <Text style={styles.code}>({item.item_code})</Text></Text>
                  <Text style={styles.meta}>Qty {item.quantity} {item.unit ?? ''} • Unit cost {item.unit_cost ?? '—'}</Text>
                </View>
              ))}
            </View>
            <View style={styles.card}>
              <Text style={styles.sectionTitle}>Actions</Text>
              {doc.can_post ? <ActionButton label="Post supplier return" loading={busy === 'post'} onPress={() => Alert.alert('Post supplier return?', 'This will post the return.', [{ text: 'Cancel', style: 'cancel' }, { text: 'Post', onPress: () => void run('post', () => postSupplierReturn(token, doc.id)) }])} /> : null}
              {doc.can_cancel ? (
                <View style={{ gap: 8 }}>
                  <TextInput style={styles.input} value={reason} onChangeText={setReason} placeholder="Cancellation reason" placeholderTextColor={colors.muted} />
                  <ActionButton label="Cancel return" tone="danger" loading={busy === 'cancel'} onPress={() => { if (!reason.trim()) { setMessage('Reason is required.'); return; } void run('cancel', () => cancelSupplierReturn(token, doc.id, reason.trim())); }} />
                </View>
              ) : null}
              {!doc.can_post && !doc.can_cancel ? <Text style={styles.meta}>No actions available.</Text> : null}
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
