"""Uji alur QRIS dinamis di POS (opsional; Chrome + websocket-client, server uji dengan payment.qris.provider = fake).
Pemakaian: python3 tests/browser/qris.py <cookie kasir dengan shift terbuka> <folder output> http://localhost:8099 <SKU barang pcs>
Alur: tambah barang, pilih QRIS, tampilkan QR (dibaca balik dengan BarcodeDetector), simulasikan lunas, bayar."""
import json, sys, time, base64, subprocess, urllib.request, urllib.parse
import websocket
cookie, out, base, sku = sys.argv[1:5]
proc = subprocess.Popen(["/Applications/Google Chrome.app/Contents/MacOS/Google Chrome", "--headless=new", "--disable-gpu", "--hide-scrollbars",
    "--remote-debugging-port=9342", f"--user-data-dir={out}/chrome-qris-{int(time.time())}", "about:blank"], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
try:
    for _ in range(50):
        try: page = next(t for t in json.load(urllib.request.urlopen("http://127.0.0.1:9342/json")) if t["type"] == "page"); break
        except Exception: time.sleep(0.2)
    ws = websocket.create_connection(page["webSocketDebuggerUrl"], timeout=30); n = [0]
    def call(m, **p):
        n[0] += 1; ws.send(json.dumps({"id": n[0], "method": m, "params": p}))
        while True:
            r = json.loads(ws.recv())
            if r.get("id") == n[0]: return r.get("result", {})
    def js(e): return call("Runtime.evaluate", expression=e, awaitPromise=True, returnByValue=True).get("result", {}).get("value")
    def wait(e, timeout=10):
        end = time.time() + timeout
        while time.time() < end:
            if js("!!(" + e + ")"): return True
            time.sleep(0.2)
        print("TIMEOUT:", e); return False
    call("Network.enable"); call("Page.enable")
    call("Network.setCookie", name="joinner_session", value=cookie, domain=urllib.parse.urlparse(base).hostname, path="/", httpOnly=True)
    call("Emulation.setDeviceMetricsOverride", width=1366, height=900, deviceScaleFactor=1, mobile=False)
    call("Page.navigate", url=base + "/app/sales/pos"); time.sleep(2.5)
    js(f"(function(){{var e=document.getElementById('pos-q'); e.value={json.dumps(sku)}; e.dispatchEvent(new KeyboardEvent('keydown',{{key:'Enter',bubbles:true}}));}})()")
    wait("!document.getElementById('pos-item').hidden")
    js("document.getElementById('it-qty').value='2'; document.getElementById('it-qty').dispatchEvent(new Event('input',{bubbles:true})); document.getElementById('it-add').click()")
    time.sleep(0.3)
    js("document.querySelector('.pay-method[data-method=qris]').click()"); time.sleep(0.3)
    print("bayar diblokir sebelum QR:", js("document.getElementById('pay-btn').disabled"), "|", js("document.getElementById('pos-error').textContent"))
    js("document.querySelector('#pay-rows [data-qris]').click()")
    print("modal QR tampil:", wait("!document.getElementById('qris').hidden && document.querySelector('#qris-code svg')"))
    decoded = js("""(async () => { const svg = document.querySelector('#qris-code svg').outerHTML; const img = new Image(); img.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(svg);
        await img.decode(); const c = document.createElement('canvas'); c.width = img.width; c.height = img.height; c.getContext('2d').drawImage(img, 0, 0);
        const r = await new BarcodeDetector({formats:['qr_code']}).detect(c); return r.length ? r[0].rawValue : null; })()""")
    print("QR terbaca:", (decoded or '')[:40] + '…', "| QRIS EMVCo:", bool(decoded and decoded.startswith('000201')))
    open(f"{out}/qris-modal.png", "wb").write(base64.b64decode(call("Page.captureScreenshot", format="png")["data"]))
    js("document.getElementById('qris-sim').click()")
    print("status lunas:", wait("document.getElementById('qris-status').classList.contains('paid')"), js("document.getElementById('qris-status').textContent"))
    wait("document.getElementById('qris').hidden", 5)
    print("bayar aktif:", js("!document.getElementById('pay-btn').disabled"), "| badge:", js("(document.querySelector('#pay-rows .badge')||{}).textContent"))
    js("document.getElementById('pay-btn').click()")
    wait("!document.getElementById('done').hidden || document.getElementById('pos-error').textContent", 8)
    print("hasil:", js("document.getElementById('done-title').textContent"), js("document.getElementById('done-no').textContent"), "| error:", js("document.getElementById('pos-error').textContent"))
finally:
    proc.terminate()
