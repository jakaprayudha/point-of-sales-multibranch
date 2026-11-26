(function () {
    'use strict';
    document.documentElement.classList.add('js');

    // Event analytics hanya dimasukkan ke dataLayer. Tidak ada data yang dikirim
    // ke pihak ketiga sampai alat analytics dipasang. Jangan kirim isi form.
    window.dataLayer = window.dataLayer || [];
    function track(event, label) {
        window.dataLayer.push({ event: event, label: label || '', path: document.body.dataset.path });
    }

    var path = document.body.dataset.path;
    track('page_view');
    if (path.indexOf('/fitur') === 0) track('feature_page_view', location.hash.slice(1));

    document.addEventListener('click', function (ev) {
        var el = ev.target.closest('[data-track]');
        if (el) track(el.dataset.track, el.dataset.label);
    });
    var viewed = document.querySelector('[data-track-view]');
    if (viewed) track(viewed.dataset.trackView);

    // Header mendapat bayangan setelah halaman di-scroll.
    var header = document.querySelector('.header');
    function onScroll() { header.classList.toggle('scrolled', window.scrollY > 8); }
    window.addEventListener('scroll', onScroll, { passive: true });
    onScroll();

    // Konten muncul perlahan saat terlihat. Tanpa dukungan observer, langsung tampil.
    var reveals = document.querySelectorAll('.reveal');
    if ('IntersectionObserver' in window) {
        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (en) {
                if (en.isIntersecting) { en.target.classList.add('in'); io.unobserve(en.target); }
            });
        }, { rootMargin: '0px 0px -8% 0px', threshold: 0.08 });
        reveals.forEach(function (el) { io.observe(el); });
    } else {
        reveals.forEach(function (el) { el.classList.add('in'); });
    }

    var button = document.querySelector('.menu-btn');
    var menu = document.getElementById('menu');
    function setMenu(open) {
        menu.classList.toggle('open', open);
        button.setAttribute('aria-expanded', String(open));
    }
    button.addEventListener('click', function () { setMenu(!menu.classList.contains('open')); });
    menu.addEventListener('click', function (ev) { if (ev.target.closest('a')) setMenu(false); });
    document.addEventListener('keydown', function (ev) {
        if (ev.key === 'Escape' && menu.classList.contains('open')) { setMenu(false); button.focus(); }
    });

    var form = document.getElementById('demo-form');
    if (form) {
        form.addEventListener('input', function () { track('demo_form_started'); }, { once: true });
        form.addEventListener('submit', function () {
            form.querySelector('[type=submit]').disabled = true;
        });
        window.addEventListener('pageshow', function () {
            form.querySelector('[type=submit]').disabled = false;
        });
        var invalid = form.querySelector('[aria-invalid="true"]');
        if (invalid) invalid.focus();
    }
})();
