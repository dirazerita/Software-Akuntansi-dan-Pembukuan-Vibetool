import Alpine from 'alpinejs';
import { baca, tulis, tulisQty } from './angka';
import dokumen from './dokumen';
import pilih from './pilih';
import jurnal from './jurnal';
import kasir from './kasir';
import rakitan from './rakitan';
import hp from './hp';

const teks = (id, en) => (document.documentElement.lang === 'en' ? en : id);

window.Angka = { baca, tulis, tulisQty };

/** Kirim JSON dan tampilkan pesan kesalahan server apa adanya. */
window.kirim = async (url, isi, cara = 'POST') => {
    const r = await fetch(url, {
        method: cara,
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
        body: isi === undefined ? undefined : JSON.stringify(isi),
    });
    const j = await r.json().catch(() => ({}));
    if (!r.ok) {
        const salah = j.errors ? Object.values(j.errors).flat()[0] : null;
        throw new Error(j.pesan || salah || (r.status === 419 ? teks('Sesi berakhir. Muat ulang halaman ini.', 'Your session has ended. Reload this page.') : j.message) || teks('Tidak bisa menyimpan. Coba lagi.', 'Could not save. Try again.'));
    }
    return j;
};

// Isian angka: titik ribuan muncul saat mengetik.
Alpine.directive('angka', (el, { modifiers }) => {
    el.inputMode = 'decimal';
    el.autocomplete = 'off';
    el.classList.add('isian-angka');
    const digit = modifiers.includes('qty') || modifiers.includes('persen') ? 4 : 2;
    const rapikan = () => {
        const v = el.value;
        const dariKanan = v.length - (el.selectionStart ?? v.length);
        const minus = v.trim().startsWith('-') ? '-' : '';
        let [a, b] = v.replace(/[^\d,]/g, '').split(',');
        a = a.replace(/^0+(?=\d)/, '').replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        const baru = minus + a + (v.includes(',') ? ',' + (b || '').slice(0, digit) : '');
        if (baru !== v) {
            el.value = baru;
            const p = Math.max(0, baru.length - dariKanan);
            if (document.activeElement === el) el.setSelectionRange(p, p);
        }
    };
    el.addEventListener('input', rapikan, true);
    el.addEventListener('focus', () => setTimeout(() => el.select(), 0));
});

Alpine.data('dokumen', dokumen);
Alpine.data('pilih', pilih);
Alpine.data('jurnal', jurnal);
Alpine.data('kasir', kasir);
Alpine.data('rakitan', rakitan);

Alpine.store('hp', hp);

Alpine.store('tema', {
    gelap: document.documentElement.classList.contains('gelap'),
    ganti() {
        this.gelap = !this.gelap;
        document.documentElement.classList.toggle('gelap', this.gelap);
        localStorage.setItem('tema', this.gelap ? 'gelap' : 'terang');
    },
});

document.addEventListener('submit', (e) => {
    const f = e.target;
    if (f.dataset.tanya && !confirm(f.dataset.tanya)) {
        e.preventDefault();
        return;
    }
    if (f.method === 'post' && !f.dataset.ulang) {
        const b = f.querySelector('button[type=submit], button:not([type])');
        if (b) setTimeout(() => { b.disabled = true; setTimeout(() => { b.disabled = false; }, 6000); }, 0);
    }
});

window.Alpine = Alpine;
Alpine.start();

if ('serviceWorker' in navigator && location.protocol === 'https:') navigator.serviceWorker.register('/sw.js').catch(() => {});
