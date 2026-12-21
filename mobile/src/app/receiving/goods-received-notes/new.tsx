import { useEffect, useState } from 'react';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { ActivityIndicator, ScrollView, StyleSheet, Text, View, useWindowDimensions } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { useAuth } from '../../../auth/AuthProvider';
import { Message } from '../../../components/CountUi';
import { ActionButton, ChoiceChips, DetailTopBar, EmptyState, TextField, route } from '../../../components/DistributionUi';
import { createGrn, getGrnOptions } from '../../../api';
import type { GrnSraOption } from '../../../types';
import { colors } from '../../../theme';

export default function NewGrnScreen() {
  const router = useRouter();
  const { sra: sraParam } = useLocalSearchParams<{ sra?: string }>();
  const { width } = useWindowDimensions();
  const horizontalPadding = width >= 900 ? 32 : width >= 600 ? 24 : 12;
  const { token, loading: authLoading } = useAuth();
  const [sras, setSras] = useState<GrnSraOption[]>([]);
  const [loading, setLoading] = useState(true);
  const [message, setMessage] = useState('');
  const [busy, setBusy] = useState(false);
  const [sraId, setSraId] = useState<string | null>(null);
  const [receivedDate, setReceivedDate] = useState(new Date().toISOString().slice(0, 10));

  useEffect(() => {
    if (!token) return;
    void (async () => {
      try {
        const data = await getGrnOptions(token);
        setSras(data.sras ?? []);
        const preferred = data.sras?.find((s) => String(s.id) === sraParam) ?? data.sras?.[0];
        if (preferred) setSraId(String(preferred.id));
      } catch (e) { setMessage(e instanceof Error ? e.message : 'Failed to load options.'); }
      finally { setLoading(false); }
    })();
  }, [sraParam, token]);

  const submit = async () => {
    if (!token || !sraId) { setMessage('Select a receipt advice.'); return; }
    setBusy(true); setMessage('');
    try {
      const created = await createGrn(token, { sra_id: Number(sraId), ...(receivedDate.trim() ? { received_date: receivedDate.trim() } : {}) });
      router.replace(route(`/receiving/goods-received-notes/${created.id}`));
    } catch (e) { setMessage(e instanceof Error ? e.message : 'Could not create GRN.'); }
    finally { setBusy(false); }
  };

  if (authLoading || loading) return <View style={styles.centered}><ActivityIndicator size="large" color={colors.navy} /><Text style={styles.loadingText}>Loading…</Text></View>;
  if (!token) return null;
  const selected = sras.find((s) => String(s.id) === sraId);

  return (
    <SafeAreaView style={styles.safeArea}>
      <View style={[styles.page, { paddingHorizontal: horizontalPadding }]}>
        <DetailTopBar title="New goods received note" onBack={() => router.back()} />
        <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
          {message ? <Message text={message} /> : null}
          {sras.length === 0 ? <EmptyState title="No receipt advices ready for GRN" copy="A verified (or inspected, if required) SRA is needed before creating a GRN." /> : (
            <>
              <View style={styles.section}>
                <Text style={styles.sectionTitle}>Source receipt advice</Text>
                <ChoiceChips options={sras.map((s) => ({ value: String(s.id), label: s.document_number }))} value={sraId} onChange={setSraId} />
                {selected ? <Text style={styles.meta}>{selected.purchase_order?.document_number ?? 'PO'} • {selected.supplier?.name ?? 'Supplier'} • {selected.warehouse?.name ?? 'Warehouse'}</Text> : null}
                <TextField label="Received date (YYYY-MM-DD)" value={receivedDate} onChangeText={setReceivedDate} />
              </View>
              {selected ? (
                <View style={styles.section}>
                  <Text style={styles.sectionTitle}>Lines to receive</Text>
                  {selected.items.map((item, idx) => (
                    <Text key={idx} style={styles.meta}>{item.item_name ?? 'Item'} — {item.delivered_quantity} {item.unit ?? ''}</Text>
                  ))}
                </View>
              ) : null}
              <ActionButton label="Create GRN" loading={busy} onPress={() => void submit()} />
            </>
          )}
        </ScrollView>
      </View>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safeArea: { flex: 1, backgroundColor: colors.background },
  page: { flex: 1, paddingTop: 22, maxWidth: 1100, width: '100%', alignSelf: 'center' },
  content: { paddingBottom: 30, gap: 12 },
  centered: { flex: 1, alignItems: 'center', justifyContent: 'center', backgroundColor: colors.background },
  loadingText: { marginTop: 12, color: colors.muted, fontSize: 14 },
  section: { backgroundColor: colors.surface, borderWidth: 1, borderColor: colors.border, borderRadius: 16, padding: 15, gap: 10 },
  sectionTitle: { color: colors.ink, fontSize: 15, fontWeight: '800' },
  meta: { color: colors.muted, fontSize: 12, lineHeight: 18 },
});
