export const COLORS = {
  // ── Brand ─────────────────────────────────────────────
  primary:       '#e85d4f',   // coral red
  primaryDark:   '#c73e2f',   // coral dark
  secondary:     '#c73e2f',   // was teal — now deep red
  secondaryLight:'#e85d4f',   // was teal light — now coral
  // ── UI ────────────────────────────────────────────────
  success:       '#0e9f6e',
  danger:        '#e85d4f',
  warning:       '#f59e0b',
  white:         '#ffffff',
  warmWhite:     '#fefcf8',
  sand:          '#fff0ee',   // warm red-tinted sand
  background:    '#fff8f7',   // warm white with red tint
  text:          '#2d1f1c',
  textSecondary: '#5c4038',
  textMuted:     '#9b7b6e',
  border:        '#fce4e1',   // red-tinted border
  // ── Gradients ─────────────────────────────────────────
  gradient:      ['#e85d4f', '#c73e2f'] as [string, string],
  gradientBrand: ['#e85d4f', '#c73e2f'] as [string, string],  // was coral→teal
  gradientDark:  ['#7a1a1a', '#c73e2f'] as [string, string],  // was dark green
  guideGradient: ['#7a1a1a', '#c73e2f'] as [string, string],  // was dark green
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