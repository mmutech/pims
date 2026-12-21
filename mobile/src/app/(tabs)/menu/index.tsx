import { Redirect, useRouter } from 'expo-router';
import {
  ActivityIndicator,
  Pressable,
  ScrollView,
  StyleSheet,
  Text,
  useWindowDimensions,
  View,
} from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { ArrowUpRight, FileText, PackageCheck, PackagePlus } from 'lucide-react-native';
import { useAuth } from '../../../auth/AuthProvider';
import { route } from '../../../components/DistributionUi';
import { colors } from '../../../theme';

export default function MenuScreen() {
  const router = useRouter();
  const { width } = useWindowDimensions();
  const { token, loading } = useAuth();
  const cardWidth = width >= 700 ? '31.5%' : '100%';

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
      <ScrollView contentContainerStyle={styles.content}>
        <Text style={styles.eyebrow}>WORKSPACE</Text>
        <Text style={styles.title}>Menu</Text>
        <Text style={styles.subtitle}>Access your inventory and operations tools.</Text>

        <View style={styles.grid}>
          <MenuCard
            width={cardWidth}
            title="Distribution"
            copy="Requisitions, issues, transfers, and returns."
            icon={FileText}
            iconColor={colors.green}
            iconBg={colors.greenSoft}
            onPress={() => router.push(route('/documents'))}
          />
          <MenuCard
            width={cardWidth}
            title="Receiving"
            copy="Receipt advices, GRNs, and supplier returns."
            icon={PackagePlus}
            iconColor={colors.navy}
            iconBg={colors.navySoft}
            onPress={() => router.push(route('/receiving'))}
          />
          <MenuCard
            width={cardWidth}
            title="Stock count"
            copy="Assigned physical stock counts."
            icon={PackageCheck}
            iconColor={colors.navy}
            iconBg={colors.navySoft}
            onPress={() => router.push(route('/counts'))}
          />
        </View>
      </ScrollView>
    </SafeAreaView>
  );
}

function MenuCard({
  width,
  title,
  copy,
  icon: Icon,
  iconColor,
  iconBg,
  onPress,
}: {
  width: string | number;
  title: string;
  copy: string;
  icon: typeof FileText;
  iconColor: string;
  iconBg: string;
  onPress: () => void;
}) {
  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={`Open ${title}`}
      onPress={onPress}
      style={({ pressed }) => [styles.card, { width }, pressed && styles.pressed]}
    >
      <View style={styles.cardTop}>
        <View style={[styles.iconWrap, { backgroundColor: iconBg }]}>
          <Icon size={22} color={iconColor} strokeWidth={2} />
        </View>
        <ArrowUpRight size={18} color={iconColor} />
      </View>
      <Text style={styles.cardTitle}>{title}</Text>
      <Text style={styles.cardCopy}>{copy}</Text>
    </Pressable>
  );
}

const styles = StyleSheet.create({
  safeArea: { flex: 1, backgroundColor: colors.background },
  centered: {
    flex: 1,
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: colors.background,
  },
  content: {
    width: '100%',
    maxWidth: 760,
    alignSelf: 'center',
    paddingHorizontal: 20,
    paddingTop: 24,
    paddingBottom: 32,
  },
  eyebrow: {
    color: colors.navy,
    fontSize: 11,
    fontWeight: '800',
    letterSpacing: 1.5,
  },
  title: { color: colors.ink, fontSize: 28, fontWeight: '800', marginTop: 6 },
  subtitle: { color: colors.muted, fontSize: 14, marginTop: 6, marginBottom: 22 },
  grid: { flexDirection: 'row', flexWrap: 'wrap', gap: 14 },
  card: {
    minHeight: 140,
    backgroundColor: colors.surface,
    borderWidth: 1,
    borderColor: colors.border,
    borderRadius: 18,
    padding: 16,
  },
  cardTop: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'flex-start',
    marginBottom: 16,
  },
  iconWrap: {
    width: 42,
    height: 42,
    borderRadius: 13,
    alignItems: 'center',
    justifyContent: 'center',
  },
  cardTitle: { color: colors.ink, fontSize: 16, fontWeight: '800' },
  cardCopy: { color: colors.muted, fontSize: 13, lineHeight: 18, marginTop: 6 },
  pressed: { opacity: 0.75 },
});
