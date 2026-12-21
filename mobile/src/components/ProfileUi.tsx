import { useState } from 'react';
import type { LucideIcon } from 'lucide-react-native';
import { ChevronRight, Eye, EyeOff } from 'lucide-react-native';
import {
  Pressable,
  StyleSheet,
  Text,
  TextInput,
  View,
  type TextInputProps,
} from 'react-native';
import { colors } from '../theme';

export function PasswordField({
  label,
  value,
  onChangeText,
  placeholder,
  autoComplete,
  returnKeyType,
  onSubmitEditing,
}: {
  label: string;
  value: string;
  onChangeText: (value: string) => void;
  placeholder: string;
  autoComplete: 'current-password' | 'new-password';
  returnKeyType?: TextInputProps['returnKeyType'];
  onSubmitEditing?: TextInputProps['onSubmitEditing'];
}) {
  const [visible, setVisible] = useState(false);

  return (
    <View style={styles.fieldGroup}>
      <Text style={styles.fieldLabel}>{label}</Text>
      <View style={styles.fieldShell}>
        <TextInput
          autoCapitalize="none"
          autoComplete={autoComplete}
          autoCorrect={false}
          onChangeText={onChangeText}
          placeholder={placeholder}
          placeholderTextColor={colors.muted}
          returnKeyType={returnKeyType}
          secureTextEntry={!visible}
          style={styles.fieldInput}
          onSubmitEditing={onSubmitEditing}
          value={value}
        />
        <Pressable
          accessibilityRole="button"
          accessibilityLabel={visible ? `Hide ${label}` : `Show ${label}`}
          hitSlop={8}
          onPress={() => setVisible((current) => !current)}
          style={styles.visibilityButton}
        >
          {visible ? (
            <EyeOff size={18} color={colors.muted} strokeWidth={1.9} />
          ) : (
            <Eye size={18} color={colors.muted} strokeWidth={1.9} />
          )}
        </Pressable>
      </View>
    </View>
  );
}

export function initialsFor(name: string | null | undefined): string {
  const parts = (name ?? '')
    .split(/\s+/)
    .map((part) => part.trim())
    .filter(Boolean)
    .slice(0, 2);

  if (parts.length === 0) return 'PI';

  return parts.map((part) => part[0]?.toUpperCase() ?? '').join('');
}

export function ProfileSectionHeading({
  title,
  caption,
}: {
  title: string;
  caption?: string;
}) {
  return (
    <View style={styles.sectionHeading}>
      <Text style={styles.sectionTitle}>{title}</Text>
      {caption ? <Text style={styles.sectionCaption}>{caption}</Text> : null}
    </View>
  );
}

export function ProfileInfoRow({
  icon: Icon,
  label,
  value,
}: {
  icon: LucideIcon;
  label: string;
  value: string;
}) {
  return (
    <View style={styles.infoRow}>
      <View style={styles.infoIcon}>
        <Icon size={18} color={colors.navy} strokeWidth={1.9} />
      </View>
      <View style={styles.infoText}>
        <Text style={styles.infoLabel}>{label}</Text>
        <Text style={styles.infoValue} numberOfLines={2}>
          {value}
        </Text>
      </View>
    </View>
  );
}

export function ProfileActionRow({
  icon: Icon,
  title,
  subtitle,
  onPress,
  disabled = false,
  danger = false,
}: {
  icon: LucideIcon;
  title: string;
  subtitle: string;
  onPress: () => void;
  disabled?: boolean;
  danger?: boolean;
}) {
  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={title}
      disabled={disabled}
      onPress={onPress}
      style={({ pressed }) => [
        styles.actionRow,
        pressed && !disabled && styles.actionRowPressed,
        disabled && styles.actionRowDisabled,
      ]}
    >
      <View style={[styles.actionIcon, danger && styles.actionIconDanger]}>
        <Icon
          size={19}
          color={danger ? colors.red : colors.navy}
          strokeWidth={1.9}
        />
      </View>
      <View style={styles.actionText}>
        <Text style={[styles.actionTitle, danger && styles.actionTitleDanger]}>
          {title}
        </Text>
        <Text style={styles.actionSubtitle}>{subtitle}</Text>
      </View>
      <ChevronRight size={18} color={colors.muted} strokeWidth={2} />
    </Pressable>
  );
}

const styles = StyleSheet.create({
  fieldGroup: { marginBottom: 18 },
  fieldLabel: {
    color: colors.ink,
    fontSize: 13,
    fontWeight: '700',
    marginBottom: 8,
  },
  fieldShell: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: colors.field,
    borderColor: colors.border,
    borderRadius: 14,
    borderWidth: 1,
    paddingRight: 12,
  },
  fieldInput: {
    flex: 1,
    color: colors.ink,
    fontSize: 15,
    minHeight: 50,
    paddingHorizontal: 14,
  },
  visibilityButton: {
    width: 30,
    height: 30,
    alignItems: 'center',
    justifyContent: 'center',
  },
  sectionHeading: { marginTop: 28, marginBottom: 12 },
  sectionTitle: {
    color: colors.ink,
    fontSize: 16,
    fontWeight: '800',
  },
  sectionCaption: {
    color: colors.muted,
    fontSize: 13,
    marginTop: 3,
  },
  infoRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 12,
    paddingVertical: 13,
  },
  infoIcon: {
    width: 38,
    height: 38,
    borderRadius: 12,
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: colors.navySoft,
  },
  infoText: { flex: 1, minWidth: 0 },
  infoLabel: {
    color: colors.muted,
    fontSize: 12,
    fontWeight: '700',
    textTransform: 'uppercase',
    letterSpacing: 0.6,
  },
  infoValue: {
    color: colors.ink,
    fontSize: 14,
    fontWeight: '600',
    marginTop: 3,
  },
  actionRow: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 12,
    paddingVertical: 14,
  },
  actionRowPressed: { opacity: 0.65 },
  actionRowDisabled: { opacity: 0.5 },
  actionIcon: {
    width: 40,
    height: 40,
    borderRadius: 13,
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: colors.navySoft,
  },
  actionIconDanger: { backgroundColor: colors.redSoft },
  actionText: { flex: 1, minWidth: 0 },
  actionTitle: {
    color: colors.ink,
    fontSize: 15,
    fontWeight: '700',
  },
  actionTitleDanger: { color: colors.red },
  actionSubtitle: {
    color: colors.muted,
    fontSize: 13,
    marginTop: 2,
  },
});
