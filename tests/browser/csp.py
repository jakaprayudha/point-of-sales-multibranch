"""Periksa pelanggaran Content-Security-Policy dan error JavaScript di halaman-halaman utama (opsional; Chrome + websocket-client).
Pemakaian: python3 tests/browser/csp.py <cookie> <folder output> http://localhost:8099 /app/dashboard /app/sales/pos ...
Mencetak "OK path" atau "CSP path: ..." / "JS path: ..."; kode keluar 1 bila ada pelanggaran."""
import json, sys, time, subprocess, urllib.request, urllib.parse
import websocket
cookie, out, base = sys.argv[1:4]; paths = sys.argv[4:]
proc = subprocess.Popen(["/Applications/Google Chrome.app/Contents/MacOS/Google Chrome", "--headless=new", "--disable-gpu", "--remote-debugging-port=9343",
    f"--user-data-dir={out}/chrome-csp-{int(time.time())}", "about:blank"], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
bad = 0
try:
    for _ in range(50):
        try: page = next(t for t in json.load(urllib.request.urlopen("http://127.0.0.1:9343/json")) if t["type"] == "page"); break
        except Exception: time.sleep(0.2)
    ws = websocket.create_connection(page["webSocketDebuggerUrl"], timeout=30); n = [0]; errors = []
    def call(m, **p):
        n[0] += 1; ws.send(json.dumps({"id": n[0], "method": m, "params": p}))
        while True:
            r = json.loads(ws.recv())
            if r.get("method") == "Runtime.exceptionThrown": errors.append(r["params"]["exceptionDetails"].get("exception", {}).get("description", r["params"]["exceptionDetails"].get("text"))[:160])
            if r.get("id") == n[0]: return r.get("result", {})
    call("Network.enable"); call("Page.enable"); call("Runtime.enable")
    call("Network.setCookie", name="joinner_session", value=cookie, domain=urllib.parse.urlparse(base).hostname, path="/", httpOnly=True)
    call("Page.addScriptToEvaluateOnNewDocument", source="window.__csp=[];document.addEventListener('securitypolicyviolation',function(e){window.__csp.push(e.violatedDirective+' '+(e.blockedURI||'inline')+' '+(e.sourceFile||'')+':'+e.lineNumber)});")
    for p in paths:
        errors.clear()
        call("Page.navigate", url=base + p); time.sleep(1.8)
        v = call("Runtime.evaluate", expression="JSON.stringify(window.__csp||[])", returnByValue=True).get("result", {}).get("value") or "[]"
        v = json.loads(v)
        if v: bad += 1; print("CSP", p, v[:3])
        elif errors: bad += 1; print("JS ", p, errors[:2])
        else: print("OK ", p, "·", call("Runtime.evaluate", expression="document.title", returnByValue=True).get("result", {}).get("value"))
finally:
    proc.terminate()
sys.exit(1 if bad else 0)
