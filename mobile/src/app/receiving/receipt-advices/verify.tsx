import { useCallback, useState } from 'react';
import { useFocusEffect, useLocalSearchParams, useRouter } from 'expo-router';
import { ActivityIndicator, ScrollView, StyleSheet, Text, TextInput, View, useWindowDimensions } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { useAuth } from '../../../auth/AuthProvider';
import { Message } from '../../../components/CountUi';
import { ActionButton, DetailTopBar, route } from '../../../components/DistributionUi';
import { getReceiptAdvice, verifyReceiptAdvice } from '../../../api';
import type { ReceiptAdviceDetail } from '../../../types';
import { colors } from '../../../theme';

type VLine = { sra_item_id: number; item_name: string; delivered: string; verified_quantity: string; damaged_quantity: string; notes: string };

export default function VerifySraScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const router = useRouter();
  const { width } = useWindowDimensions();
  const horizontalPadding = width >= 900 ? 32 : width >= 600 ? 24 : 12;
  const { token } = useAuth();
  const [sra, setSra] = useState<ReceiptAdviceDetail | null>(null);
  const [lines, setLines] = useState<VLine[]>([]);
  const [summary, setSummary] = useState('');
  const [message, setMessage] = useState('');
  const [busy, setBusy] = useState(false);

  useFocusEffect(useCallback(() => {
    if (!token || !id) return;
    void (async () => {
      try {
        const data = await getReceiptAdvice(token, Number(id));
        setSra(data);
        setLines(data.items.map((i) => ({ sra_item_id: i.id, item_name: i.item_name ?? 'Item', delivered: i.delivered_quantity, verified_quantity: i.delivered_quantity, damaged_quantity: '0', notes: '' })));
      } catch (e) { setMessage(e instanceof Error ? e.message : 'Failed to load.'); }
    })();
  }, [id, token]));

  const submit = async () => {
    if (!token || !id) return;
    setBusy(true); setMessage('');
    try {
      await verifyReceiptAdvice(token, Number(id), {
        ...(summary.trim() ? { discrepancy_summary: summary.trim() } : {}),
        items: lines.map((l) => ({ sra_item_id: l.sra_item_id, verified_quantity: l.verified_quantity || '0', damaged_quantity: l.damaged_quantity || '0', ...(l.notes.trim() ? { notes: l.notes.trim() } : {}) })),
      });
      router.replace(route(`/receiving/receipt-advices/${id}`));
    } catch (e) { setMessage(e instanceof Error ? e.message : 'Verification failed.'); }
    finally { setBusy(false); }
  };

  if (!token) return null;
  if (!sra) return <View style={styles.centered}><ActivityIndicator size="large" color={colors.navy} />{message ? <Text style={styles.meta}>{message}</Text> : null}</View>;

  return (
    <SafeAreaView style={styles.safeArea}>
      <ScrollView contentContainerStyle={[styles.page, { paddingHorizontal: horizontalPadding }]}>
        <DetailTopBar title={`Verify ${sra.document_number}`} onBack={() => router.back()} />
        {message ? <Message text={message} /> : null}
        <View style={styles.card}>
          <Text style={styles.sectionTitle}>Discrepancy summary (optional)</Text>
          <TextInput style={styles.input} value={summary} onChangeText={setSummary} placeholder="Notes about discrepancies" placeholderTextColor={colors.muted} />
        </View>
        {lines.map((line, idx) => (
          <View key={line.sra_item_id} style={styles.card}>
            <Text style={styles.sectionTitle}>{line.item_name}</Text>
            <Text style={styles.meta}>Delivered: {line.delivered}</Text>
            <Text style={styles.label}>Verified quantity</Text>
            <TextInput style={styles.input} value={line.verified_quantity} onChangeText={(v) => setLines((cur) => cur.map((l,i)=>i===idx?{...l,verified_quantity:v}:l))} keyboardType="decimal-pad" />
            <Text style={styles.label}>Damaged quantity</Text>
            <TextInput style={styles.input} value={line.damaged_quantity} onChangeText={(v) => setLines((cur) => cur.map((l,i)=>i===idx?{...l,damaged_quantity:v}:l))} keyboardType="decimal-pad" />
            <Text style={styles.label}>Notes</Text>
            <TextInput style={styles.input} value={line.notes} onChangeText={(v) => setLines((cur) => cur.map((l,i)=>i===idx?{...l,notes:v}:l))} placeholder="Optional" placeholderTextColor={colors.muted} />
          </View>
        ))}
        <ActionButton label="Submit verification" loading={busy} onPress={() => void submit()} />
      </ScrollView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safeArea: { flex: 1, backgroundColor: colors.background },
  page: { paddingTop: 22, paddingBottom: 30, gap: 12, maxWidth: 1100, width: '100%', alignSelf: 'center' },
  centered: { flex: 1, alignItems: 'center', justifyContent: 'center', backgroundColor: colors.background },
  card: { backgroundColor: colors.surface, borderWidth: 1, borderColor: colors.border, borderRadius: 16, padding: 15, gap: 8 },
  sectionTitle: { color: colors.ink, fontSize: 15, fontWeight: '800' },
  meta: { color: colors.muted, fontSize: 12 },
  label: { color: colors.ink, fontSize: 12, fontWeight: '700', marginTop: 4 },
  input: { borderWidth: 1, borderColor: colors.border, borderRadius: 12, paddingHorizontal: 12, paddingVertical: 10, color: colors.ink, backgroundColor: colors.background },
});
