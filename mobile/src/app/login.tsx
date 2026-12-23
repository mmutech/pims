import { useState } from 'react';
import { useRouter } from 'expo-router';
import {
  KeyboardAvoidingView,
  Platform,
  ScrollView,
  StyleSheet,
  Text,
  TextInput,
  useWindowDimensions,
  View,
} from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { Warehouse } from 'lucide-react-native';
import { useAuth } from '../auth/AuthProvider';
import { Message, PrimaryButton } from '../components/CountUi';
import { colors } from '../theme';

export default function LoginScreen() {
  const router = useRouter();
  const { width, height } = useWindowDimensions();
  const compact = width < 380;
  const horizontalPadding = width >= 700 ? 32 : compact ? 16 : 24;
  const loginMaxWidth = width >= 700 ? 480 : undefined;
  const { signIn, message: sessionMessage } = useAuth();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [message, setMessage] = useState('');
  const [busy, setBusy] = useState(false);

  const handleLogin = async () => {
    setBusy(true);
    setMessage('');
    try {
      await signIn(email.trim(), password);
      router.replace('/(tabs)');
    } catch (error) {
      setMessage(errorMessage(error));
    } finally {
      setBusy(false);
    }
  };

  return (
    <SafeAreaView style={styles.safeArea}>
      <KeyboardAvoidingView
        style={[styles.page, { paddingHorizontal: horizontalPadding }]}
        behavior={Platform.OS === 'ios' ? 'padding' : undefined}
      >
        <ScrollView
          contentContainerStyle={[
            styles.loginContent,
            { maxWidth: loginMaxWidth, minHeight: height - 40 },
          ]}
          keyboardShouldPersistTaps="handled"
        >
        <View style={styles.brandMark}>
          <Warehouse size={30} color="#FFFFFF" strokeWidth={2} />
        </View>
        <Text style={styles.eyebrow}>PIMS</Text>
        <Text style={styles.title}>Make every move count.</Text>
        <Text style={styles.subtitle}>
          Sign in to access your scheduled stock counts.
        </Text>

        <View style={styles.loginCard}>
          <Text style={styles.fieldLabel}>Work email</Text>
          <TextInput
            autoCapitalize="none"
            autoCorrect={false}
            autoComplete="email"
            keyboardType="email-address"
            placeholder="you@company.com"
            placeholderTextColor={colors.muted}
            value={email}
            onChangeText={setEmail}
            style={styles.input}
          />
          <Text style={[styles.fieldLabel, styles.passwordLabel]}>Password</Text>
          <TextInput
            autoCapitalize="none"
            autoCorrect={false}
            autoComplete="password"
            placeholder="Enter your password"
            placeholderTextColor={colors.muted}
            secureTextEntry
            value={password}
            onChangeText={setPassword}
            onSubmitEditing={() => void handleLogin()}
            style={styles.input}
          />
          {sessionMessage ? <Message text={sessionMessage} /> : null}
          {message ? <Message text={message} /> : null}
          <PrimaryButton
            disabled={busy || email.trim() === '' || password === ''}
            label="Sign in"
            loading={busy}
            onPress={() => void handleLogin()}
          />
        </View>
        <Text style={styles.caption}>
          Secure access to your assigned warehouses
        </Text>
        </ScrollView>
      </KeyboardAvoidingView>
    </SafeAreaView>
  );
}

function errorMessage(error: unknown): string {
  return error instanceof Error
    ? error.message
    : 'Something went wrong. Please try again.';
}

const styles = StyleSheet.create({
  safeArea: { flex: 1, backgroundColor: colors.background },
  page: { flex: 1, justifyContent: 'center' },
  loginContent: {
    flexGrow: 1,
    width: '100%',
    alignSelf: 'center',
    justifyContent: 'center',
  },
  brandMark: {
    width: 54,
    height: 54,
    borderRadius: 18,
    backgroundColor: colors.navy,
    alignItems: 'center',
    justifyContent: 'center',
    marginBottom: 24,
  },
  brandMarkText: { color: '#FFFFFF', fontSize: 26, fontWeight: '800' },
  eyebrow: {
    color: colors.navy,
    fontWeight: '800',
    fontSize: 11,
    letterSpacing: 1.5,
  },
  title: {
    color: colors.ink,
    fontSize: 34,
    lineHeight: 40,
    fontWeight: '800',
    marginTop: 10,
  },
  subtitle: { color: colors.muted, fontSize: 15, lineHeight: 23, marginTop: 8 },
  loginCard: {
    backgroundColor: colors.surface,
    borderRadius: 20,
    borderWidth: 1,
    borderColor: colors.border,
    padding: 20,
    marginTop: 30,
  },
  fieldLabel: {
    color: colors.ink,
    fontSize: 13,
    fontWeight: '700',
    marginBottom: 8,
  },
  passwordLabel: { marginTop: 18 },
  input: {
    height: 50,
    borderWidth: 1,
    borderColor: colors.border,
    borderRadius: 11,
    paddingHorizontal: 14,
    color: colors.ink,
    fontSize: 15,
    backgroundColor: colors.field,
  },
  caption: {
    textAlign: 'center',
    color: colors.muted,
    fontSize: 12,
    marginTop: 22,
  },
});
