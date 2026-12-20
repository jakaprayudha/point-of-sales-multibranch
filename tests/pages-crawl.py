"""Buka semua halaman yang terjangkau dari menu untuk tiap peran; laporkan status 5xx dan pesan error PHP.
Pemakaian: python3 tests/pages-crawl.py <base url> <user:password> ...
Keluaran per baris: "HAL <peran> <jumlah>" atau "ERR <peran> <url> <sebab>"."""
import re, sys, html, urllib.error, urllib.parse, urllib.request, http.cookiejar
base = sys.argv[1]
SKIP = re.compile(r'/app/logout|/kiosk')
PHP = re.compile(r'(?:Warning|Fatal error|Deprecated|Notice)</b>:|Uncaught \w+|SQLSTATE\[')
START = ['/app', '/app/dashboard', '/app/help', '/app/account/sessions', '/app/account/security', '/app/attendance']
for spec in sys.argv[2:]:
    user, pw = spec.split(':', 1)
    op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
    h = op.open(base + '/app/login').read().decode()
    tok = re.search(r'name="csrf" value="([a-f0-9]+)"', h).group(1)
    try: landed = op.open(base + '/app/login', urllib.parse.urlencode({'csrf': tok, 'login': user, 'password': pw}).encode()).geturl()
    except urllib.error.HTTPError as e: landed = '' if e.code >= 500 else base + '/app/login'
    if not landed or landed.split('?')[0].endswith('/app/login'):
        print(f'ERR {user} /app/login gagal login'); continue
    queue, seen, n = list(START), set(), 0
    while queue and n < 1500:
        url = queue.pop(0)
        # Satu contoh per pola: angka dan nilai parameter disamakan, nama parameter tetap dibedakan.
        key = re.sub(r'\d+', 'N', url)
        if key in seen or SKIP.search(url): continue
        seen.add(key); n += 1
        try:
            r = op.open(base + url, timeout=60); status, raw = r.status, r.read()
            kind = r.headers.get('Content-Type', '')
        except urllib.error.HTTPError as e:
            status, raw, kind = e.code, e.read(), e.headers.get('Content-Type', '')
        except Exception as e:
            print(f'ERR {user} {url} {type(e).__name__}'); continue
        body = raw.decode('utf-8', 'replace') if 'text' in kind or 'json' in kind else ''
        bad = PHP.search(body)
        if status >= 500 or bad:
            m = re.search(r'(?:Uncaught|SQLSTATE|Warning</b>:).{0,160}', body, re.S)
            print(f'ERR {user} {url} {status} {" ".join(re.sub("<[^>]+>", "", m.group(0)).split()) if m else ""}')
        if 'html' in kind:
            queue += [html.unescape(a).split('#')[0] for a in re.findall(r'<a\b[^>]*\bhref="(/app/[^"]*)"', body)]
    print(f'HAL {user} {n}')
