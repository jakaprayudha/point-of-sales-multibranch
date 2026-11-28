"""Uji passkey di Chrome dengan virtual authenticator (CDP WebAuthn): daftar di halaman keamanan, lalu login tanpa password.
Pemakaian: python3 tests/browser/passkey.py <cookie> <folder output> http://localhost:8099"""
import json, sys, time, subprocess, urllib.request, urllib.parse
import websocket
cookie, out, base = sys.argv[1:4]
proc = subprocess.Popen(["/Applications/Google Chrome.app/Contents/MacOS/Google Chrome", "--headless=new", "--disable-gpu", "--remote-debugging-port=9346",
    f"--user-data-dir={out}/chrome-passkey-{int(time.time())}", "about:blank"], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
fails = 0
def check(name, ok, got=""):
    global fails
    print(("OK   " if ok else "FAIL ") + name + ("" if ok else f" (dapat: {got})")); fails += 0 if ok else 1
try:
    for _ in range(50):
        try: page = next(t for t in json.load(urllib.request.urlopen("http://127.0.0.1:9346/json")) if t["type"] == "page"); break
        except Exception: time.sleep(0.2)
    ws = websocket.create_connection(page["webSocketDebuggerUrl"], timeout=30); n = [0]; errors = []
    def call(m, **p):
        n[0] += 1; ws.send(json.dumps({"id": n[0], "method": m, "params": p}))
        while True:
            r = json.loads(ws.recv())
            if r.get("method") == "Runtime.exceptionThrown": errors.append(str(r["params"]["exceptionDetails"].get("exception", {}).get("description", ""))[:160])
            if r.get("id") == n[0]: return r.get("result", {})
    ev = lambda js: call("Runtime.evaluate", expression=js, returnByValue=True).get("result", {}).get("value")
    call("Page.enable"); call("Runtime.enable"); call("WebAuthn.enable")
    call("WebAuthn.addVirtualAuthenticator", options={"protocol": "ctap2", "transport": "internal", "hasResidentKey": True, "hasUserVerification": True, "isUserVerified": True, "automaticPresenceSimulation": True})
    call("Network.setCookie", name="joinner_session", value=cookie, domain=urllib.parse.urlparse(base).hostname, path="/", httpOnly=True)
    call("Page.navigate", url=base + "/app/account/security"); time.sleep(2)
    check("Tombol tambah passkey tampil", ev("!document.getElementById('passkey-add').hidden"))
    ev("document.getElementById('passkey-name').value = 'Chrome uji'; document.querySelector('[data-passkey-register]').click()"); time.sleep(3)
    check("Passkey terdaftar di daftar", ev("document.body.innerText.indexOf('Chrome uji') >= 0"), ev("(document.getElementById('passkey-msg')||{}).textContent"))
    call("Network.clearBrowserCookies")
    call("Page.navigate", url=base + "/app/login"); time.sleep(2)
    ev("document.querySelector('[data-passkey-login]').click()"); time.sleep(3)
    check("Login dengan passkey → dashboard", ev("location.pathname") == "/app/dashboard", [ev("location.pathname"), ev("(document.getElementById('passkey-msg')||{}).textContent")])
    check("Tanpa error JS", not errors, errors[:2])
finally:
    proc.terminate()
print(f"---- {fails} gagal")
sys.exit(1 if fails else 0)
