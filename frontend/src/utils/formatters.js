import { API_ORIGIN } from '@/api/http';

/**
 * Utilitas pemformatan mata uang, waktu WIB, tanggal Indonesia, status badge, gelar XP, & fallback poster.
 */

export const POSTER_FALLBACK_SVG =
  'data:image/svg+xml;charset=UTF-8,' +
  encodeURIComponent(`
    <svg xmlns="http://www.w3.org/2000/svg" width="300" height="450" viewBox="0 0 300 450">
      <rect width="300" height="450" fill="#1C1917"/>
      <rect x="20" y="20" width="260" height="410" rx="10" fill="none" stroke="#44403C" stroke-width="1.5" stroke-dasharray="6 6"/>
      <text x="150" y="214" text-anchor="middle" fill="#D6D3D1" font-family="Georgia, serif" font-size="20" font-weight="bold">AniCine</text>
      <text x="150" y="240" text-anchor="middle" fill="#78716C" font-family="sans-serif" font-size="12">Poster Anime</text>
    </svg>
  `);

export function formatRupiah(amount) {
  return 'Rp ' + Number(amount || 0).toLocaleString('id-ID');
}

export function formatTimeWib(timeStr) {
  if (!timeStr) return '-';
  return String(timeStr).slice(0, 5) + ' WIB';
}

/**
 * Memformat durasi milidetik soundtrack (contoh: 94283 -> "1:34").
 */
export function formatDurationMs(durationMs) {
  const ms = Number(durationMs || 0);
  if (!Number.isFinite(ms) || ms <= 0) return '–';
  const totalSeconds = Math.round(ms / 1000);
  const minutes = Math.floor(totalSeconds / 60);
  const seconds = totalSeconds % 60;
  return `${minutes}:${String(seconds).padStart(2, '0')}`;
}

/**
 * Mengembalikan label dan gaya badge kategori pemakaian soundtrack anime.
 */
export function getSoundtrackUsageBadge(usageType) {
  switch (String(usageType || '').toUpperCase()) {
    case 'OPENING':
      return { label: 'Opening', short: 'OP', className: 'bg-crimson-soft text-rose-300 border-crimson/40' };
    case 'ENDING':
      return { label: 'Ending', short: 'ED', className: 'bg-ambercine-soft text-amber-300 border-amber-500/35' };
    case 'THEME_SONG':
      return { label: 'Theme Song', short: 'Theme', className: 'bg-emeraldok-soft text-emerald-300 border-emerald-500/35' };
    case 'INSERT_SONG':
      return { label: 'Insert Song', short: 'Insert', className: 'bg-sky-500/15 text-sky-300 border-sky-400/35' };
    case 'BGM':
      return { label: 'BGM', short: 'BGM', className: 'bg-subtle text-stone-200 border-white/15' };
    case 'OST_ALBUM':
      return { label: 'Album OST', short: 'Album', className: 'bg-subtle text-stone-200 border-white/15' };
    case 'SCORE_COMPOSER':
      return { label: 'Komposer', short: 'Score', className: 'bg-subtle text-stone-200 border-white/15' };
    case 'OST_TRACK':
    default:
      return { label: 'OST', short: 'OST', className: 'bg-subtle text-stone-200 border-white/15' };
  }
}

export function formatDateId(dateStr) {
  if (!dateStr) return '-';
  const parsed = new Date(dateStr.includes('T') ? dateStr : `${dateStr}T00:00:00`);
  if (Number.isNaN(parsed.getTime())) return dateStr;

  return new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
  }).format(parsed);
}

export function formatDateTimeId(dateTimeStr) {
  if (!dateTimeStr) return '-';
  const parsed = new Date(dateTimeStr);
  if (Number.isNaN(parsed.getTime())) return dateTimeStr;

  return new Intl.DateTimeFormat('id-ID', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  }).format(parsed);
}

export function getScreeningBadge(status) {
  if (status === 'NOW_SHOWING') {
    return { label: 'Sedang Tayang', className: 'bg-crimson text-white' };
  }
  if (status === 'UPCOMING') {
    return { label: 'Akan Tayang', className: 'bg-ambercine text-white' };
  }
  return { label: 'Selesai Tayang', className: 'bg-stone-600 text-stone-100' };
}

export function getAccessTypeBadge(accessType) {
  switch (accessType) {
    case 'FREE':
      return { label: 'Gratis', className: 'bg-emeraldok-soft text-emeraldok border-emerald-500/30' };
    case 'FREEMIUM':
      return { label: 'Freemium', className: 'bg-ambercine-soft text-ambercine border-amber-500/30' };
    case 'RENT':
      return { label: 'Sewa / Beli', className: 'bg-subtle text-ink-body border-white/15' };
    case 'SUBSCRIPTION':
    default:
      return { label: 'Langganan', className: 'bg-subtle text-ink-slate border-white/15' };
  }
}

export function onPosterError(event) {
  if (event?.target && event.target.src !== POSTER_FALLBACK_SVG) {
    event.target.src = POSTER_FALLBACK_SVG;
  }
}

/**
 * Mengubah path media relatif server (contoh: `/uploads/avatars/...`) menjadi URL penuh.
 */
export function resolveMediaUrl(url) {
  if (!url) return '';
  const str = String(url).trim();
  if (str.startsWith('http://') || str.startsWith('https://') || str.startsWith('data:') || str.startsWith('blob:')) {
    return str;
  }
  return `${API_ORIGIN}${str.startsWith('/') ? '' : '/'}${str}`;
}

/**
 * Konfigurasi identitas visual 6 tingkatan gelar pengguna AniCine.
 */
export const RANK_TIERS = [
  {
    level: 1,
    key: 'mortal',
    title: 'Mortal',
    min_xp: 0,
    next_xp: 50,
    rangeLabel: '0–49 XP',
    badgeClass: 'border-stone-500/35 bg-stone-500/15 text-stone-300',
    iconClass: 'text-stone-400',
    ringClass: 'ring-1 ring-stone-500/50',
    barClass: 'bg-stone-400',
  },
  {
    level: 2,
    key: 'apostle',
    title: 'Apostle',
    min_xp: 50,
    next_xp: 130,
    rangeLabel: '50–129 XP',
    badgeClass: 'border-emerald-500/40 bg-emerald-500/15 text-emerald-300',
    iconClass: 'text-emerald-400',
    ringClass: 'ring-2 ring-emerald-400/75',
    barClass: 'bg-emerald-400',
  },
  {
    level: 3,
    key: 'demigod',
    title: 'Demigod',
    min_xp: 130,
    next_xp: 250,
    rangeLabel: '130–249 XP',
    badgeClass: 'border-sky-400/45 bg-sky-500/15 text-sky-200',
    iconClass: 'text-sky-300',
    ringClass: 'ring-2 ring-sky-400/80',
    barClass: 'bg-sky-400',
  },
  {
    level: 4,
    key: 'monarch',
    title: 'Monarch',
    min_xp: 250,
    next_xp: 450,
    rangeLabel: '250–449 XP',
    badgeClass: 'border-crimson/60 bg-crimson/20 text-rose-200',
    iconClass: 'text-rose-400',
    ringClass: 'ring-2 ring-crimson',
    barClass: 'bg-crimson',
  },
  {
    level: 5,
    key: 'celestial',
    title: 'Celestial',
    min_xp: 450,
    next_xp: 750,
    rangeLabel: '450–749 XP',
    badgeClass: 'border-amber-400/60 bg-amber-500/20 text-amber-200',
    iconClass: 'text-amber-300',
    ringClass: 'ring-2 ring-amber-400',
    barClass: 'bg-amber-400',
  },
  {
    level: 6,
    key: 'supreme_being',
    title: 'Supreme Being',
    min_xp: 750,
    next_xp: null,
    rangeLabel: '750+ XP',
    badgeClass:
      'supreme-sheen border-amber-400/75 bg-gradient-to-r from-amber-500/25 via-rose-500/25 to-amber-500/25 text-amber-200 shadow-[0_0_16px_rgba(245,158,11,0.28)]',
    iconClass: 'text-amber-300',
    ringClass: 'ring-2 ring-amber-400 shadow-[0_0_14px_rgba(245,158,11,0.45)]',
    barClass: 'bg-gradient-to-r from-crimson via-amber-400 to-amber-300',
  },
];

// Gelar eksklusif tersembunyi Lv. 10 (tidak masuk ke daftar 6 tingkatan XP publik)
export const EXCLUSIVE_FOUNDER_RANK = {
  level: 10,
  key: 'eternal_sovereign',
  title: 'Eternal Sovereign',
  min_xp: 0,
  next_xp: null,
  rangeLabel: 'Eksklusif',
  isExclusive: true,
  badgeClass: 'sovereign-badge text-amber-100',
  iconClass: 'text-amber-200 drop-shadow-[0_0_6px_rgba(251,191,36,0.85)]',
  ringClass: 'sovereign-ring',
  barClass: 'sovereign-bar',
};

export function getRankMeta(level = 1, rankKey = '') {
  if (rankKey === 'eternal_sovereign' || Number(level) === 10) {
    return EXCLUSIVE_FOUNDER_RANK;
  }
  if (rankKey) {
    const byKey = RANK_TIERS.find((t) => t.key === rankKey);
    if (byKey) return byKey;
  }
  const lv = Math.min(6, Math.max(1, Number(level || 1)));
  return RANK_TIERS[lv - 1] || RANK_TIERS[0];
}

export const REVIEW_REPORT_REASONS = [
  { value: 'SPOILER_NO_TAG', label: 'Spoiler Tanpa Penanda' },
  { value: 'TOXIC', label: 'Kata Kasar / Ujaran Kebencian' },
  { value: 'SPAM', label: 'Spam / Promosi Tidak Relevan' },
  { value: 'OFF_TOPIC', label: 'Di Luar Topik Anime' },
];

export const PROFILE_REPORT_REASONS = [
  { value: 'INAPPROPRIATE_AVATAR', label: 'Foto Profil Tidak Pantas' },
  { value: 'TOXIC_BIO', label: 'Bio Mengandung Kata Kasar / Melanggar' },
  { value: 'INAPPROPRIATE_USERNAME', label: 'Username Tidak Pantas' },
  { value: 'SPAM', label: 'Akun Spam / Promosi' },
];

export function getReviewReportReasonLabel(code) {
  return REVIEW_REPORT_REASONS.find((r) => r.value === code)?.label || code;
}

export function getProfileReportReasonLabel(code) {
  return PROFILE_REPORT_REASONS.find((r) => r.value === code)?.label || code;
}

export function getReportStatusBadge(status) {
  switch (status) {
    case 'RESOLVED':
      return { label: 'Ditindaklanjuti', className: 'bg-emeraldok-soft text-emeraldok border-emerald-500/30' };
    case 'DISMISSED':
      return { label: 'Ditolak', className: 'bg-subtle text-ink-muted border-white/15' };
    case 'OPEN':
    default:
      return { label: 'Menunggu Tinjauan', className: 'bg-ambercine-soft text-ambercine border-amber-500/35' };
  }
}
