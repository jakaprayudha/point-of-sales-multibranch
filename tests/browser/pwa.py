"""Uji PWA di Chrome headless (opsional; Chrome + websocket-client): manifest dapat dipasang, service worker aktif,
navigasi offline menampilkan halaman offline, dan POS tetap terbuka offline.
Pemakaian: JOINNER_CONFIG=config/config.test.php python3 tests/browser/pwa.py <cookie kasir> <folder output>
Skrip menjalankan server PHP sendiri di port 8097 lalu mematikannya untuk mensimulasikan offline
(emulasi offline Chrome tidak berlaku untuk fetch dari service worker)."""
import json, os, sys, time, subprocess, urllib.request, urllib.parse
import websocket
cookie, out = sys.argv[1:3]
base = "http://localhost:8097"
root = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
server = subprocess.Popen(["php", "-S", "localhost:8097", "-t", "public_html", "public_html/index.php"], cwd=root, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
for _ in range(50):
    try: urllib.request.urlopen(base + "/app/login"); break
    except Exception: time.sleep(0.2)
proc = subprocess.Popen(["/Applications/Google Chrome.app/Contents/MacOS/Google Chrome", "--headless=new", "--disable-gpu", "--remote-debugging-port=9345",
    f"--user-data-dir={out}/chrome-pwa-{int(time.time())}", "about:blank"], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
bad = 0
def report(name, okv, detail=""):
    global bad
    print(("OK   " if okv else "FAIL ") + name + (f" ({detail})" if detail != "" else ""))
    bad += 0 if okv else 1
try:
    for _ in range(50):
        try: page = next(t for t in json.load(urllib.request.urlopen("http://127.0.0.1:9345/json")) if t["type"] == "page"); break
        except Exception: time.sleep(0.2)
    ws = websocket.create_connection(page["webSocketDebuggerUrl"], timeout=30); n = [0]
    def call(m, **p):
        n[0] += 1; ws.send(json.dumps({"id": n[0], "method": m, "params": p}))
        while True:
            r = json.loads(ws.recv())
            if r.get("id") == n[0]: return r.get("result", r.get("error", {}))
    def js(e): return call("Runtime.evaluate", expression=e, awaitPromise=True, returnByValue=True).get("result", {}).get("value")
    call("Network.enable"); call("Page.enable")
    call("Network.setCookie", name="joinner_session", value=cookie, domain=urllib.parse.urlparse(base).hostname, path="/", httpOnly=True)
    call("Page.navigate", url=base + "/app/dashboard"); time.sleep(2.5)
    scope = js("navigator.serviceWorker.ready.then(function (r) { return r.scope; })")
    report("Service worker aplikasi aktif", scope == base + "/app/", scope)
    m = call("Page.getAppManifest")
    report("Manifest terbaca tanpa error", m.get("url", "").endswith("/app/manifest.webmanifest") and not m.get("errors"), m.get("errors"))
    inst = call("Page.getInstallabilityErrors").get("installabilityErrors", [])
    report("Dapat dipasang (installable)", not inst, [e.get("errorId") for e in inst])
    call("Page.navigate", url=base + "/app/sales/pos"); time.sleep(3)
    report("POS: service worker POS", js("navigator.serviceWorker.getRegistration('/app/sales/pos').then(function (r) { return r && r.scope; })") == base + "/app/sales/")
    server.terminate(); server.wait()
    call("Page.navigate", url=base + "/app/inventory/overview"); time.sleep(2)
    report("Offline: halaman 'Tidak ada koneksi'", "Tidak ada koneksi" in (js("document.title") or ""), js("document.title"))
    call("Page.navigate", url=base + "/app/sales/pos"); time.sleep(2.5)
    report("Offline: POS tetap terbuka", bool(js("!!document.getElementById('pos-q')")), js("document.title"))
finally:
    proc.terminate()
    if server.poll() is None: server.terminate()
sys.exit(1 if bad else 0)
