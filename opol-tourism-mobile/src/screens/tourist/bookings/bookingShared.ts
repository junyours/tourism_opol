// ── Shared design tokens ──────────────────────────────────────
  export const T = {
    coral:     '#e85d4f',   // primary red
    coralDark: '#c73e2f',   // deep red
    teal:      '#c73e2f',   // ← was green, now deep red (used as accent throughout)
    tealLight: '#e85d4f',   // ← was teal light, now coral
    ink:       '#2d1f1c',
    ink2:      '#5c4038',
    ink3:      '#9b7b6e',
    warmWhite: '#fefcf8',
    sand:      '#fff0ee',   // red-tinted surface
    border:    '#fce4e1',   // red-tinted border
    success:   '#0e9f6e',
    white:     '#ffffff',
    bg:        '#fff8f7',   // warm white background
    amber:     '#f59e0b',
    amberBg:   '#fef3c7',
    red:       '#ef4444',
    redBg:     '#fee2e2',
    purple:    '#7c3aed',
    purpleBg:  '#ede9fe',
    blue:      '#3b82f6',
    blueBg:    '#dbeafe',
  };

  // ── Shared types ──────────────────────────────────────────────
  export interface Spot {
    id: string;
    name: string;
    slug: string;
    description?: string;
    image_url?: string;
    images?: string[];
    barangay_id?: number;
    address?: string;
    entrance_fee?: number;
    average_rating?: number;
    total_visits?: number;
  }
  export interface Guide {
    id: string;
    full_name: string;
    bio?: string;
    avatar_url?: string;
    guide_rate: number;
    guide_rate_excess?: number;
    avg_rating?: number;
    total_tours?: number;
    phone?: string;
  }
  export interface Service {
    id: string;
    name: string;
    description?: string;
    price_min?: number;
    price_max?: number;
    unit?: string;
    image_url?: string;
    provider_name?: string;
    contact_phone?: string;
    provider_id?: string;
  }
  export interface Package {
    id: string;
    name: string;
    description?: string;
    price: number;
    image_url?: string;
    images?: string[];
    inclusions?: string;
    spot_ids?: string[];
    spots?: Spot[];
    duration_days?: number;
    max_pax?: number;
    is_archived: boolean;
  }
  export interface Booking {
    id: string;
    booking_type: 'package' | 'custom' | 'service_only';
    label: string;
    date: string;
    status: 'pending' | 'approved' | 'rejected' | 'completed' | 'paid';
    total: number;
    rejection_reason?: string;
  }

  // ── Status config ─────────────────────────────────────────────
  export const STATUS_CONFIG: Record<string, { color: string; bg: string; label: string; icon: string }> = {
    pending:   { color: '#f59e0b', bg: '#fef3c7', label: 'Pending',   icon: 'time-outline' },
    approved:  { color: '#e85d4f', bg: '#fff0ee', label: 'Approved',  icon: 'checkmark-circle-outline' },
    rejected:  { color: '#ef4444', bg: '#fee2e2', label: 'Rejected',  icon: 'close-circle-outline' },
    completed: { color: '#7c3aed', bg: '#ede9fe', label: 'Completed', icon: 'ribbon-outline' },
    paid:      { color: '#3b82f6', bg: '#dbeafe', label: 'Paid',      icon: 'card-outline' },
  };

  // ── Helpers ───────────────────────────────────────────────────
  // Every booking type needs at least 3 days' notice, so the first date offered
  // is 3 days from today. Still returns `daysAhead` dates.
  export const MIN_LEAD_DAYS = 3;
  export function getAvailableDates(daysAhead = 30): Date[] {
    const days: Date[] = [];
    for (let i = MIN_LEAD_DAYS; i < MIN_LEAD_DAYS + daysAhead; i++) {
      const d = new Date();
      d.setDate(d.getDate() + i);
      days.push(d);
    }
    return days;
  }
  // FIX: previously used d.toISOString().split('T')[0], which always
  // converts to UTC first. Any local time between midnight and (UTC
  // offset) hours — e.g. 12:00am–8:00am in the Philippines, UTC+8 —
  // would convert to the PREVIOUS day in UTC, silently returning the
  // wrong date string while the visible day number (d.getDate(), which
  // correctly uses local time) still showed the real day. That
  // mismatch between a correct visible label and a wrong underlying
  // string was the actual cause of dates appearing to not match what
  // was tapped. Now builds the string directly from local date
  // components — never touches UTC at all, so it can't drift by a day
  // regardless of time-of-day or timezone offset.
  export function fmtDate(d: Date): string {
    const year = d.getFullYear();
    const month = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
  }
  export function displayDate(dateStr: string): string {
    return new Date(dateStr).toLocaleDateString('en-PH', {
      weekday: 'short', month: 'short', day: 'numeric', year: 'numeric',
    });
  }
  export function formatPeso(amount: number | string | null | undefined): string {
  const n = Math.round((Number(amount) || 0) * 100) / 100;
  const [whole, cents] = Math.abs(n).toFixed(2).split('.');
  return `${n < 0 ? '-' : ''}₱${whole.replace(/\B(?=(\d{3})+(?!\d))/g, ',')}.${cents}`;
}