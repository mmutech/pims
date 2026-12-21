import { useEffect, useState } from 'react';
import { useRouter } from 'expo-router';
import { ActivityIndicator, ScrollView, StyleSheet, Text, View, useWindowDimensions } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { useAuth } from '../../../auth/AuthProvider';
import { Message } from '../../../components/CountUi';
import { ActionButton, ChoiceChips, DetailTopBar, EmptyState, TextField, route } from '../../../components/DistributionUi';
import { createSupplierReturn, getSupplierReturnOptions } from '../../../api';
import type { SupplierReturnOptions } from '../../../types';
import { colors } from '../../../theme';

type LineState = { grn_item_id: number; item_id: number; unit_of_measure_id: number; item_name: string; max: string; quantity: string; unit_cost: string; include: boolean };

export default function NewSupplierReturnScreen() {
  const router = useRouter();
  const { width } = useWindowDimensions();
  const horizontalPadding = width >= 900 ? 32 : width >= 600 ? 24 : 12;
  const { token, loading: authLoading } = useAuth();
  const [options, setOptions] = useState<SupplierReturnOptions | null>(null);
  const [loading, setLoading] = useState(true);
  const [message, setMessage] = useState('');
  const [busy, setBusy] = useState(false);
  const [grnId, setGrnId] = useState<string | null>(null);
  const [reason, setReason] = useState('');
  const [lines, setLines] = useState<LineState[]>([]);

  const selectGrn = (id: string, opts?: SupplierReturnOptions) => {
    const src = (opts ?? options)?.grns.find((g) => String(g.id) === id);
    setGrnId(id);
    setLines((src?.items ?? []).map((i) => ({ grn_item_id: i.id, item_id: i.item_id, unit_of_measure_id: i.unit_of_measure_id, item_name: i.item_name ?? 'Item', max: i.accepted_quantity, quantity: i.accepted_quantity, unit_cost: i.unit_cost ?? '0', include: Number(i.accepted_quantity) > 0 })));
  };

  useEffect(() => {
    if (!token) return;
    void (async () => {
      try {
        const data = await getSupplierReturnOptions(token);
        setOptions(data);
        if (data.grns[0]) selectGrn(String(data.grns[0].id), data);
      } catch (e) { setMessage(e instanceof Error ? e.message : 'Failed to load options.'); }
      finally { setLoading(false); }
    })();
  // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [token]);

  const submit = async () => {
    if (!token || !grnId || !options) return;
    const grn = options.grns.find((g) => String(g.id) === grnId);
    if (!grn || !grn.supplier || !grn.warehouse) { setMessage('Selected GRN is missing supplier/warehouse.'); return; }
    if (!reason.trim()) { setMessage('Reason is required.'); return; }
    const items = lines.filter((l) => l.include && Number(l.quantity) > 0).map((l) => ({ grn_item_id: l.grn_item_id, item_id: l.item_id, unit_of_measure_id: l.unit_of_measure_id, quantity: l.quantity, unit_cost: l.unit_cost || '0' }));
    if (items.length === 0) { setMessage('Select at least one line with quantity.'); return; }
    if (items.some((i) => !i.unit_of_measure_id)) { setMessage('Selected GRN line is missing unit of measure.'); return; }
    setBusy(true); setMessage('');
    try {
      const created = await createSupplierReturn(token, { supplier_id: grn.supplier.id, warehouse_id: grn.warehouse.id, grn_id: grn.id, reason: reason.trim(), items });
      router.replace(route(`/receiving/supplier-returns/${created.id}`));
    } catch (e) { setMessage(e instanceof Error ? e.message : 'Could not create supplier return.'); }
    finally { setBusy(false); }
  };

  if (authLoading || loading) return <View style={styles.centered}><ActivityIndicator size="large" color={colors.navy} /><Text style={styles.loadingText}>Loading...</Text></View>;
  if (!token) return null;
  const selected = options?.grns.find((g) => String(g.id) === grnId);

  return (
    <SafeAreaView style={styles.safeArea}>
      <View style={[styles.page, { paddingHorizontal: horizontalPadding }]}>
        <DetailTopBar title="New supplier return" onBack={() => router.back()} />
        <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
          {message ? <Message text={message} /> : null}
          {!options || options.grns.length === 0 ? <EmptyState title="No posted GRNs available" copy="Post a goods received note before creating a supplier return." /> : (
            <>
              <View style={styles.section}>
                <Text style={styles.sectionTitle}>Source GRN</Text>
                <ChoiceChips options={options.grns.map((g) => ({ value: String(g.id), label: g.document_number }))} value={grnId} onChange={(v) => { if (v) selectGrn(v); }} />
                {selected ? <Text style={styles.meta}>{selected.supplier?.name ?? 'Supplier'} • {selected.warehouse?.name ?? 'Warehouse'}</Text> : null}
                <TextField label="Reason" value={reason} onChangeText={setReason} />
              </View>
              <View style={styles.section}>
                <Text style={styles.sectionTitle}>Items</Text>
                <Text style={styles.meta}>Enter quantities to return (max accepted shown). Note: unit is taken from GRN line.</Text>
                {lines.map((line, idx) => (
                  <View key={line.grn_item_id} style={styles.lineCard}>
                    <Text style={styles.lineTitle}>{line.item_name}</Text>
                    <Text style={styles.meta}>Accepted: {line.max}</Text>
                    <ActionButton label={line.include ? 'Included' : 'Tap to include'} tone={line.include ? 'primary' : 'secondary'} onPress={() => setLines((cur) => cur.map((l,i)=>i===idx?{...l,include:!l.include}:l))} />
                    {line.include ? (
                      <>
                        <TextField label="Quantity" value={line.quantity} onChangeText={(v) => setLines((cur) => cur.map((l,i)=>i===idx?{...l,quantity:v}:l))} keyboardType="decimal-pad" />
                        <TextField label="Unit cost" value={line.unit_cost} onChangeText={(v) => setLines((cur) => cur.map((l,i)=>i===idx?{...l,unit_cost:v}:l))} keyboardType="decimal-pad" />
                      </>
                    ) : null}
                  </View>
                ))}
              </View>
              <ActionButton label="Create supplier return" loading={busy} onPress={() => void submit()} />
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
  lineCard: { borderTopWidth: 1, borderTopColor: colors.border, paddingTop: 10, gap: 8 },
  lineTitle: { color: colors.ink, fontSize: 13, fontWeight: '700' },
});



