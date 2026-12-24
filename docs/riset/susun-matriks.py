"""Menyusun docs/perbandingan-fitur.md dari hasil riset. Jalankan: python3 docs/riset/susun-matriks.py"""
import json, re
from pathlib import Path

sini = Path(__file__).parent
P = [p for f in ('indo-a', 'indo-b', 'internasional') for p in json.loads((sini / f'{f}.json').read_text())]
S = json.loads((sini / 'status-fitur.json').read_text())
LABEL = {'ada': 'Ada', 'kunci': 'Siap, butuh akun Anda', 'sebagian': 'Sebagian', 'belum': 'Belum'}

kelompok, urut = None, []
for b in (sini / 'kunci-fitur.md').read_text().splitlines():
    if b.startswith('## '):
        kelompok = b[3:]
        continue
    kunci = [b.split(':')[0]] if re.match(r'^\w+: ', b) else re.findall(r'\b[a-z][a-z0-9_]*\b', re.sub(r'\([^)]*\)', '', b))
    urut += [(kelompok, k) for k in kunci if k in S]
assert len({k for _, k in urut}) == len(S), set(S) - {k for _, k in urut}
asing = {k for p in P for k in p['fitur']} - set(S)
assert not asing, asing

tautan = lambda v: next((x for x in ([v] if isinstance(v, str) else v if isinstance(v, list) else [v.get('url') or v.get('sumber')]) if str(x).startswith('http')), None)
n = {s: sum(x['status'] == s for x in S.values()) for s in LABEL}
o = ['# Perbandingan fitur', '',
     f'{len(P)} produk dibaca pada 24 Desember 2026 dari situs dan pusat bantuan masing-masing. Nama produk di kolom terakhir menuju halaman tempat fiturnya disebut.',
     '', 'Nama yang tidak tercantum berarti fiturnya tidak ditemukan di halaman yang dibaca, bukan pasti tidak ada. Paket dan harga tiap produk ada di `docs/riset/*.json`.', '',
     f'Aplikasi ini: **{n["ada"]}** ada, **{n["kunci"]}** siap tetapi butuh akun atau kunci milik Anda, **{n["sebagian"]}** sebagian, **{n["belum"]}** belum.', '']
o += ['## Yang belum ada atau baru sebagian', '']
for _, k in urut:
    if S[k]['status'] in ('belum', 'sebagian'):
        o.append(f'- **{S[k]["nama"]}** ({LABEL[S[k]["status"]].lower()}; ada di {sum(k in p["fitur"] for p in P)} produk). {S[k]["di"]}'.rstrip())
o += ['', 'Fitur lain milik sebagian pesaing yang juga belum dibuat: e-Meterai, tanda tangan digital, retensi konstruksi, BOM bertingkat dan perintah kerja, perencanaan kebutuhan bahan, metode LIFO, poin dan voucher pelanggan, kasir luring di versi web, deteksi anomali otomatis, faktur elektronik Peppol, PPOB, kartu virtual, pembiayaan, dan toko plugin.', '']
g0 = None
for g, k in urut:
    if g != g0:
        o += [f'## {g}', '', '| Fitur | Aplikasi ini | Letak atau catatan | Produk lain |', '| --- | --- | --- | --- |']
        g0 = g
    ada = [f'[{p["nama"].split(" (")[0]}]({u})' if (u := tautan(p['fitur'][k])) else p['nama'].split(' (')[0] for p in P if p['fitur'].get(k)]
    baris = f'| {S[k]["nama"]} | {LABEL[S[k]["status"]]} | {S[k]["di"]} | {len(ada)}: {", ".join(ada) or "tidak ditemukan"} |'
    o.append(baris)
o = [('\n' + x if x.startswith('## ') and i and o[i - 1].startswith('|') else x) for i, x in enumerate(o)]
o += ['', '## Produk yang dibaca', '', '| Produk | Pemilik | Bentuk | Situs |', '| --- | --- | --- | --- |']
o += [f'| {p["nama"]} | {p.get("pemilik") or ""} | {p["platform"]} | {p["situs"]} |'.replace('\n', ' ') for p in P]
(sini.parent / 'perbandingan-fitur.md').write_text('\n'.join(o) + '\n')
print(n)
