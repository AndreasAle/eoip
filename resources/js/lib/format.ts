const nf = new Intl.NumberFormat('id-ID');

export const num = (v: number | null | undefined, digits = 0) =>
    v === null || v === undefined || Number.isNaN(v) ? '–' : new Intl.NumberFormat('id-ID', { maximumFractionDigits: digits, minimumFractionDigits: digits }).format(v);

export const rp = (v: number | null | undefined) => (v === null || v === undefined ? '–' : 'Rp ' + nf.format(Math.round(v)));

/** Rupiah ringkas: Rp 1,24 M / Rp 845,2 jt */
export const rpShort = (v: number | null | undefined) => {
    if (v === null || v === undefined) return '–';
    const a = Math.abs(v);
    if (a >= 1e12) return 'Rp ' + num(v / 1e12, 2) + ' T';
    if (a >= 1e9) return 'Rp ' + num(v / 1e9, 2) + ' M';
    if (a >= 1e6) return 'Rp ' + num(v / 1e6, 1) + ' jt';
    return rp(v);
};

export const axisShort = (v: number) => {
    const a = Math.abs(v);
    if (a >= 1e9) return num(v / 1e9, 1) + ' M';
    if (a >= 1e6) return num(v / 1e6, 0) + ' jt';
    if (a >= 1e3) return num(v / 1e3, 0) + ' rb';
    return num(v);
};

export const pct = (v: number | null | undefined, digits = 1) => (v === null || v === undefined ? '–' : num(v, digits) + '%');

export const signed = (v: number | null | undefined, digits = 1) => (v === null || v === undefined ? '–' : (v > 0 ? '+' : '') + num(v, digits) + '%');

const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

/** Tanggal 'YYYY-MM-DD' -> '28 Des 2026' tanpa konversi zona waktu. */
export const date = (s: string | null | undefined, withYear = true) => {
    if (!s) return '–';
    const [y, m, d] = s.slice(0, 10).split('-');
    return `${Number(d)} ${months[Number(m) - 1]}${withYear ? ' ' + y : ''}`;
};

export const month = (s: string) => {
    const [y, m] = s.split('-');
    return `${months[Number(m) - 1]} ${y.slice(2)}`;
};

export const dateTime = (s: string | null | undefined) => {
    if (!s) return '–';
    const d = new Date(s.replace(' ', 'T') + (s.includes('Z') || s.includes('+') ? '' : ''));
    if (Number.isNaN(d.getTime())) return s;
    return `${d.getDate()} ${months[d.getMonth()]} ${d.getFullYear()} ${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`;
};

export const bytes = (n: number) => (n > 1e6 ? num(n / 1e6, 1) + ' MB' : num(n / 1e3, 0) + ' KB');

export const achievementTone = (p: number | null | undefined) => (p === null || p === undefined ? 'muted' : p >= 100 ? 'ok' : p >= 80 ? 'warn' : 'bad');
