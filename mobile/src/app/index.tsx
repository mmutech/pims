import { Redirect } from 'expo-router';
import { ActivityIndicator, StyleSheet, Text, View } from 'react-native';
import { useAuth } from '../auth/AuthProvider';
import { colors } from '../theme';

export default function IndexRoute() {
  const { token, loading } = useAuth();

  if (loading) {
    return (
      <View style={styles.container}>
        <ActivityIndicator size="large" color={colors.navy} />
        <Text style={styles.caption}>Loading your workspace…</Text>
      </View>
    );
  }

  return <Redirect href={token ? '/(tabs)/index' : '/login'} />;
}

const styles = StyleSheet.create({
  container: {
    flex: 1,
    alignItems: 'center',
    justifyContent: 'center',
    backgroundColor: colors.background,
  },
  caption: { color: colors.muted, fontSize: 14, marginTop: 12 },
});
