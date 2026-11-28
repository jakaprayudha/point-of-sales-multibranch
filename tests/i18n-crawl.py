"""Rayapi halaman aplikasi dalam bahasa English dan laporkan teks yang masih berbahasa Indonesia.
Pemakaian: python3 tests/i18n-crawl.py <base url> <file keluaran json> <file data (nama dari DB, satu per baris)> <user:password> ...
Halaman ber-<html lang="id"> (struk, dokumen pelanggan) dan isi translate="no", <script>, <style>, <textarea> dilewati."""
import re, sys, json, html, urllib.parse, urllib.request, http.cookiejar, collections
from html.parser import HTMLParser
base, out, datafile = sys.argv[1:4]
CODE = re.compile(r'\b[A-Z0-9]*[0-9-][A-Z0-9/._-]*[A-Z0-9]\b|\b[A-Z]{2,}(?:-[A-Z0-9]+)+\b|[\w.-]+@[\w.-]+')
users = [u.split(':', 1) for u in sys.argv[4:]]
data = set(l.strip() for l in open(datafile, encoding='utf-8') if l.strip())
# Nama data panjang (≥ 4 huruf) dihapus dari teks sebelum dideteksi: "Six steps to get PT Kain Nusantara ready" bukan teks Indonesia.
names = sorted((x for x in data if len(x) >= 4 and not x.isdigit()), key=len, reverse=True)
names_re = re.compile('|'.join(re.escape(x) for x in names[:5000])) if names else None
def strip_data(t):
    t = names_re.sub(' ', t) if names_re else t
    return CODE.sub(' ', t)
ID = re.compile(r"\b(yang|dan|untuk|dari|tidak|belum|sudah|atau|ini|itu|akan|dengan|ada|bisa|harus|semua|baru|lama|hari|bulan|tahun|barang|stok|harga|jumlah|pilih|tambah|simpan|hapus|cari|lihat|kirim|buka|tutup|baris|lokasi|cabang|gudang|pelanggan|penjualan|pembelian|kasir|bayar|tanggal|nomor|nama|catatan|aktif|nonaktif|laporan|pesanan|diterima|dibuat|menunggu|disetujui|ditolak|kembali|selesai|keterangan|sampai|dibatalkan|terakhir|perlu|setelah|sebelum|dipakai|tanpa|oleh|masuk|keluar|belanja|tagihan|piutang|hutang|retur|setoran|kas|biaya|ubah|batal|terapkan|periode|wilayah|sisa|panjang|kain|lebar|satuan|kategori|produk|varian|penerimaan|pengiriman|persetujuan|kantor|pusat|pengguna|peran|pengaturan|bantuan|panduan)\b", re.I)
SKIP_URL = re.compile(r'export=|template=|/print|pdf|logout|/escpos|\.(csv|xlsx|png|svg|js|css|json)|/api/|manifest|sw\.js|/labels|/kiosk|/receipt|/return-receipt|/statement|/scan/')

class P(HTMLParser):
    def __init__(self):
        super().__init__(convert_charrefs=True); self.stack = []; self.skip = 0; self.texts = []; self.lang = None; self.links = []
    def handle_starttag(self, tag, attrs):
        a = dict(attrs)
        if tag == 'html': self.lang = a.get('lang')
        if tag == 'a' and a.get('href', '').startswith('/app/'): self.links.append(html.unescape(a['href']))
        void = tag in ('br', 'img', 'input', 'meta', 'link', 'hr', 'source', 'col', 'wbr')
        no = a.get('translate') == 'no' or tag in ('script', 'style', 'textarea')
        if not void:
            self.stack.append(no); self.skip += 1 if no else 0
        if not self.skip and not no:
            for k in ('placeholder', 'title', 'aria-label', 'alt', 'data-confirm'):
                if a.get(k): self.texts.append(a[k])
    def handle_endtag(self, tag):
        if self.stack:
            no = self.stack.pop(); self.skip -= 1 if no else 0
    def handle_data(self, d):
        if not self.skip and d.strip(): self.texts.append(d)

left = collections.Counter(); where = {}; pages = 0
for user, pw in users:
    cj = http.cookiejar.CookieJar(); op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(cj))
    h = op.open(base + '/app/login').read().decode()
    tok = re.search(r'name="csrf" value="([a-f0-9]+)"', h).group(1)
    op.open(base + '/app/login', urllib.parse.urlencode({'csrf': tok, 'login': user, 'password': pw}).encode()).read()
    queue = ['/app/dashboard', '/app/help', '/app/setup', '/app/account/sessions', '/app/account/password', '/app/account/security', '/app/attendance']
    seen = set()
    while queue and pages < 1200:
        url = queue.pop(0)
        key = re.sub(r'\d+', 'N', url.split('#')[0])
        if key in seen or SKIP_URL.search(url): continue
        seen.add(key)
        try: body = op.open(base + url, timeout=30).read().decode('utf-8', 'replace')
        except Exception: continue
        p = P(); p.feed(body)
        if p.lang != 'en': continue
        pages += 1
        queue += p.links
        for t in p.texts:
            t = ' '.join(t.split())
            if not t or t in data or not ID.search(strip_data(t)): continue
            # Bagian yang dipisah tanda (· → – — :) dinilai sendiri-sendiri: nama/kode data boleh tetap Indonesia.
            parts = [x.strip() for x in re.split(r'\s[·→–—|]\s|:\s|,\s', t) if x.strip()]
            if all(x in data or CODE.fullmatch(x) or not ID.search(strip_data(x)) for x in parts): continue
            left[t] += 1; where.setdefault(t, url)
json.dump({'pages': pages, 'left': [[t, n, where[t]] for t, n in left.most_common()]}, open(out, 'w'), ensure_ascii=False, indent=1)
print(pages, len(left))
