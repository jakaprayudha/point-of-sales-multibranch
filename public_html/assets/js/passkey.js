/* Passkey (WebAuthn): daftar di halaman keamanan akun, login di halaman login. Data biner dikirim sebagai base64url. */
(function () {
    'use strict';
    var ok = window.PublicKeyCredential && navigator.credentials && navigator.credentials.create;
    var box = document.getElementById('passkey-add'), msg = document.getElementById('passkey-msg'), un = document.getElementById('passkey-unsupported');
    if (un) un.hidden = !!ok;
    if (!ok || !box) return;
    box.hidden = false;
    var b64u = function (buf) { var s = '', b = new Uint8Array(buf); for (var i = 0; i < b.length; i++) s += String.fromCharCode(b[i]); return btoa(s).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, ''); };
    var unb64u = function (s) { s = s.replace(/-/g, '+').replace(/_/g, '/'); while (s.length % 4) s += '='; var r = atob(s), b = new Uint8Array(r.length); for (var i = 0; i < r.length; i++) b[i] = r.charCodeAt(i); return b.buffer; };
    var say = function (t) { if (msg) msg.textContent = t; };
    var post = function (url, body, csrf) {
        return fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf }, body: JSON.stringify(body) }).then(function (r) { return r.json(); });
    };
    var csrfToken = function () { var i = document.querySelector('input[name=csrf]'); return i ? i.value : ''; };

    var reg = document.querySelector('[data-passkey-register]');
    if (reg) reg.addEventListener('click', function () {
        say('Ikuti petunjuk di perangkat…');
        fetch('/app/account/passkeys/options', { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (o) {
            o.challenge = unb64u(o.challenge); o.user.id = unb64u(o.user.id);
            o.excludeCredentials = (o.excludeCredentials || []).map(function (c) { return { type: c.type, id: unb64u(c.id) }; });
            return navigator.credentials.create({ publicKey: o });
        }).then(function (cred) {
            return post('/app/account/passkeys', { name: (document.getElementById('passkey-name') || {}).value || '',
                clientDataJSON: b64u(cred.response.clientDataJSON), attestationObject: b64u(cred.response.attestationObject) }, reg.dataset.csrf || csrfToken());
        }).then(function (r) { if (r.ok) location.reload(); else say(r.error || 'Gagal menambah passkey.'); }, function (e) { say('Dibatalkan atau gagal: ' + (e && e.message ? e.message : e)); });
    });

    var login = document.querySelector('[data-passkey-login]');
    if (login) login.addEventListener('click', function () {
        say('Ikuti petunjuk di perangkat…');
        fetch('/app/login/passkey/options', { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (o) {
            o.challenge = unb64u(o.challenge);
            return navigator.credentials.get({ publicKey: o });
        }).then(function (cred) {
            return post('/app/login/passkey', { id: cred.id, clientDataJSON: b64u(cred.response.clientDataJSON), authenticatorData: b64u(cred.response.authenticatorData),
                signature: b64u(cred.response.signature), userHandle: cred.response.userHandle ? b64u(cred.response.userHandle) : null }, csrfToken());
        }).then(function (r) { if (r.ok) location.href = r.redirect; else say(r.error || 'Login passkey gagal.'); }, function (e) { say('Dibatalkan atau gagal: ' + (e && e.message ? e.message : e)); });
    });
})();
