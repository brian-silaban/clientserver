/**
 * Pengaturan tema musiman Natal untuk antarmuka publik AniCine.
 * Dapat dikontrol melalui variabel lingkungan `VITE_SEASONAL_THEME`:
 * - `auto` : Aktif otomatis setiap 1 Desember hingga 6 Januari.
 * - `on`   : Selalu aktif sepanjang waktu.
 * - `off`  : Selalu nonaktif.
 */
export const SEASONAL_MODE = String(import.meta.env.VITE_SEASONAL_THEME || 'auto').toLowerCase();

/**
 * Memeriksa apakah tema Natal sedang aktif berdasarkan mode konfigurasi dan tanggal lokal.
 *
 * @param {Date} [date=new Date()] Tanggal acuan pemeriksaan musim.
 * @returns {boolean} True bila tema Natal harus ditampilkan.
 */
export function isChristmasSeason(date = new Date()) {
  if (SEASONAL_MODE === 'on') {
    return true;
  }
  if (SEASONAL_MODE === 'off') {
    return false;
  }

  const month = date.getMonth(); // 0 = Januari, 11 = Desember
  const day = date.getDate();

  return (month === 11 && day >= 1) || (month === 0 && day <= 6);
}
