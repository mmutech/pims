import { useState } from 'react';
import { Redirect } from 'expo-router';
import {
  ActivityIndicator,
  KeyboardAvoidingView,
  Platform,
  ScrollView,
  StyleSheet,
  Text,
  useWindowDimensions,
  View,
} from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { ShieldCheck } from 'lucide-react-native';
import { useAuth } from '../auth/AuthProvider';
import { BackButton } from '../components/BackButton';
import { Message, PrimaryButton } from '../components/CountUi';
import { PasswordField } from '../components/ProfileUi';
import { colors } from '../theme';

export default function ChangePasswordScreen() {
  const { width } = useWindowDimensions();
  const horizontalPadding = width >= 900 ? 32 : width >= 600 ? 24 : 20;
  const { token, loading, changePassword } = useAuth();
  const [currentPassword, setCurrentPassword] = useState('');
  const [password, setPassword] = useState('');
  const [confirmation, setConfirmation] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [success, setSuccess] = useState(false);

  const passwordsMatch = password === confirmation;
  const canSubmit =
    currentPassword.trim() !== '' &&
    password.trim() !== '' &&
    passwordsMatch &&
    !busy;

  const handleSubmit = async () => {
    if (!canSubmit) return;

    setBusy(true);
    setError('');
    setSuccess(false);
    try {
      await changePassword(currentPassword, password);
      setCurrentPassword('');
      setPassword('');
      setConfirmation('');
      setSuccess(true);
    } catch (submitError) {
      setError(errorMessage(submitError));
    } finally {
      setBusy(false);
    }
  };

  if (loading) {
    return (
      <View style={styles.centered}>
        <ActivityIndicator size="large" color={colors.navy} />
      </View>
    );
  }

  if (!token) return <Redirect href="/login" />;

  return (
    <SafeAreaView style={styles.safeArea}>
      <KeyboardAvoidingView
        behavior={Platform.OS === 'ios' ? 'padding' : 'height'}
        style={styles.flex}
      >
        <ScrollView
          contentContainerStyle={styles.scrollContent}
          keyboardShouldPersistTaps="handled"
        >
          <View
            style={[styles.page, { paddingHorizontal: horizontalPadding }]}
          >
            <View style={styles.headerRow}>
              <BackButton />
              <View style={styles.headerCopy}>
                <Text style={styles.eyebrow}>ACCOUNT SECURITY</Text>
                <Text style={styles.title}>Change password</Text>
              </View>
            </View>

            <View style={styles.introCard}>
              <View style={styles.introIcon}>
                <ShieldCheck size={22} color={colors.navy} strokeWidth={1.9} />
              </View>
              <View style={styles.introText}>
                <Text style={styles.introTitle}>Keep your account secure</Text>
                <Text style={styles.introBody}>
                  Use a unique password with at least eight characters. Other
                  devices signed in to this account will be disconnected.
                </Text>
              </View>
            </View>

            <View style={styles.formCard}>
              <PasswordField
                label="Current password"
                value={currentPassword}
                onChangeText={(value) => {
                  setCurrentPassword(value);
                  setError('');
                  setSuccess(false);
                }}
                placeholder="Enter your current password"
                autoComplete="current-password"
              />
              <PasswordField
                label="New password"
                value={password}
                onChangeText={(value) => {
                  setPassword(value);
                  setError('');
                  setSuccess(false);
                }}
                placeholder="Enter a new password"
                autoComplete="new-password"
                returnKeyType="next"
              />
              <PasswordField
                label="Confirm new password"
                value={confirmation}
                onChangeText={(value) => {
                  setConfirmation(value);
                  setError('');
                  setSuccess(false);
                }}
                placeholder="Re-enter your new password"
                autoComplete="new-password"
                returnKeyType="done"
                onSubmitEditing={() => void handleSubmit()}
              />

              {!passwordsMatch && confirmation.length > 0 ? (
                <Text style={styles.validationText}>
                  New passwords do not match.
                </Text>
              ) : null}

              {error ? <Message text={error} /> : null}
              {success ? (
                <Message text="Password changed successfully." tone="success" />
              ) : null}

              <View style={styles.buttonRow}>
                <PrimaryButton
                  label="Change password"
                  loading={busy}
                  disabled={!canSubmit}
                  onPress={() => void handleSubmit()}
                />
              </View>
            </View>
          </View>
        </ScrollView>
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}

function errorMessage(error: unknown): string {
  return error instanceof Error
    ? error.message
    : 'Could not change your password. Please try again.';
}

const styles = StyleSheet.create({
  safeArea: { flex: 1, backgroundColor: colors.background },
  flex: { flex: 1 },
  scrollContent: { paddingBottom: 32, flexGrow: 1 },
  page: { width: '100%', maxWidth: 720, alignSelf: 'center', paddingTop: 18 },
  centered: {
    flex: 1,
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: colors.background,
  },
  headerRow: { flexDirection: 'row', alignItems: 'center', gap: 12 },
  headerCopy: { flex: 1, minWidth: 0 },
  eyebrow: {
    color: colors.navy,
    fontSize: 11,
    fontWeight: '800',
    letterSpacing: 1.5,
  },
  title: {
    color: colors.ink,
    fontSize: 25,
    fontWeight: '800',
    marginTop: 4,
  },
  introCard: {
    flexDirection: 'row',
    gap: 13,
    marginTop: 24,
    padding: 17,
    borderRadius: 18,
    backgroundColor: colors.navySoft,
    borderWidth: 1,
    borderColor: colors.border,
  },
  introIcon: {
    width: 40,
    height: 40,
    borderRadius: 13,
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: colors.surface,
  },
  introText: { flex: 1, minWidth: 0 },
  introTitle: {
    color: colors.ink,
    fontSize: 15,
    fontWeight: '800',
  },
  introBody: {
    color: colors.muted,
    fontSize: 13,
    lineHeight: 19,
    marginTop: 4,
  },
  formCard: {
    backgroundColor: colors.surface,
    borderRadius: 18,
    borderWidth: 1,
    borderColor: colors.border,
    padding: 18,
    marginTop: 18,
  },
  validationText: {
    color: colors.red,
    fontSize: 12,
    marginTop: -8,
    marginBottom: 12,
  },
  buttonRow: { marginTop: 6 },
});
