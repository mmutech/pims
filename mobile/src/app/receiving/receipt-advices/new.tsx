import { useEffect, useState } from 'react';
import { useRouter } from 'expo-router';
import { ActivityIndicator, ScrollView, StyleSheet, Text, View, useWindowDimensions } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { useAuth } from '../../../auth/AuthProvider';
import { Message } from '../../../components/CountUi';
import { ActionButton, ChoiceChips, DetailTopBar, EmptyState, TextField, route } from '../../../components/DistributionUi';
import { createReceiptAdvice, getReceiptAdviceOptions } from '../../../api';
import type { ReceiptAdviceOptions, ReceiptAdvicePoOption } from '../../../types';
import { colors } from '../../../theme';

type LineState = { purchase_order_item_id: number; expected_quantity: string; delivered_quantity: string; batch_number: string; condition_notes: string; include: boolean };

export default function NewReceiptAdviceScreen() {
  const router = useRouter();
  const { width } = useWindowDimensions();
  const horizontalPadding = width >= 900 ? 32 : width >= 600 ? 24 : 12;
  const { token, loading: authLoading } = useAuth();
  const [options, setOptions] = useState<ReceiptAdviceOptions | null>(null);
  const [loading, setLoading] = useState(true);
  const [message, setMessage] = useState('');
  const [busy, setBusy] = useState(false);
  const [poId, setPoId] = useState<string | null>(null);
  const [expectedDate, setExpectedDate] = useState('');
  const [deliveryNote, setDeliveryNote] = useState('');
  const [vehicle, setVehicle] = useState('');
  const [driver, setDriver] = useState('');
  const [lines, setLines] = useState<LineState[]>([]);

  const selectPo = (po: ReceiptAdvicePoOption) => {
    setPoId(String(po.id));
    setLines(po.lines.map((l) => ({ purchase_order_item_id: l.id, expected_quantity: l.remaining_quantity, delivered_quantity: l.remaining_quantity, batch_number: '', condition_notes: '', include: Number(l.remaining_quantity) > 0 })));
  };

  useEffect(() => {
    if (!token) return;
    void (async () => {
      try {
        const data = await getReceiptAdviceOptions(token);
        setOptions(data);
        if (data.purchase_orders[0]) selectPo(data.purchase_orders[0]);
      } catch (e) { setMessage(e instanceof Error ? e.message : 'Failed to load options.'); }
      finally { setLoading(false); }
    })();
  }, [token]);

  const submit = async () => {
    if (!token || !poId) return;
    const items = lines.filter((l) => l.include).map((l) => ({
      purchase_order_item_id: l.purchase_order_item_id,
      expected_quantity: l.expected_quantity || '0',
      delivered_quantity: l.delivered_quantity || '0',
      ...(l.batch_number.trim() ? { batch_number: l.batch_number.trim() } : {}),
      ...(l.condition_notes.trim() ? { condition_notes: l.condition_notes.trim() } : {}),
    }));
    if (items.length === 0) { setMessage('Select at least one line.'); return; }
    setBusy(true); setMessage('');
    try {
      const created = await createReceiptAdvice(token, {
        purchase_order_id: Number(poId),
        ...(expectedDate.trim() ? { expected_delivery_date: expectedDate.trim() } : {}),
        ...(deliveryNote.trim() ? { delivery_note_number: deliveryNote.trim() } : {}),
        ...(vehicle.trim() ? { vehicle_number: vehicle.trim() } : {}),
        ...(driver.trim() ? { driver_name: driver.trim() } : {}),
        items,
      });
      router.replace(route(`/receiving/receipt-advices/${created.id}`));
    } catch (e) { setMessage(e instanceof Error ? e.message : 'Could not create receipt advice.'); }
    finally { setBusy(false); }
  };

  if (authLoading || loading) return <View style={styles.centered}><ActivityIndicator size="large" color={colors.navy} /><Text style={styles.loadingText}>Loading...</Text></View>;
  if (!token) return null;

  return (
    <SafeAreaView style={styles.safeArea}>
      <View style={[styles.page, { paddingHorizontal: horizontalPadding }]}>
        <DetailTopBar title="New receipt advice" onBack={() => router.back()} />
        <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
          {message ? <Message text={message} /> : null}
          {!options || options.purchase_orders.length === 0 ? <EmptyState title="No receivable purchase orders" copy="Approved purchase orders with remaining quantities will appear here." /> : (
            <>
              <View style={styles.section}>
                <Text style={styles.sectionTitle}>Purchase order</Text>
                <ChoiceChips options={options.purchase_orders.map((po) => ({ value: String(po.id), label: po.document_number }))} value={poId} onChange={(v) => { const po = options.purchase_orders.find((p) => String(p.id) === v); if (po) selectPo(po); }} />
                <TextField label="Expected delivery date (YYYY-MM-DD)" value={expectedDate} onChangeText={setExpectedDate} />
                <TextField label="Delivery note number" value={deliveryNote} onChangeText={setDeliveryNote} />
                <TextField label="Vehicle number" value={vehicle} onChangeText={setVehicle} />
                <TextField label="Driver name" value={driver} onChangeText={setDriver} />
              </View>
              <View style={styles.section}>
                <Text style={styles.sectionTitle}>Lines</Text>
                {lines.map((line, idx) => {
                  const po = options.purchase_orders.find((p) => String(p.id) === poId);
                  const src = po?.lines.find((l) => l.id === line.purchase_order_item_id);
                  return (
                    <View key={line.purchase_order_item_id} style={styles.lineCard}>
                      <Text style={styles.lineTitle}>{src?.item_name ?? 'Item'} <Text style={styles.code}>({src?.item_code})</Text></Text>
                      <Text style={styles.meta}>Remaining: {src?.remaining_quantity} {src?.unit ?? ''}</Text>
                      <ActionButton label={line.include ? 'Included' : 'Tap to include'} tone={line.include ? 'primary' : 'secondary'} onPress={() => setLines((cur) => cur.map((l, i) => i === idx ? { ...l, include: !l.include } : l))} />
                      {line.include ? (
                        <>
                          <TextField label="Expected quantity" value={line.expected_quantity} onChangeText={(v) => setLines((cur) => cur.map((l, i) => i === idx ? { ...l, expected_quantity: v } : l))} keyboardType="decimal-pad" />
                          <TextField label="Delivered quantity" value={line.delivered_quantity} onChangeText={(v) => setLines((cur) => cur.map((l, i) => i === idx ? { ...l, delivered_quantity: v } : l))} keyboardType="decimal-pad" />
                          <TextField label="Batch number (optional)" value={line.batch_number} onChangeText={(v) => setLines((cur) => cur.map((l, i) => i === idx ? { ...l, batch_number: v } : l))} />
                          <TextField label="Condition notes (optional)" value={line.condition_notes} onChangeText={(v) => setLines((cur) => cur.map((l, i) => i === idx ? { ...l, condition_notes: v } : l))} />
                        </>
                      ) : null}
                    </View>
                  );
                })}
              </View>
              <ActionButton label="Create receipt advice" loading={busy} onPress={() => void submit()} />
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
  lineCard: { borderTopWidth: 1, borderTopColor: colors.border, paddingTop: 10, gap: 8 },
  lineTitle: { color: colors.ink, fontSize: 13, fontWeight: '700' },
  code: { color: colors.muted, fontWeight: '500' },
  meta: { color: colors.muted, fontSize: 12 },
});

