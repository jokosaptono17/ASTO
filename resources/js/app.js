import Alpine from 'alpinejs';
import './mentari';
import './attendance';
import './geo';
import './exam';

window.Alpine = Alpine;

const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content;

export async function postJson(url, body = {}) {
    const response = await fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
        body: JSON.stringify(body),
    });
    if (!response.ok) throw new Error(`HTTP ${response.status}`);
    return response.json();
}
window.postJson = postJson;

/* ---------- Pasang aplikasi (PWA) ---------- */
Alpine.store('install', {
    prompt: null,
    installed: window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true,
    ios: /iphone|ipad|ipod/i.test(navigator.userAgent),
    async run() {
        if (!this.prompt) return false;
        this.prompt.prompt();
        const { outcome } = await this.prompt.userChoice;
        this.prompt = null;
        if (outcome === 'accepted') this.installed = true;
        return true;
    },
});
window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault();
    Alpine.store('install').prompt = event;
});
window.addEventListener('appinstalled', () => { Alpine.store('install').installed = true; });

/* ---------- Tema tampilan: Otomatis (ikut HP) · Terang · Gelap · Malam ---------- */
// Nilai awal sudah dipasang skrip di partials/head (sebelum CSS) — store ini hanya mengubah & menyimpan.
const THEME_KEY = 'astoone.theme';
const THEME_BAR = { light: '#f0f6f3', dark: '#040f0b', night: '#000000' };
const prefersLight = window.matchMedia('(prefers-color-scheme: light)');
const readTheme = () => { try { return localStorage.getItem(THEME_KEY) || 'system'; } catch { return 'system'; } };

Alpine.store('theme', {
    modes: [
        { id: 'system', label: 'Otomatis', icon: 'ri-contrast-2-line', hint: 'Ikuti pengaturan HP' },
        { id: 'light', label: 'Terang', icon: 'ri-sun-line', hint: 'Jelas di siang hari & ruangan terang' },
        { id: 'dark', label: 'Gelap', icon: 'ri-moon-clear-line', hint: 'Nyaman di mata, hemat baterai' },
        { id: 'night', label: 'Malam', icon: 'ri-moon-foggy-line', hint: 'Hitam pekat & hijau redup untuk shift malam' },
    ],
    mode: readTheme(),
    resolved: document.documentElement.dataset.theme || 'dark',
    locked: document.documentElement.dataset.themeMode === 'lock',
    get current() { return this.modes.find((m) => m.id === this.mode) || this.modes[0]; },
    get icon() { return this.mode === 'system' ? 'ri-contrast-2-line' : this.current.icon; },
    set(mode, announce = true) {
        if (!this.modes.some((m) => m.id === mode)) return;
        this.mode = mode;
        try { localStorage.setItem(THEME_KEY, mode); } catch { /* mode privat: tetap berlaku di halaman ini */ }
        this.apply(true);
        if (announce) Alpine.store('toast').show(`Tema ${this.current.label}${mode === 'system' ? ` (sekarang ${this.resolved === 'light' ? 'terang' : 'gelap'})` : ''}`, 1800);
    },
    cycle() {
        const order = ['light', 'dark', 'night', 'system'];
        this.set(order[(order.indexOf(this.mode) + 1) % order.length]);
    },
    apply(animate = false) {
        if (this.locked) return;
        const root = document.documentElement;
        const theme = this.mode === 'system' ? (prefersLight.matches ? 'light' : 'dark') : this.mode;
        if (animate && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            root.classList.add('theme-anim');
            clearTimeout(this._t);
            this._t = setTimeout(() => root.classList.remove('theme-anim'), 450);
        }
        root.dataset.theme = theme;
        root.dataset.themeMode = this.mode;
        this.resolved = theme;
        document.querySelector('meta[name="theme-color"]')?.setAttribute('content', THEME_BAR[theme]);
        window.dispatchEvent(new CustomEvent('theme-changed', { detail: { theme, mode: this.mode } }));
    },
});
prefersLight.addEventListener('change', () => { if (Alpine.store('theme').mode === 'system') Alpine.store('theme').apply(true); });
// Tab lain mengganti tema → ikut berganti
window.addEventListener('storage', (e) => {
    if (e.key !== THEME_KEY) return;
    Alpine.store('theme').mode = e.newValue || 'system';
    Alpine.store('theme').apply(true);
});
/** Warna token tema saat ini (untuk peta Leaflet, kanvas, dll.). */
export const themeColor = (name, el = document.documentElement) => getComputedStyle(el).getPropertyValue(`--c-${name}`).trim();
window.themeColor = themeColor;

/* ---------- Saringan langsung: hasil berganti tanpa tombol "Terapkan" / Enter ----------
 * <div x-data="liveFilter({ defaults: { from: '…' } })"> berisi <form x-ref="form"> dan satu atau lebih
 * wilayah hasil ber-id dengan atribut data-live. Ketik = jeda 350 ms, pilihan/tanggal/centang = langsung.
 * Halaman diambil utuh lalu wilayah data-live ditukar, URL ikut diperbarui (bisa dibagikan & di-refresh).
 * Tautan dengan data-live-href (mis. Ekspor Excel) otomatis membawa saringan yang sama. */
Alpine.data('liveFilter', (cfg = {}) => ({
    busy: false,
    more: false, // HP: tampilkan saringan tambahan
    values: {},
    timer: null,
    ctrl: null,
    init() {
        const form = this.$refs.form;
        if (!form) return;
        this.read();
        form.addEventListener('submit', (e) => { e.preventDefault(); this.run(0); });
        form.addEventListener('input', (e) => { this.read(); if (this.isText(e.target)) this.run(cfg.debounce ?? 350); });
        form.addEventListener('change', (e) => { this.read(); if (!this.isText(e.target)) this.run(0); });
        // Paginasi di dalam hasil dimuat di tempat
        this.$el.addEventListener('click', (e) => {
            const a = e.target.closest('a[data-live-page]');
            if (!a || e.metaKey || e.ctrlKey || e.shiftKey) return;
            e.preventDefault();
            this.load(a.href, a.closest('[data-live]'));
        });
    },
    isText(el) { return el.matches('input[type=search], input[type=text], input:not([type])'); },
    read() {
        const v = {};
        for (const [k, val] of new FormData(this.$refs.form)) v[k] = val;
        this.values = v;
    },
    get count() {
        // Jumlah saringan aktif di luar rentang tanggal (untuk lencana di HP)
        return Object.entries(this.values).filter(([k, v]) => v && !['from', 'to'].includes(k)).length;
    },
    params() {
        const p = new URLSearchParams();
        for (const [k, v] of new FormData(this.$refs.form)) if (v !== '') p.append(k, v);
        return p;
    },
    url(p = this.params()) { return (cfg.url || location.pathname) + (p.toString() ? `?${p}` : ''); },
    field(name) { return this.$refs.form.elements.namedItem(name); },
    set(values) {
        for (const [name, value] of Object.entries(values)) {
            const el = this.field(name);
            if (!el) continue;
            if (el.type === 'checkbox') el.checked = !!value; else el.value = value ?? '';
        }
        this.read();
        this.run(0);
    },
    clear(name) {
        this.set({ [name]: cfg.defaults?.[name] ?? '' });
    },
    reset() {
        for (const el of this.$refs.form.elements) {
            if (!el.name) continue;
            if (el.type === 'checkbox') el.checked = false;
            else if (el.tagName !== 'BUTTON') el.value = cfg.defaults?.[el.name] ?? '';
        }
        this.read();
        this.run(0);
    },
    run(delay = 0) {
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.load(this.url()), delay);
    },
    async load(target, scrollTo = null) {
        this.ctrl?.abort();
        const ctrl = new AbortController();
        this.ctrl = ctrl;
        this.busy = true;
        try {
            const res = await fetch(target, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', signal: ctrl.signal });
            // Sesi habis → halaman masuk: pindah biasa
            if (res.redirected && new URL(res.url).pathname !== new URL(target, location.href).pathname) { location.href = res.url; return; }
            if (!res.ok) throw new Error(`HTTP ${res.status}`);
            const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
            document.querySelectorAll('[data-live]').forEach((el) => {
                const fresh = el.id && doc.getElementById(el.id);
                if (fresh) el.outerHTML = fresh.outerHTML;
            });
            const query = new URL(target, location.href).searchParams;
            history.replaceState(history.state, '', target);
            document.querySelectorAll('[data-live-href]').forEach((a) => {
                const p = new URLSearchParams(query);
                p.delete('page');
                a.href = a.dataset.liveHref + (p.toString() ? `?${p}` : '');
            });
            if (scrollTo?.id) document.getElementById(scrollTo.id)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
            this.$dispatch('live-updated', { url: target });
        } catch (e) {
            if (e.name !== 'AbortError') Alpine.store('toast').show('Gagal memuat hasil. Periksa koneksi lalu coba lagi.');
        } finally {
            if (this.ctrl === ctrl) this.busy = false;
        }
    },
}));

/* ---------- Ukuran seragam: ubah cepat satu baris di admin ----------
 * <li x-data="uniformRow({ url, name, shirt, pants })"> — PATCH JSON, lalu memicu 'uniform-saved'
 * agar liveFilter memuat ulang ringkasan & daftar. */
Alpine.data('uniformRow', (cfg) => ({
    edit: false,
    saving: false,
    shirt: cfg.shirt ?? '',
    pants: cfg.pants == null ? '' : String(cfg.pants),
    open() {
        this.edit = true;
        this.$nextTick(() => this.$refs.shirt?.focus());
    },
    cancel() {
        this.shirt = cfg.shirt ?? '';
        this.pants = cfg.pants == null ? '' : String(cfg.pants);
        this.edit = false;
    },
    async save() {
        if (this.saving) return;
        this.saving = true;
        try {
            const res = await fetch(cfg.url, {
                method: 'PATCH',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content },
                body: JSON.stringify({ shirt_size: this.shirt || null, pants_size: this.pants ? Number(this.pants) : null }),
            });
            if (res.status === 419) { location.reload(); return; }
            const data = await res.json().catch(() => ({}));
            if (!res.ok) throw new Error(Object.values(data.errors || {})[0]?.[0] || data.message || 'Gagal menyimpan.');
            cfg.shirt = data.shirt; cfg.pants = data.pants;
            this.edit = false;
            Alpine.store('toast').show(data.changed ? `Ukuran ${cfg.name} disimpan.` : 'Tidak ada perubahan.');
            if (data.changed) this.$dispatch('uniform-saved');
        } catch (e) {
            Alpine.store('toast').show(e.message || 'Gagal menyimpan. Periksa koneksi lalu coba lagi.');
        } finally {
            this.saving = false;
        }
    },
}));

/* ---------- Toast ---------- */
Alpine.store('toast', {
    text: '',
    timer: null,
    show(text, ms = 3200) {
        this.text = text;
        clearTimeout(this.timer);
        this.timer = setTimeout(() => { this.text = ''; }, ms);
    },
});

/* ---------- Pencarian aplikasi ---------- */
const normalize = (s) => (s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');

function searchCore(index) {
    return {
    open: false,
    q: '',
    get results() {
        const terms = normalize(this.q).split(/\s+/).filter(Boolean);
        if (!terms.length) return index;
        return index
            .map((app) => {
                const name = normalize(app.name);
                const hay = `${name} ${normalize(app.tagline)} ${normalize(app.category)}`;
                let score = 0;
                for (const t of terms) {
                    if (name.startsWith(t)) score += 5;
                    else if (name.includes(t)) score += 3;
                    else if (hay.includes(t)) score += 1;
                    else return null;
                }
                return { app, score };
            })
            .filter(Boolean)
            .sort((a, b) => b.score - a.score)
            .map((r) => r.app);
    },
    show() {
        this.open = true;
        document.documentElement.style.overflow = 'hidden';
        this.$nextTick(() => this.$refs.q?.focus());
    },
    hide() {
        this.open = false;
        this.q = '';
        document.documentElement.style.overflow = '';
    },
    askMentari() {
        const q = this.q;
        this.hide();
        window.dispatchEvent(new CustomEvent('mentari-open', { detail: { ask: q } }));
    },
    };
}
Alpine.data('appSearch', (index = []) => searchCore(index));

/* ---------- Beranda desktop: tab kategori + pencarian langsung ---------- */
Alpine.data('homeHero', (index = []) => mix(searchCore(index), {
    tab: 'semua',
    clock: new Date(),
    init() { setInterval(() => { this.clock = new Date(); }, 15000); },
    get shown() {
        const list = this.q ? this.results : index.filter((a) => this.tab === 'semua' || a.category === this.tab);
        return list.slice(0, 10);
    },
    get more() {
        const total = this.q ? this.results.length : index.filter((a) => this.tab === 'semua' || a.category === this.tab).length;
        return Math.max(0, total - 10);
    },
    pick(tab) { this.tab = tab; this.q = ''; },
    submit() {
        if (!this.q.trim()) return;
        const first = this.results[0];
        if (!first) return this.askMentari();
        if (first.new_tab) window.open(first.href, '_blank', 'noopener'); else window.location = first.href;
    },
    askMentari() {
        window.dispatchEvent(new CustomEvent('mentari-open', { detail: { ask: this.q } }));
        this.q = '';
    },
    get greeting() {
        const h = this.clock.getHours();
        return h < 11 ? 'Selamat pagi' : h < 15 ? 'Selamat siang' : h < 18 ? 'Selamat sore' : 'Selamat malam';
    },
    get time() { return this.clock.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }); },
}));

/* ---------- Halaman aplikasi: cari + favorit ---------- */
// Gabungkan objek tanpa mengeksekusi getter (spread akan membekukan `results`)
const mix = (...parts) => parts.reduce((target, part) => Object.defineProperties(target, Object.getOwnPropertyDescriptors(part)), {});

Alpine.data('appsPage', (index = [], favIds = [], tab = 'semua') => mix(searchCore(index), {
    favs: favIds,
    tab,
    visible(id) {
        if (this.tab === 'favorit' && !this.favs.includes(id)) return false;
        return this.results.some((r) => r.id === id);
    },
    anyVisible(ids) { return ids.some((id) => this.visible(id)); },
    async toggleFav(id, url) {
        const had = this.favs.includes(id);
        this.favs = had ? this.favs.filter((f) => f !== id) : [...this.favs, id];
        try {
            const data = await postJson(url);
            if (data.favorite === had) this.favs = had ? [...this.favs, id] : this.favs.filter((f) => f !== id);
            Alpine.store('toast').show(data.favorite ? 'Ditambahkan ke favorit' : 'Dihapus dari favorit', 1800);
        } catch {
            this.favs = had ? [...this.favs, id] : this.favs.filter((f) => f !== id);
            Alpine.store('toast').show('Gagal menyimpan favorit. Periksa koneksi.');
        }
    },
}));

/* ---------- Isian PIN 6 angka ---------- */
Alpine.data('pinPad', (length = 6, autoSubmit = true) => ({
    value: '',
    length,
    shake: false,
    press(digit) {
        if (this.value.length >= this.length) return;
        this.value += digit;
        if (navigator.vibrate) navigator.vibrate(8);
        if (this.value.length === this.length && autoSubmit) {
            this.$nextTick(() => setTimeout(() => this.$root.closest('form')?.requestSubmit(), 120));
        }
    },
    back() { this.value = this.value.slice(0, -1); },
    clear() { this.value = ''; },
    keydown(e) {
        if (/^\d$/.test(e.key)) { this.press(e.key); e.preventDefault(); }
        else if (e.key === 'Backspace') { this.back(); e.preventDefault(); }
    },
    sync(e) {
        this.value = e.target.value.replace(/\D/g, '').slice(0, this.length);
        e.target.value = this.value;
        if (this.value.length === this.length && autoSubmit) this.$root.closest('form')?.requestSubmit();
    },
}));

/* ---------- Carousel dengan titik ---------- */
Alpine.data('carousel', (count = 0, auto = 6000) => ({
    active: 0,
    count,
    timer: null,
    init() {
        if (count > 1 && auto && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) this.play();
    },
    play() {
        clearInterval(this.timer);
        this.timer = setInterval(() => this.go((this.active + 1) % this.count), auto);
    },
    onScroll() {
        const el = this.$refs.track;
        const width = el.firstElementChild?.getBoundingClientRect().width || el.clientWidth;
        this.active = Math.round(el.scrollLeft / (width + 12));
    },
    go(i) {
        const el = this.$refs.track;
        const child = el.children[i];
        if (child) el.scrollTo({ left: child.offsetLeft - el.offsetLeft - 16, behavior: 'smooth' });
    },
}));

/* ---------- Poin HEBAT: katalog hadiah ---------- */
Alpine.data('rewardShop', (items = [], balance = 0, reopen = null) => ({
    items, balance, cat: 'semua', sel: null, busy: false,
    init() {
        if (reopen) this.open(items.find((r) => r.id === reopen));
        const hash = location.hash.match(/^#hadiah-(\d+)$/);
        if (!reopen && hash) this.$nextTick(() => document.getElementById(`hadiah-${hash[1]}`)?.scrollIntoView({ block: 'center' }));
    },
    get shown() {
        if (this.cat === 'semua') return this.items;
        if (this.cat === 'bisa') return this.items.filter((r) => this.canRedeem(r));
        return this.items.filter((r) => r.category === this.cat);
    },
    open(r) { if (!r) return; this.sel = r; this.busy = false; this.$nextTick(() => this.$refs.pin?.focus()); },
    canRedeem(r) { return r.stock !== 0 && this.balance >= r.cost && !(r.limit && r.mine >= r.limit); },
    reason(r) {
        if (r.stock === 0) return 'Stok hadiah ini sedang habis.';
        if (r.limit && r.mine >= r.limit) return `Anda sudah mencapai batas ${r.limit}× untuk hadiah ini.`;
        return `Poin Anda kurang ${this.fmt(r.cost - this.balance)}. Ikuti P5M & safety talk untuk menambah poin.`;
    },
    fmt(n) { return Number(n).toLocaleString('id-ID'); },
}));

/* ---------- Admin: penerima pemberian poin ---------- */
Alpine.data('grantEditor', (initial = [], peopleUrl = '', editable = true) => ({
    list: initial.map((r) => ({ ...r, points: Number(r.points) || 1, note: r.note || '' })),
    editable, defaultPoints: initial[0]?.points || 50, q: '', results: [], paste: false, pasteText: '', pasteMsg: '',
    get total() { return this.list.reduce((s, r) => s + (Number(r.points) || 0), 0); },
    fmt(n) { return Number(n).toLocaleString('id-ID'); },
    async fetchPeople(params) {
        const res = await fetch(`${peopleUrl}?${new URLSearchParams(params)}`, { headers: { Accept: 'application/json' } });
        return res.ok ? res.json() : [];
    },
    async search() { this.results = this.q.trim().length < 2 ? [] : await this.fetchPeople({ q: this.q.trim() }); },
    add(p, points = null, note = '') {
        const found = this.list.find((r) => r.id === p.id);
        if (found) { if (points) found.points = points; if (note) found.note = note; }
        else this.list.push({ ...p, points: points || this.defaultPoints, note });
        this.q = ''; this.results = [];
    },
    async addDept(dept) { if (!dept) return; (await this.fetchPeople({ department: dept })).forEach((p) => this.add(p)); },
    async importPaste() {
        const rows = this.pasteText.split(/\r?\n/).map((l) => l.trim()).filter(Boolean)
            .map((l) => (/[\t;,]/.test(l) ? l.split(/[\t;,]/) : l.split(/\s+/)).map((c) => c.trim()));
        const want = new Map(rows.filter((r) => r[0]).map((r) => [r[0].toUpperCase(), { points: parseInt(r[1], 10) || null, note: r.slice(2).join(' ').trim() }]));
        if (!want.size) return;
        const people = await this.fetchPeople({ nrps: [...want.keys()].join(',') });
        people.forEach((p) => { const w = want.get(p.nrp); this.add(p, w?.points, w?.note || ''); want.delete(p.nrp); });
        this.pasteMsg = want.size ? `${people.length} ditambahkan. Tidak ditemukan: ${[...want.keys()].join(', ')}` : `${people.length} karyawan ditambahkan.`;
        if (!want.size) { this.pasteText = ''; this.paste = false; }
    },
}));

/* ---------- Pop-up kampanye saat aplikasi dibuka ---------- */
Alpine.data('campaignPopup', (cfg) => ({
    cfg,
    open: false,
    left: cfg.seconds,
    timer: null,
    init() {
        const key = `astoone-popup-${cfg.id}`;
        // "Setiap buka aplikasi" = sekali per sesi browser, bukan setiap pindah halaman
        if (!cfg.preview && !cfg.ack && cfg.frequency === 'session' && sessionStorage.getItem(key)) return;
        setTimeout(() => {
            this.open = true;
            document.documentElement.style.overflow = 'hidden';
            try { sessionStorage.setItem(key, '1'); } catch {}
            if (!cfg.preview) this.post(cfg.seenUrl);
            this.timer = setInterval(() => { if (this.left > 0) this.left--; else clearInterval(this.timer); }, 1000);
        }, 700);
    },
    post(url, body = {}) {
        const token = document.querySelector('meta[name=csrf-token]')?.content;
        return fetch(url, { method: 'POST', credentials: 'same-origin', keepalive: true, headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token }, body: JSON.stringify(body) }).catch(() => {});
    },
    tryClose() {
        if (this.left > 0 || cfg.ack) return;
        this.close('close');
    },
    close(action = 'close', hide = true) {
        if (this.left > 0 && action !== 'close') return;
        if (!cfg.preview) this.post(cfg.closeUrl, { action });
        if (hide) { this.open = false; document.documentElement.style.overflow = ''; }
    },
}));

/* ---------- Admin: palet perintah (Ctrl+K) ---------- */
Alpine.data('adminPalette', (entries = [], searches = []) => ({
    open: false,
    q: '',
    cursor: 0,
    show() { this.open = true; this.q = ''; this.cursor = 0; this.$nextTick(() => this.$refs.q?.focus()); },
    get items() {
        const q = normalize(this.q).trim();
        // Ganti tema langsung dari palet (ketik "tema", "gelap", "terang", "malam")
        const themes = Alpine.store('theme').modes.map((m) => ({ label: `Tema ${m.label}`, group: 'Tampilan', icon: m.icon, href: `#tema-${m.id}`, theme: m.id, keys: `tema tampilan mode ${m.hint} dark light night` }));
        const all = [...entries, ...themes];
        const list = q ? all.filter((e) => normalize(`${e.label} ${e.group} ${e.keys || ''}`).includes(q)) : entries;
        const extra = q ? searches.map((s) => ({ ...s, group: 'Cari', href: `${s.href}?q=${encodeURIComponent(this.q.trim())}`, html: `${s.label} <b class="text-ink">“${this.q.trim().replace(/[<>&"]/g, '')}”</b>` })) : [];
        return [...list, ...extra];
    },
    move(d) { const n = this.items.length; if (n) this.cursor = (this.cursor + d + n) % n; },
    go() {
        const it = this.items[this.cursor];
        if (!it) return;
        if (it.theme) { Alpine.store('theme').set(it.theme); this.open = false; return; }
        window.location = it.href;
    },
}));

Alpine.start();

/* ---------- Service worker ---------- */
if ('serviceWorker' in navigator && location.protocol === 'https:' || location.hostname === 'localhost') {
    window.addEventListener('load', () => navigator.serviceWorker?.register('/sw.js').catch(() => {}));
}

