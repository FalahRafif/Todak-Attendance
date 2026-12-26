// Interaksi halaman depan. Halaman tetap terbaca tanpa berkas ini; GSAP hanya menambah gerak.
(function () {
    'use strict';

    var nav = document.querySelector('.nav');
    var burger = document.querySelector('.burger');
    var menu = document.getElementById('menu');
    var hasScrollTrigger = Boolean(window.gsap && window.ScrollTrigger);

    function refresh() {
        if (hasScrollTrigger) { window.ScrollTrigger.refresh(); }
    }

    // Menu ponsel
    function setMenu(open) {
        menu.classList.toggle('open', open);
        nav.classList.toggle('open', open);
        burger.setAttribute('aria-expanded', open ? 'true' : 'false');
        burger.setAttribute('aria-label', open ? 'Tutup menu' : 'Buka menu');
    }
    burger.addEventListener('click', function () { setMenu(!menu.classList.contains('open')); });
    menu.addEventListener('click', function (event) { if (event.target.closest('a')) { setMenu(false); } });
    document.addEventListener('keydown', function (event) { if (event.key === 'Escape') { setMenu(false); } });

    // Latar navigasi setelah digulir
    function onScroll() { nav.classList.toggle('scrolled', window.scrollY > 8); }
    window.addEventListener('scroll', onScroll, { passive: true });
    onScroll();

    // Sorot menu bagian yang sedang terlihat
    var links = Array.prototype.slice.call(document.querySelectorAll('.menu-link'));
    if ('IntersectionObserver' in window) {
        var observer = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                links.forEach(function (link) {
                    if (link.getAttribute('href') === '#' + entry.target.id) {
                        link.classList.toggle('active', entry.isIntersecting);
                    }
                });
            });
        }, { rootMargin: '-45% 0px -50% 0px' });
        links.forEach(function (link) {
            var target = document.querySelector(link.getAttribute('href'));
            if (target) { observer.observe(target); }
        });
    }

    // Tab (bisa bersarang)
    document.querySelectorAll('[role="tablist"]').forEach(function (list) {
        var tabs = Array.prototype.slice.call(list.querySelectorAll('[role="tab"]'));
        function select(tab) {
            tabs.forEach(function (item) {
                var active = item === tab;
                item.setAttribute('aria-selected', active ? 'true' : 'false');
                item.tabIndex = active ? 0 : -1;
                document.getElementById(item.getAttribute('aria-controls')).classList.toggle('is-active', active);
            });
            refresh();
        }
        tabs.forEach(function (tab, index) {
            tab.tabIndex = tab.getAttribute('aria-selected') === 'true' ? 0 : -1;
            tab.addEventListener('click', function () { select(tab); });
            tab.addEventListener('keydown', function (event) {
                var step = event.key === 'ArrowRight' ? 1 : (event.key === 'ArrowLeft' ? -1 : 0);
                if (!step) { return; }
                event.preventDefault();
                var next = tabs[(index + step + tabs.length) % tabs.length];
                select(next);
                next.focus();
            });
        });
    });

    document.querySelectorAll('details').forEach(function (item) { item.addEventListener('toggle', refresh); });

    // Video dimuat hanya setelah diklik
    var video = document.querySelector('[data-youtube]');
    if (video) {
        video.addEventListener('click', function (event) {
            event.preventDefault();
            var frame = document.createElement('iframe');
            frame.src = 'https://www.youtube-nocookie.com/embed/' + video.dataset.youtube + '?autoplay=1&rel=0';
            frame.title = 'Video perkenalan';
            frame.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen';
            frame.referrerPolicy = 'strict-origin-when-cross-origin';
            var box = document.createElement('div');
            box.className = 'video';
            box.appendChild(frame);
            video.replaceWith(box);
        });
    }

    // Perbesar gambar
    if (window.GLightbox) { window.GLightbox({ selector: '.zoom', loop: false, touchNavigation: true }); }

    // Gerak (GSAP), dilewati bila perangkat meminta gerak dikurangi
    if (!hasScrollTrigger) { return; }
    var gsap = window.gsap;
    gsap.registerPlugin(window.ScrollTrigger);

    gsap.matchMedia().add('(prefers-reduced-motion: no-preference)', function () {
        var intro = gsap.timeline({ defaults: { ease: 'power3.out', duration: 0.7 } });
        intro.from('[data-hero]', { y: 28, autoAlpha: 0, stagger: 0.1, clearProps: 'all' })
            .from('.stage-browser', { x: 60, autoAlpha: 0 }, 0.25)
            .from('.stage-phone', { y: 90, autoAlpha: 0 }, 0.5)
            .from('.chip', { scale: 0.6, autoAlpha: 0, stagger: 0.18, ease: 'back.out(2)' }, 0.9);

        gsap.to('.chip-a', { y: -10, duration: 2.2, ease: 'sine.inOut', yoyo: true, repeat: -1 });
        gsap.to('.chip-b', { y: 10, duration: 2.6, ease: 'sine.inOut', yoyo: true, repeat: -1 });
        gsap.to('.stage-phone', { yPercent: -9, ease: 'none', scrollTrigger: { trigger: '.hero', start: 'top top', end: 'bottom top', scrub: true } });

        gsap.utils.toArray('[data-reveal]').forEach(function (element) {
            gsap.from(element, { y: 34, autoAlpha: 0, duration: 0.7, ease: 'power2.out', clearProps: 'all', scrollTrigger: { trigger: element, start: 'top 88%', once: true } });
        });
        gsap.utils.toArray('[data-reveal-group]').forEach(function (group) {
            gsap.from(group.children, { y: 34, autoAlpha: 0, duration: 0.6, stagger: 0.08, ease: 'power2.out', clearProps: 'all', scrollTrigger: { trigger: group, start: 'top 85%', once: true } });
        });
        gsap.from('.bar i', { scaleX: 0, transformOrigin: 'left center', duration: 1, stagger: 0.12, ease: 'power2.out', scrollTrigger: { trigger: '.weights', start: 'top 75%', once: true } });

        var counters = gsap.utils.toArray('[data-count]');
        var format = new Intl.NumberFormat('id-ID');
        counters.forEach(function (element) {
            var target = Number(element.dataset.count);
            var state = { value: 0 };
            element.textContent = '0';
            gsap.to(state, {
                value: target, duration: 1.5, ease: 'power1.out',
                onUpdate: function () { element.textContent = format.format(Math.round(state.value)); },
                scrollTrigger: { trigger: '.stats', start: 'top 85%', once: true }
            });
        });

        return function () {
            counters.forEach(function (element) { element.textContent = format.format(Number(element.dataset.count)); });
        };
    });

    window.addEventListener('load', refresh);
}());
