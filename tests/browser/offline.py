"""Uji POS offline di Chrome headless (opsional, butuh Google Chrome dan paket websocket-client).
Pemakaian (server uji jalan, kasir dengan shift terbuka):
  python3 tests/browser/offline.py <cookie joinner_session> <folder output> http://localhost:8099 <SKU kain>
Alur: buka POS, putus koneksi, jual dari katalog lokal, muat ulang halaman offline, sambung lagi, cek sinkron."""
import json, sys, time, base64, subprocess, urllib.request, urllib.parse
import websocket
cookie, out, base, sku = sys.argv[1:5]
proc = subprocess.Popen(["/Applications/Google Chrome.app/Contents/MacOS/Google Chrome", "--headless=new", "--disable-gpu", "--hide-scrollbars",
    "--remote-debugging-port=9339", f"--user-data-dir={out}/chrome-offline", "about:blank"], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
try:
    for _ in range(50):
        try: page = next(t for t in json.load(urllib.request.urlopen("http://127.0.0.1:9339/json")) if t["type"] == "page"); break
        except Exception: time.sleep(0.2)
    ws = websocket.create_connection(page["webSocketDebuggerUrl"], timeout=30); n = [0]
    def call(m, **p):
        n[0] += 1; ws.send(json.dumps({"id": n[0], "method": m, "params": p}))
        while True:
            r = json.loads(ws.recv())
            if r.get("id") == n[0]: return r.get("result", {})
    def js(e):
        return call("Runtime.evaluate", expression=e, awaitPromise=True, returnByValue=True).get("result", {}).get("value")
    def wait(e, timeout=10):
        end = time.time() + timeout
        while time.time() < end:
            if js("!!(" + e + ")"): return True
            time.sleep(0.2)
        print("TIMEOUT:", e); return False
    def shot(name, h=900):
        call("Emulation.setDeviceMetricsOverride", width=1366, height=h, deviceScaleFactor=1, mobile=False); time.sleep(0.4)
        open(f"{out}/{name}.png", "wb").write(base64.b64decode(call("Page.captureScreenshot", format="png")["data"]))
    def typ(sel, text):
        js(f"(function(){{var e=document.querySelector('{sel}'); e.focus(); e.value={json.dumps(text)}; e.dispatchEvent(new Event('input',{{bubbles:true}}));}})()")
    def offline(flag):
        call("Network.emulateNetworkConditions", offline=flag, latency=0, downloadThroughput=-1, uploadThroughput=-1)
    call("Network.enable"); call("Page.enable")
    call("Network.setCookie", name="joinner_session", value=cookie, domain=urllib.parse.urlparse(base).hostname, path="/", httpOnly=True)
    call("Emulation.setDeviceMetricsOverride", width=1366, height=900, deviceScaleFactor=1, mobile=False)

    call("Page.navigate", url=base + "/app/sales/pos"); time.sleep(2.5)
    wait("navigator.serviceWorker && navigator.serviceWorker.controller === null || true")
    print("SW terdaftar:", js("navigator.serviceWorker.getRegistrations().then(r => r.length)"))
    # Muat ulang sekali agar halaman dikendalikan service worker dan tersimpan di cache.
    call("Page.reload"); time.sleep(2.5)
    print("halaman dikendalikan SW:", js("!!navigator.serviceWorker.controller"))
    print("katalog offline:", js("new Promise(r => { var q = indexedDB.open('joinner-pos'); q.onsuccess = () => { var g = q.result.transaction('kv').objectStore('kv').getAllKeys(); g.onsuccess = () => r(g.result.map(String).join(',')); }; })"))

    offline(True); time.sleep(0.8)
    print("status saat offline:", js("document.getElementById('pos-net-text').textContent"))
    typ('#pos-q', sku); js("document.getElementById('pos-q').dispatchEvent(new KeyboardEvent('keydown',{key:'Enter',bubbles:true}))")
    print("barang dari katalog lokal:", wait("!document.getElementById('pos-item').hidden"), js("document.getElementById('it-name').textContent"))
    typ('#it-qty', '1,5'); time.sleep(0.2)
    print("alokasi roll:", js("document.getElementById('it-alloc').textContent"), "|", js("document.getElementById('it-line-total').textContent"))
    js("document.getElementById('it-add').click()"); time.sleep(0.3)
    js("document.querySelector('.pay-method[data-method=cash]').click()"); time.sleep(0.2)
    js("document.querySelector('#pay-quick [data-cash]:last-child').click()"); time.sleep(0.2)
    js("document.getElementById('pay-btn').click()")
    wait("!document.getElementById('done').hidden || document.getElementById('pos-error').textContent", 8)
    print("hasil offline:", js("document.getElementById('done-title').textContent"), js("document.getElementById('done-no').textContent"),
          "| kembalian", js("document.getElementById('done-change').textContent"), "| error:", js("document.getElementById('pos-error').textContent"))
    print("status:", js("document.getElementById('pos-net-text').textContent"))
    rec = js("new Promise(r => { var q = indexedDB.open('joinner-pos'); q.onsuccess = () => { var g = q.result.transaction('queue').objectStore('queue').getAll(); g.onsuccess = () => r(g.result.map(x => ({no: x.offline_no, terenkripsi: x.data instanceof ArrayBuffer, ukuran: x.data.byteLength}))); }; })")
    print("antrean IndexedDB:", rec)
    shot("offline-done")
    js("document.getElementById('done-new').click()"); time.sleep(0.3)

    # Muat ulang halaman saat masih offline: halaman disajikan service worker.
    call("Page.reload"); time.sleep(2.5)
    print("muat ulang offline:", js("document.title"), "| POS ada:", js("!!document.getElementById('pos')"), "|", js("document.getElementById('pos-net-text') && document.getElementById('pos-net-text').textContent"))
    print("voucher saat offline:", js("(function(){ document.getElementById('voucher').value='HEMAT25'; return 'ok'; })()"))

    offline(False); time.sleep(0.5)
    js("window.dispatchEvent(new Event('online'))")
    wait("document.getElementById('pos-net-text').textContent === 'Online'", 15)
    print("setelah online:", js("document.getElementById('pos-net-text').textContent"))
    print("antrean tersisa:", js("new Promise(r => { var q = indexedDB.open('joinner-pos'); q.onsuccess = () => { var g = q.result.transaction('queue').objectStore('queue').count(); g.onsuccess = () => r(g.result); }; })"))
    shot("offline-synced")
finally:
    proc.terminate()
