import { useRouter, type Href } from 'expo-router';
import { Pressable, StyleSheet } from 'react-native';
import { ChevronLeft } from 'lucide-react-native';
import { colors } from '../theme';

interface BackButtonProps {
  fallback?: Href;
  onPress?: () => void;
  label?: string;
}

export function BackButton({
  fallback = '/(tabs)',
  onPress,
  label = 'Go back',
}: BackButtonProps) {
  const router = useRouter();

  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={label}
      onPress={() =>
        onPress ? onPress() : router.canGoBack() ? router.back() : router.replace(fallback)
      }
      style={({ pressed }) => [styles.button, pressed && styles.pressed]}
    >
      <ChevronLeft size={26} color={colors.ink} strokeWidth={2} />
    </Pressable>
  );
}

const styles = StyleSheet.create({
  button: {
    width: 40,
    height: 40,
    // borderRadius: 13,
    // backgroundColor: colors.surface,
    // borderWidth: 1,
    // borderColor: colors.border,
    alignItems: 'center',
    justifyContent: 'center',
  },
  pressed: { opacity: 0.78 },
});
