"""Uji tur terpandu & tombol bantuan di browser (opsional; Chrome + websocket-client).
Pemakaian: python3 tests/browser/tour.py <cookie> <folder output> http://localhost:8099 [/app/dashboard]
Membuka halaman dengan ?tour=1, memastikan kotak tur muncul, tombol Lanjut/Kembali/Tutup bekerja, dan tidak ada error JS."""
import json, sys, time, subprocess, urllib.request, urllib.parse
import websocket
cookie, out, base = sys.argv[1:4]; path = sys.argv[4] if len(sys.argv) > 4 else "/app/dashboard"
proc = subprocess.Popen(["/Applications/Google Chrome.app/Contents/MacOS/Google Chrome", "--headless=new", "--disable-gpu", "--remote-debugging-port=9344",
    "--window-size=1280,900", f"--user-data-dir={out}/chrome-tour-{int(time.time())}", "about:blank"], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
fails = 0
def check(name, ok, got=""):
    global fails
    print(("OK   " if ok else "FAIL ") + name + ("" if ok else f" (dapat: {got})"))
    fails += 0 if ok else 1
try:
    for _ in range(50):
        try: page = next(t for t in json.load(urllib.request.urlopen("http://127.0.0.1:9344/json")) if t["type"] == "page"); break
        except Exception: time.sleep(0.2)
    ws = websocket.create_connection(page["webSocketDebuggerUrl"], timeout=30); n = [0]; errors = []
    def call(m, **p):
        n[0] += 1; ws.send(json.dumps({"id": n[0], "method": m, "params": p}))
        while True:
            r = json.loads(ws.recv())
            if r.get("method") == "Runtime.exceptionThrown": errors.append(str(r["params"]["exceptionDetails"].get("exception", {}).get("description", ""))[:160])
            if r.get("id") == n[0]: return r.get("result", {})
    ev = lambda js: call("Runtime.evaluate", expression=js, returnByValue=True).get("result", {}).get("value")
    call("Page.enable"); call("Runtime.enable")
    call("Network.setCookie", name="joinner_session", value=cookie, domain=urllib.parse.urlparse(base).hostname, path="/", httpOnly=True)
    call("Page.navigate", url=base + path + "?tour=1"); time.sleep(2)
    first = ev("(document.querySelector('.tour-box b')||{}).textContent||''")
    check("Kotak tur muncul", bool(first), first)
    check("Elemen disorot", ev("document.querySelectorAll('.tour-target').length") == 1, ev("document.querySelectorAll('.tour-target').length"))
    c1 = ev("document.querySelector('.tour-nav small').textContent")
    ev("[...document.querySelectorAll('.tour-nav button')].find(b => /Lanjut|Next/.test(b.textContent)).click()"); time.sleep(0.4)
    c2 = ev("document.querySelector('.tour-nav small').textContent")
    check("Lanjut ke langkah 2", c1.startswith("1 /") and c2.startswith("2 /"), f"{c1} → {c2}")
    ev("[...document.querySelectorAll('.tour-nav button')].find(b => /Kembali|Back/.test(b.textContent)).click()"); time.sleep(0.4)
    check("Kembali ke langkah 1", ev("document.querySelector('.tour-nav small').textContent").startswith("1 /"))
    ev("document.dispatchEvent(new KeyboardEvent('keydown', {key: 'Escape'}))"); time.sleep(0.3)
    check("Esc menutup tur", ev("!document.querySelector('.tour-box') && !document.querySelector('.tour-target')"))
    check("Tur ditandai sudah dilihat", ev("Object.keys(localStorage).some(k => k.startsWith('tour:'))"))
    ev("document.querySelector('details.helpmenu > summary').click()"); time.sleep(0.3)
    check("Panel bantuan terbuka", ev("document.querySelector('details.helpmenu').open && !!document.querySelector('.help-pop h2')"))
    ev("document.querySelector('[data-tour-start]').click()"); time.sleep(0.6)
    check("Mulai tur dari panel bantuan", ev("!!document.querySelector('.tour-box') && !document.querySelector('details.helpmenu').open"))
    check("Tanpa error JS", not errors, errors[:2])
finally:
    proc.terminate()
print(f"---- {fails} gagal")
sys.exit(1 if fails else 0)
