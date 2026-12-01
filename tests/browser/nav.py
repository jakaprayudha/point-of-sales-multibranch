"""Uji navigasi tanpa reload (Chrome + websocket-client): pindah menu hanya mengganti konten, sidebar tetap.
Pemakaian: python3 tests/browser/nav.py <cookie HO> <folder output> http://localhost:8099"""
import json, sys, time, subprocess, urllib.request, urllib.parse
import websocket
cookie, out, base = sys.argv[1:4]
proc = subprocess.Popen(["/Applications/Google Chrome.app/Contents/MacOS/Google Chrome", "--headless=new", "--disable-gpu", "--remote-debugging-port=9348",
    "--window-size=1280,900", f"--user-data-dir={out}/chrome-nav-{int(time.time())}", "about:blank"], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
fails = 0
def check(name, ok, got=""):
    global fails
    print(("OK   " if ok else "FAIL ") + name + ("" if ok else f" (dapat: {got})")); fails += 0 if ok else 1
try:
    for _ in range(150):
        try: page = next(t for t in json.load(urllib.request.urlopen("http://127.0.0.1:9348/json")) if t["type"] == "page"); break
        except Exception: time.sleep(0.2)
    ws = websocket.create_connection(page["webSocketDebuggerUrl"], timeout=30); n = [0]; errors = []
    def call(m, **p):
        n[0] += 1; ws.send(json.dumps({"id": n[0], "method": m, "params": p}))
        while True:
            r = json.loads(ws.recv())
            if r.get("method") == "Runtime.exceptionThrown": errors.append(str(r["params"]["exceptionDetails"].get("exception", {}).get("description", ""))[:160])
            if r.get("id") == n[0]: return r.get("result", {})
    ev = lambda js: call("Runtime.evaluate", expression=js, returnByValue=True).get("result", {}).get("value")
    def wait(js, t=8):
        for _ in range(int(t / 0.2)):
            if ev(js): return True
            time.sleep(0.2)
        return False
    call("Page.enable"); call("Runtime.enable")
    call("Network.setCookie", name="joinner_session", value=cookie, domain=urllib.parse.urlparse(base).hostname, path="/", httpOnly=True)
    call("Page.navigate", url=base + "/app/dashboard"); time.sleep(2.5)
    ev("window.__mark = 'tetap'; document.getElementById('sidebar').scrollTop = 120; window.__sb = document.getElementById('sidebar')")
    ev("document.querySelector('#sidebar a[href=\"/app/reports/sales\"]').click()")
    check("Klik menu: URL berubah", wait("location.pathname === '/app/reports/sales'"), ev("location.pathname"))
    check("Tidak reload (state halaman tetap)", ev("window.__mark") == "tetap", ev("window.__mark"))
    check("Sidebar sama (tidak digambar ulang)", ev("window.__sb === document.getElementById('sidebar')"))
    check("Konten & judul berganti", wait("document.title.indexOf('Sales Reports') === 0 && !!document.querySelector('.report-filters')"), ev("document.title"))
    check("Menu aktif di sidebar ikut pindah", ev("(document.querySelector('#sidebar [aria-current=page]')||{}).getAttribute && document.querySelector('#sidebar [aria-current=page]').getAttribute('href')") == "/app/reports/sales")
    ev("var s = document.querySelector('[data-range-select]'); s.value = '7d'; s.dispatchEvent(new Event('change', {bubbles: true}))")
    check("Filter GET juga tanpa reload", wait("location.search.indexOf('range=7d') >= 0") and ev("window.__mark") == "tetap", ev("location.search"))
    ev("document.querySelector('#sidebar a[href=\"/app/customers/list\"]').click()")
    wait("location.pathname === '/app/customers/list'")
    ev("history.back()")
    check("Tombol Back kembali ke laporan tanpa reload", wait("location.pathname === '/app/reports/sales' && !!document.querySelector('.report-filters')") and ev("window.__mark") == "tetap", ev("location.pathname"))
    ev("document.querySelector('details.usermenu summary').click()")
    check("Menu pengguna (topbar baru) tetap berfungsi", ev("document.querySelector('details.usermenu').open"))
    ev("document.body.click()")
    check("Dropdown tertutup saat klik di luar", not ev("document.querySelector('details.usermenu').open"))
    ev("document.querySelector('#sidebar a[href=\"/app/sales/pos\"]') && document.querySelector('#sidebar a[href=\"/app/sales/pos\"]').click()")
    time.sleep(2.5)
    check("POS dimuat penuh (skrip sendiri)", ev("window.__mark") is None, ev("location.pathname"))
    call("Page.navigate", url=base + "/app/dashboard"); time.sleep(2)
    ev("window.__mark = 'tetap'")
    ev("var a = document.createElement('a'); a.href = '/app/purchasing/orders/new'; document.getElementById('konten').appendChild(a); a.click()")
    time.sleep(3)
    check("Form dokumen (doc-lines.js) dimuat penuh dan skripnya jalan", ev("location.pathname") == "/app/purchasing/orders/new" and ev("window.__mark") is None, [ev("location.pathname"), ev("window.__mark")])
    check("Tanpa error JS", not errors, errors[:3])
finally:
    proc.terminate()
print(f"---- {fails} gagal")
sys.exit(1 if fails else 0)
