import { useState } from 'react';
import {
  View, Text, StyleSheet, ScrollView, TouchableOpacity, Alert, Switch,
} from 'react-native';
import { useRouter } from 'expo-router';
import { Ionicons } from '@expo/vector-icons';
import { LinearGradient } from 'expo-linear-gradient';
import { useAuthStore } from '../../src/stores/authStore';
import { COLORS, FONTS, SPACING, RADIUS, SHADOW } from '../../src/constants/theme';

export default function ProviderProfileScreen() {
  const { user, logout } = useAuthStore();
  const router = useRouter();
  const [notifs, setNotifs] = useState(true);

  const handleLogout = () => {
    Alert.alert('Logout', 'Are you sure you want to logout?', [
      { text: 'Cancel', style: 'cancel' },
      { text: 'Logout', style: 'destructive', onPress: async () => { await logout(); router.replace('/(auth)/login'); } },
    ]);
  };

  const menuItems = [
    { icon: 'person-outline',             label: 'Edit Profile',    onPress: () => Alert.alert('Coming soon') },
    { icon: 'lock-closed-outline',        label: 'Change Password', onPress: () => Alert.alert('Coming soon') },
    { icon: 'grid-outline',               label: 'My Listings',     onPress: () => router.push('/(provider)/listings') },
    { icon: 'receipt-outline',            label: 'My Bookings',     onPress: () => router.push('/(provider)/bookings') },
    { icon: 'help-circle-outline',        label: 'Help & Support',  onPress: () => Alert.alert('Coming soon') },
    { icon: 'information-circle-outline', label: 'About',           onPress: () => Alert.alert('Coming soon') },
  ];

  return (
    <ScrollView style={styles.container} contentContainerStyle={{ paddingBottom: 40 }}>

      {/* Header — coral gradient */}
      <LinearGradient colors={COLORS.gradient} style={styles.header}>
        <View style={styles.avatar}>
          <Text style={styles.avatarText}>
            {(user?.full_name ?? 'P').charAt(0).toUpperCase()}
          </Text>
        </View>
        <Text style={styles.name}>{user?.full_name ?? 'Provider'}</Text>
        <Text style={styles.email}>{user?.email}</Text>
        <View style={styles.badgeRow}>
          <View style={styles.badge}>
            <Ionicons name="storefront-outline" size={12} color={COLORS.white} />
            <Text style={styles.badgeText}>Local Provider</Text>
          </View>
          {user?.barangay && (
            <View style={styles.badge}>
              <Ionicons name="location-outline" size={12} color={COLORS.white} />
              <Text style={styles.badgeText}>{user.barangay}</Text>
            </View>
          )}
        </View>
      </LinearGradient>

      {/* Info Cards */}
      <View style={styles.infoRow}>
        {[
          { label: 'Status', value: 'Active',   icon: 'checkmark-circle', color: COLORS.success   },
          { label: 'Role',   value: 'Provider', icon: 'storefront',       color: COLORS.secondary },
        ].map(item => (
          <View key={item.label} style={styles.infoCard}>
            <Ionicons name={item.icon as any} size={20} color={item.color} />
            <Text style={styles.infoValue}>{item.value}</Text>
            <Text style={styles.infoLabel}>{item.label}</Text>
          </View>
        ))}
      </View>

      {/* Notifications Toggle */}
      <View style={styles.section}>
        <View style={styles.menuItem}>
          <View style={styles.menuLeft}>
            <View style={[styles.menuIcon, { backgroundColor: COLORS.primary + '15' }]}>
              <Ionicons name="notifications-outline" size={18} color={COLORS.primary} />
            </View>
            <Text style={styles.menuLabel}>Notifications</Text>
          </View>
          <Switch
            value={notifs}
            onValueChange={setNotifs}
            trackColor={{ false: COLORS.border, true: COLORS.primary + '80' }}
            thumbColor={notifs ? COLORS.primary : COLORS.textMuted}
          />
        </View>
      </View>

      {/* Menu Items */}
      <View style={styles.section}>
        {menuItems.map((item, i) => (
          <TouchableOpacity
            key={item.label}
            style={[styles.menuItem, i < menuItems.length - 1 && styles.menuItemBorder]}
            onPress={item.onPress}
          >
            <View style={styles.menuLeft}>
              <View style={[styles.menuIcon, { backgroundColor: COLORS.primary + '15' }]}>
                <Ionicons name={item.icon as any} size={18} color={COLORS.primary} />
              </View>
              <Text style={styles.menuLabel}>{item.label}</Text>
            </View>
            <Ionicons name="chevron-forward" size={16} color={COLORS.textMuted} />
          </TouchableOpacity>
        ))}
      </View>

      {/* Logout */}
      <TouchableOpacity style={styles.logoutBtn} onPress={handleLogout}>
        <Ionicons name="log-out-outline" size={20} color={COLORS.danger} />
        <Text style={styles.logoutText}>Logout</Text>
      </TouchableOpacity>

      <Text style={styles.version}>Opol Tourism v1.0.0</Text>
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  container:      { flex: 1, backgroundColor: COLORS.background },

  // Header
  header:         { paddingTop: 70, paddingBottom: 32, alignItems: 'center', gap: 6 },
  avatar:         { width: 80, height: 80, borderRadius: 40, backgroundColor: 'rgba(255,255,255,0.28)', justifyContent: 'center', alignItems: 'center', marginBottom: 8 },
  avatarText:     { color: COLORS.white, fontSize: FONTS.sizes.h1, fontWeight: '700' },
  name:           { color: COLORS.white, fontSize: FONTS.sizes.xl, fontWeight: '700' },
  email:          { color: 'rgba(255,255,255,0.82)', fontSize: FONTS.sizes.sm },
  badgeRow:       { flexDirection: 'row', gap: 8, marginTop: 4 },
  badge:          { flexDirection: 'row', alignItems: 'center', gap: 4, backgroundColor: 'rgba(255,255,255,0.22)', borderRadius: RADIUS.full, paddingHorizontal: 10, paddingVertical: 4 },
  badgeText:      { color: COLORS.white, fontSize: FONTS.sizes.xs },

  // Info Cards
  infoRow:        { flexDirection: 'row', gap: 12, padding: SPACING.md, marginTop: -16 },
  infoCard:       { flex: 1, backgroundColor: COLORS.white, borderRadius: RADIUS.lg, padding: SPACING.md, alignItems: 'center', gap: 4, ...SHADOW },
  infoValue:      { fontSize: FONTS.sizes.md, fontWeight: '700', color: COLORS.text },
  infoLabel:      { fontSize: FONTS.sizes.xs, color: COLORS.textMuted },

  // Menu
  section:        { backgroundColor: COLORS.white, borderRadius: RADIUS.lg, marginHorizontal: SPACING.md, marginBottom: SPACING.md, ...SHADOW },
  menuItem:       { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', padding: SPACING.md },
  menuItemBorder: { borderBottomWidth: 1, borderBottomColor: COLORS.border },
  menuLeft:       { flexDirection: 'row', alignItems: 'center', gap: 12 },
  menuIcon:       { width: 36, height: 36, borderRadius: 18, justifyContent: 'center', alignItems: 'center' },
  menuLabel:      { fontSize: FONTS.sizes.sm, fontWeight: '600', color: COLORS.text },

  // Logout
  logoutBtn:      { flexDirection: 'row', alignItems: 'center', justifyContent: 'center', gap: 8, marginHorizontal: SPACING.md, marginBottom: SPACING.md, backgroundColor: COLORS.danger + '12', borderWidth: 1, borderColor: COLORS.danger + '35', borderRadius: RADIUS.lg, paddingVertical: 14 },
  logoutText:     { color: COLORS.danger, fontSize: FONTS.sizes.md, fontWeight: '700' },
  version:        { textAlign: 'center', color: COLORS.textMuted, fontSize: FONTS.sizes.xs, marginBottom: SPACING.md },
});