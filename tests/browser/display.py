"""Uji layar pelanggan di browser (opsional; Chrome + websocket-client): POS dan /layar/{token} di dua tab.
Pemakaian: python3 tests/browser/display.py <cookie kasir dengan shift terbuka> <folder output> http://localhost:8099 <kata cari barang>"""
import json, sys, time, subprocess, urllib.request, urllib.parse
import websocket
cookie, out, base, term = sys.argv[1:5]
proc = subprocess.Popen(["/Applications/Google Chrome.app/Contents/MacOS/Google Chrome", "--headless=new", "--disable-gpu", "--remote-debugging-port=9345",
    "--window-size=1280,900", f"--user-data-dir={out}/chrome-display-{int(time.time())}", "about:blank"], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
fails = 0
def check(name, ok, got=""):
    global fails
    print(("OK   " if ok else "FAIL ") + name + ("" if ok else f" (dapat: {got})")); fails += 0 if ok else 1
class Tab:
    def __init__(self, ws_url):
        self.ws = websocket.create_connection(ws_url, timeout=30); self.n = 0; self.errors = []
    def call(self, m, **p):
        self.n += 1; self.ws.send(json.dumps({"id": self.n, "method": m, "params": p}))
        while True:
            r = json.loads(self.ws.recv())
            if r.get("method") == "Runtime.exceptionThrown": self.errors.append(str(r["params"]["exceptionDetails"].get("exception", {}).get("description", ""))[:160])
            if r.get("id") == self.n: return r.get("result", {})
    def ev(self, js): return self.call("Runtime.evaluate", expression=js, returnByValue=True, awaitPromise=True).get("result", {}).get("value")
try:
    for _ in range(50):
        try: page = next(t for t in json.load(urllib.request.urlopen("http://127.0.0.1:9345/json")) if t["type"] == "page"); break
        except Exception: time.sleep(0.2)
    pos = Tab(page["webSocketDebuggerUrl"]); pos.call("Page.enable"); pos.call("Runtime.enable")
    pos.call("Network.setCookie", name="joinner_session", value=cookie, domain=urllib.parse.urlparse(base).hostname, path="/", httpOnly=True)
    pos.call("Page.navigate", url=base + "/app/sales/pos"); time.sleep(2.5)
    token = pos.ev("document.getElementById('pos').dataset.display")
    check("POS punya token layar", bool(token) and len(token) == 32, token)
    t2 = json.loads(urllib.request.urlopen(urllib.request.Request(f"http://127.0.0.1:9345/json/new?{urllib.parse.quote(base + '/layar/' + token)}", method="PUT")).read())
    disp = Tab(t2["webSocketDebuggerUrl"]); disp.call("Runtime.enable"); time.sleep(2)
    check("Layar awal: selamat datang", disp.ev("!document.getElementById('d-idle').hidden"))
    # Enter = cari langsung seperti scanner (tanpa timer debounce, yang ditahan Chrome di tab latar belakang).
    pos.ev(f"(function(){{var q=document.getElementById('pos-q'); q.value={json.dumps(term)}; q.dispatchEvent(new KeyboardEvent('keydown',{{key:'Enter',bubbles:true}}));}})()")
    for _ in range(25):
        time.sleep(0.4)
        if pos.ev("!document.getElementById('pos-item').hidden && !document.getElementById('it-add').disabled"): break
    pos.ev("document.getElementById('it-add').click()"); time.sleep(1.2)
    label = pos.ev("(document.querySelector('#cart li b')||{}).textContent||''")
    check("Barang masuk keranjang POS", bool(label), label)
    time.sleep(0.8)
    check("Layar menampilkan barang (BroadcastChannel)", disp.ev("document.getElementById('d-lines').textContent").find(label) >= 0 if label else False, disp.ev("document.getElementById('d-lines').textContent"))
    check("Total layar = total POS", disp.ev("document.getElementById('d-total').textContent") == pos.ev("document.getElementById('sum-total').textContent").replace(" ", " "),
        [disp.ev("document.getElementById('d-total').textContent"), pos.ev("document.getElementById('sum-total').textContent")])
    check("Tanpa error JS", not pos.errors and not disp.errors, pos.errors[:2] + disp.errors[:2])
finally:
    proc.terminate()
print(f"---- {fails} gagal")
sys.exit(1 if fails else 0)
