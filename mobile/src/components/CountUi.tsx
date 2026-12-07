import {
  ActivityIndicator,
  Pressable,
  StyleSheet,
  Text,
  TextInput,
  View,
} from 'react-native';
import type { CountItem } from '../types';
import { colors } from '../theme';

export function PrimaryButton({
  label,
  loading,
  disabled,
  onPress,
}: {
  label: string;
  loading: boolean;
  disabled: boolean;
  onPress: () => void;
}) {
  return (
    <Pressable
      accessibilityRole="button"
      accessibilityState={{ disabled, busy: loading }}
      disabled={disabled}
      onPress={onPress}
      style={[styles.primaryButton, disabled && styles.disabled]}
    >
      {loading ? (
        <ActivityIndicator color="#FFFFFF" />
      ) : (
        <Text style={styles.primaryButtonText}>{label}</Text>
      )}
    </Pressable>
  );
}

export function Message({
  text,
  tone = 'error',
}: {
  text: string;
  tone?: 'error' | 'success';
}) {
  return (
    <View style={[styles.message, tone === 'success' && styles.successMessage]}>
      <Text style={[styles.messageText, tone === 'success' && styles.successText]}>
        {text}
      </Text>
    </View>
  );
}

export function StatusPill({ status }: { status: string }) {
  const isDraft = status === 'draft';
  const isComplete = status === 'completed';
  const containerStyle = isDraft
    ? styles.statusReady
    : isComplete
      ? styles.statusDone
      : styles.statusActive;

  return (
    <View style={[styles.statusPill, containerStyle]}>
      <Text style={[styles.statusText, isDraft && styles.statusReadyText]}>
        {status.replaceAll('_', ' ')}
      </Text>
    </View>
  );
}

export function FilterButton({
  label,
  active,
  onPress,
}: {
  label: string;
  active: boolean;
  onPress: () => void;
}) {
  return (
    <Pressable
      accessibilityRole="button"
      onPress={onPress}
      style={[styles.filterButton, active && styles.filterButtonActive]}
    >
      <Text style={[styles.filterText, active && styles.filterTextActive]}>
        {label}
      </Text>
    </Pressable>
  );
}

export function CountLine({
  item,
  canEdit,
  value,
  onChange,
}: {
  item: CountItem;
  canEdit: boolean;
  value: string;
  onChange: (value: string) => void;
}) {
  return (
    <View style={styles.lineCard}>
      <View style={styles.lineHeader}>
        <View style={styles.itemCodeBadge}>
          <Text style={styles.itemCodeText}>{item.item_code}</Text>
        </View>
        {item.batch_number ? (
          <Text style={styles.batchLabel}>Batch {item.batch_number}</Text>
        ) : null}
        {item.serial_number ? (
          <Text style={styles.batchLabel}>Serial {item.serial_number}</Text>
        ) : null}
      </View>
      <Text style={styles.itemName}>{item.item_name}</Text>
      <Text style={styles.itemLocation}>{item.location}</Text>
      <View style={styles.quantityRow}>
        <View style={styles.expectedBox}>
          <Text style={styles.quantityLabel}>
            {item.expected_quantity === null ? 'Physical count' : 'Expected'}
          </Text>
          {item.expected_quantity === null ? (
            <Text style={styles.blindHint}>System quantity hidden</Text>
          ) : (
            <Text style={styles.expectedValue}>
              {item.expected_quantity} {item.unit ?? ''}
            </Text>
          )}
        </View>
        <View style={styles.countInputGroup}>
          <Text style={styles.quantityLabel}>
            Counted {item.unit ? `(${item.unit})` : ''}
          </Text>
          {canEdit ? (
            <TextInput
              accessibilityLabel={`Physical count for ${item.item_name}`}
              keyboardType="decimal-pad"
              placeholder="0"
              placeholderTextColor={colors.muted}
              value={value}
              onChangeText={onChange}
              style={styles.quantityInput}
            />
          ) : (
            <Text style={styles.readOnlyQuantity}>
              {item.counted_quantity ?? '—'}
            </Text>
          )}
        </View>
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  primaryButton: {
    minHeight: 50,
    alignItems: 'center',
    justifyContent: 'center',
    borderRadius: 12,
    backgroundColor: colors.navy,
    paddingHorizontal: 18,
    marginTop: 20,
  },
  disabled: { opacity: 0.48 },
  primaryButtonText: { color: '#FFFFFF', fontSize: 15, fontWeight: '800' },
  message: {
    backgroundColor: colors.redSoft,
    borderRadius: 10,
    paddingHorizontal: 12,
    paddingVertical: 10,
    marginTop: 12,
  },
  successMessage: { backgroundColor: colors.greenSoft },
  messageText: { color: colors.red, fontSize: 12, lineHeight: 17, fontWeight: '600' },
  successText: { color: colors.green },
  statusPill: { paddingHorizontal: 9, paddingVertical: 5, borderRadius: 20 },
  statusReady: { backgroundColor: colors.amberSoft },
  statusActive: { backgroundColor: colors.greenSoft },
  statusDone: { backgroundColor: colors.navySoft },
  statusText: {
    color: colors.green,
    textTransform: 'capitalize',
    fontSize: 10,
    fontWeight: '800',
  },
  statusReadyText: { color: colors.amber },
  filterButton: {
    borderRadius: 18,
    backgroundColor: '#eef2f7',
    paddingHorizontal: 13,
    paddingVertical: 8,
  },
  filterButtonActive: { backgroundColor: colors.navy },
  filterText: { color: colors.muted, fontSize: 12, fontWeight: '700' },
  filterTextActive: { color: '#FFFFFF' },
  lineCard: {
    backgroundColor: colors.surface,
    borderRadius: 16,
    padding: 15,
    borderWidth: 1,
    borderColor: colors.border,
    marginBottom: 10,
  },
  lineHeader: {
    flexDirection: 'row',
    alignItems: 'center',
    flexWrap: 'wrap',
    gap: 7,
  },
  itemCodeBadge: {
    backgroundColor: colors.navySoft,
    paddingHorizontal: 8,
    paddingVertical: 5,
    borderRadius: 6,
  },
  itemCodeText: { color: colors.navy, fontSize: 11, fontWeight: '800' },
  batchLabel: { color: colors.muted, fontSize: 11 },
  itemName: { color: colors.ink, fontSize: 15, fontWeight: '700', marginTop: 10 },
  itemLocation: { color: colors.muted, fontSize: 12, marginTop: 4 },
  quantityRow: {
    flexDirection: 'row',
    gap: 12,
    marginTop: 16,
    alignItems: 'flex-end',
  },
  expectedBox: { flex: 1, paddingBottom: 8 },
  quantityLabel: {
    color: colors.muted,
    fontSize: 11,
    fontWeight: '700',
    marginBottom: 6,
  },
  expectedValue: { color: colors.ink, fontSize: 15, fontWeight: '700' },
  blindHint: { color: colors.muted, fontSize: 12 },
  countInputGroup: { width: 128 },
  quantityInput: {
    height: 42,
    borderWidth: 1,
    borderColor: colors.border,
    borderRadius: 9,
    paddingHorizontal: 10,
    color: colors.ink,
    fontSize: 16,
    fontWeight: '700',
    backgroundColor: colors.field,
  },
  readOnlyQuantity: {
    color: colors.ink,
    fontSize: 16,
    fontWeight: '700',
    paddingVertical: 9,
  },
});
