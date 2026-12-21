import { useCallback, useState } from 'react';
import { useFocusEffect, useLocalSearchParams, useRouter } from 'expo-router';
import { ActivityIndicator, ScrollView, StyleSheet, Text, TextInput, View, useWindowDimensions } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { useAuth } from '../../../auth/AuthProvider';
import { Message } from '../../../components/CountUi';
import { ActionButton, DetailTopBar, route } from '../../../components/DistributionUi';
import { getReceiptAdvice, recordReceiptAdviceInspection } from '../../../api';
import type { ReceiptAdviceDetail } from '../../../types';
import { colors } from '../../../theme';

type ILine = { sra_item_id: number; item_name: string; verified: string; inspected_quantity: string; accepted_quantity: string; rejected_quantity: string; quarantined_quantity: string; notes: string };

export default function InspectionSraScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const router = useRouter();
  const { width } = useWindowDimensions();
  const horizontalPadding = width >= 900 ? 32 : width >= 600 ? 24 : 12;
  const { token } = useAuth();
  const [sra, setSra] = useState<ReceiptAdviceDetail | null>(null);
  const [lines, setLines] = useState<ILine[]>([]);
  const [summary, setSummary] = useState('');
  const [message, setMessage] = useState('');
  const [busy, setBusy] = useState(false);

  useFocusEffect(useCallback(() => {
    if (!token || !id) return;
    void (async () => {
      try {
        const data = await getReceiptAdvice(token, Number(id));
        setSra(data);
        const verifiedById = new Map<number, string>();
        data.verification?.items.forEach((v) => verifiedById.set(v.sra_item_id, v.verified_quantity));
        setLines(data.items.map((i) => {
          const v = verifiedById.get(i.id) ?? i.delivered_quantity;
          return { sra_item_id: i.id, item_name: i.item_name ?? 'Item', verified: v, inspected_quantity: v, accepted_quantity: v, rejected_quantity: '0', quarantined_quantity: '0', notes: '' };
        }));
      } catch (e) { setMessage(e instanceof Error ? e.message : 'Failed to load.'); }
    })();
  }, [id, token]));

  const submit = async () => {
    if (!token || !id) return;
    setBusy(true); setMessage('');
    try {
      await recordReceiptAdviceInspection(token, Number(id), {
        ...(summary.trim() ? { summary: summary.trim() } : {}),
        inspection_date: new Date().toISOString().slice(0, 10),
        items: lines.map((l) => ({
          sra_item_id: l.sra_item_id,
          inspected_quantity: l.inspected_quantity || '0',
          accepted_quantity: l.accepted_quantity || '0',
          rejected_quantity: l.rejected_quantity || '0',
          quarantined_quantity: l.quarantined_quantity || '0',
          ...(l.notes.trim() ? { notes: l.notes.trim() } : {}),
        })),
      });
      router.replace(route(`/receiving/receipt-advices/${id}`));
    } catch (e) { setMessage(e instanceof Error ? e.message : 'Recording inspection failed.'); }
    finally { setBusy(false); }
  };

  if (!token) return null;
  if (!sra) return <View style={styles.centered}><ActivityIndicator size="large" color={colors.navy} />{message ? <Text style={styles.meta}>{message}</Text> : null}</View>;

  return (
    <SafeAreaView style={styles.safeArea}>
      <ScrollView contentContainerStyle={[styles.page, { paddingHorizontal: horizontalPadding }]}>
        <DetailTopBar title={`Inspect ${sra.document_number}`} onBack={() => router.back()} />
        {message ? <Message text={message} /> : null}
        <View style={styles.card}>
          <Text style={styles.sectionTitle}>Inspection summary (optional)</Text>
          <TextInput style={styles.input} value={summary} onChangeText={setSummary} placeholder="Summary" placeholderTextColor={colors.muted} />
          <Text style={styles.meta}>For each line, accepted + rejected + quarantined must equal inspected.</Text>
        </View>
        {lines.map((line, idx) => (
          <View key={line.sra_item_id} style={styles.card}>
            <Text style={styles.sectionTitle}>{line.item_name}</Text>
            <Text style={styles.meta}>Verified: {line.verified}</Text>
            {(['inspected_quantity','accepted_quantity','rejected_quantity','quarantined_quantity'] as const).map((field) => (
              <View key={field} style={{ gap: 4 }}>
                <Text style={styles.label}>{field.replaceAll('_', ' ')}</Text>
                <TextInput style={styles.input} value={line[field]} onChangeText={(v) => setLines((cur) => cur.map((l,i)=>i===idx?{...l,[field]:v}:l))} keyboardType="decimal-pad" />
              </View>
            ))}
            <Text style={styles.label}>Notes</Text>
            <TextInput style={styles.input} value={line.notes} onChangeText={(v) => setLines((cur) => cur.map((l,i)=>i===idx?{...l,notes:v}:l))} placeholder="Optional" placeholderTextColor={colors.muted} />
          </View>
        ))}
        <ActionButton label="Record inspection" loading={busy} onPress={() => void submit()} />
      </ScrollView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safeArea: { flex: 1, backgroundColor: colors.background },
  page: { paddingTop: 22, paddingBottom: 30, gap: 12, maxWidth: 1100, width: '100%', alignSelf: 'center' },
  centered: { flex: 1, alignItems: 'center', justifyContent: 'center', backgroundColor: colors.background, padding: 20 },
  card: { backgroundColor: colors.surface, borderWidth: 1, borderColor: colors.border, borderRadius: 16, padding: 15, gap: 8 },
  sectionTitle: { color: colors.ink, fontSize: 15, fontWeight: '800' },
  meta: { color: colors.muted, fontSize: 12 },
  label: { color: colors.ink, fontSize: 12, fontWeight: '700', marginTop: 4, textTransform: 'capitalize' },
  input: { borderWidth: 1, borderColor: colors.border, borderRadius: 12, paddingHorizontal: 12, paddingVertical: 10, color: colors.ink, backgroundColor: colors.background },
});
