export const COLORS = {
  // ── Brand (matching web) ──────────────────────────────
  primary:       '#e85d4f',   // coral
  primaryDark:   '#c73e2f',   // coral dark
  secondary:     '#2d6a4f',   // teal
  secondaryLight:'#40916c',   // teal light

  // ── UI ────────────────────────────────────────────────
  success:       '#0e9f6e',
  danger:        '#e85d4f',
  warning:       '#f59e0b',
  white:         '#ffffff',
  warmWhite:     '#fefcf8',
  sand:          '#f0ebe0',
  background:    '#fdf5ef',
  text:          '#2d1f1c',   // ink
  textSecondary: '#5c4038',   // ink-2
  textMuted:     '#9b7b6e',   // ink-3
  border:        '#f0e4dc',

  // ── Gradients ─────────────────────────────────────────
  gradient:      ['#e85d4f', '#c73e2f'] as [string, string],
  gradientBrand: ['#e85d4f', '#2d6a4f'] as [string, string],
  gradientDark:  ['#1a3a2a', '#2d5a40'] as [string, string],
  guideGradient: ['#1a3a2a', '#2d5a40'] as [string, string],  // ← added
};

export const FONTS = {
  sizes: { xs: 11, sm: 13, md: 15, lg: 17, xl: 20, xxl: 24, h1: 32 },
};

export const SPACING = { xs: 4, sm: 8, md: 16, lg: 24, xl: 32, xxl: 48 };
export const RADIUS  = { sm: 6, md: 10, lg: 16, xl: 24, full: 999 };
export const SHADOW  = {
  shadowColor:   '#000',
  shadowOffset:  { width: 0, height: 4 },
  shadowOpacity: 0.10,
  shadowRadius:  12,
  elevation:     4,
};