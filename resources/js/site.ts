// Sito pubblico: piccoli miglioramenti progressivi. Tutto funziona anche senza JavaScript
// (filtri come normale form GET, galleria come elenco di immagini).

function onReady(fn: () => void) {
    if (document.readyState !== 'loading') fn();
    else document.addEventListener('DOMContentLoaded', fn);
}

onReady(() => {
    // Menu mobile
    const navToggle = document.querySelector<HTMLButtonElement>('[data-nav-toggle]');
    const nav = document.getElementById('site-nav');
    navToggle?.addEventListener('click', () => {
        const open = navToggle.getAttribute('aria-expanded') === 'true';
        navToggle.setAttribute('aria-expanded', String(!open));
        nav?.classList.toggle('hidden', open);
    });

    // Filtri: URL pulito (niente parametri vuoti); su desktop si applicano a ogni modifica.
    const form = document.querySelector<HTMLFormElement>('form[data-filters]');
    if (form) {
        const desktop = window.matchMedia('(min-width: 1024px)');
        form.addEventListener('submit', () => {
            form.querySelectorAll<HTMLInputElement | HTMLSelectElement>('input, select').forEach((el) => {
                if (el.value === '' && el.name) el.disabled = true;
            });
            document.querySelectorAll<HTMLSelectElement>('select[form="filters"]').forEach((el) => {
                if (el.value === '' || el.value === 'recenti') el.disabled = true;
            });
        });
        form.querySelectorAll<HTMLSelectElement>('select').forEach((el) =>
            el.addEventListener('change', () => {
                if (el.name === 'marca' || el.name === 'tipo') {
                    const model = form.querySelector<HTMLSelectElement>('select[name="modello"]');
                    if (model) model.value = '';
                }
                if (el.name === 'tipo') {
                    const make = form.querySelector<HTMLSelectElement>('select[name="marca"]');
                    if (make) make.value = '';
                }
                if (desktop.matches || el.name === 'marca' || el.name === 'tipo') form.requestSubmit();
            }),
        );
        form.querySelectorAll<HTMLInputElement>('input[type="radio"]').forEach((el) =>
            el.addEventListener('change', () => {
                const make = form.querySelector<HTMLSelectElement>('select[name="marca"]');
                const model = form.querySelector<HTMLSelectElement>('select[name="modello"]');
                if (make) make.value = '';
                if (model) model.value = '';
                form.requestSubmit();
            }),
        );
        form.querySelectorAll<HTMLInputElement>('input[type="number"]').forEach((el) =>
            el.addEventListener('change', () => {
                if (desktop.matches) form.requestSubmit();
            }),
        );
        document.querySelectorAll<HTMLSelectElement>('select[form="filters"]').forEach((el) => el.addEventListener('change', () => form.requestSubmit()));

        // Pannello filtri su mobile
        const panel = document.getElementById('filters-panel');
        const openBtn = document.querySelector<HTMLButtonElement>('[data-filters-open]');
        const closeBtns = document.querySelectorAll<HTMLButtonElement>('[data-filters-close]');
        const setOpen = (open: boolean) => {
            panel?.classList.toggle('max-lg:hidden', !open);
            openBtn?.setAttribute('aria-expanded', String(open));
            if (open) {
                document.documentElement.setAttribute('data-drawer-open', '');
                panel?.querySelector<HTMLElement>('h2, button')?.focus();
            } else {
                document.documentElement.removeAttribute('data-drawer-open');
                openBtn?.focus();
            }
        };
        openBtn?.addEventListener('click', () => setOpen(true));
        closeBtns.forEach((b) => b.addEventListener('click', () => setOpen(false)));
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && openBtn?.getAttribute('aria-expanded') === 'true') setOpen(false);
        });
    }

    // Galleria
    const gallery = document.querySelector<HTMLElement>('[data-gallery]');
    if (gallery) {
        const main = gallery.querySelector<HTMLImageElement>('[data-gallery-main]');
        const thumbs = Array.from(gallery.querySelectorAll<HTMLButtonElement>('[data-gallery-thumb]'));
        const counter = gallery.querySelector<HTMLElement>('[data-gallery-counter]');
        let index = 0;
        const show = (i: number) => {
            if (!main || thumbs.length === 0) return;
            index = (i + thumbs.length) % thumbs.length;
            const t = thumbs[index];
            main.src = t.dataset.large ?? main.src;
            main.alt = t.dataset.alt ?? main.alt;
            thumbs.forEach((b, j) => b.setAttribute('aria-current', String(j === index)));
            if (counter) counter.textContent = `${index + 1} / ${thumbs.length}`;
            t.scrollIntoView({ block: 'nearest', inline: 'nearest' });
        };
        thumbs.forEach((b, i) => b.addEventListener('click', () => show(i)));
        gallery.querySelector('[data-gallery-prev]')?.addEventListener('click', () => show(index - 1));
        gallery.querySelector('[data-gallery-next]')?.addEventListener('click', () => show(index + 1));
        gallery.addEventListener('keydown', (e) => {
            if (e.key === 'ArrowLeft') show(index - 1);
            if (e.key === 'ArrowRight') show(index + 1);
        });
        let startX: number | null = null;
        main?.addEventListener('touchstart', (e) => (startX = e.touches[0].clientX), { passive: true });
        main?.addEventListener('touchend', (e) => {
            if (startX === null) return;
            const dx = e.changedTouches[0].clientX - startX;
            if (Math.abs(dx) > 40) show(index + (dx < 0 ? 1 : -1));
            startX = null;
        });
    }

    // Scheda veicolo › Contattaci: schede «Richiedi informazioni» / «Fissa un appuntamento».
    // Senza JavaScript i due moduli restano uno sotto l'altro.
    const contact = document.querySelector<HTMLElement>('[data-contact]');
    const tabs = contact?.querySelector<HTMLElement>('[data-contact-tabs]');
    if (contact && tabs) {
        const panels = Array.from(contact.querySelectorAll<HTMLElement>('[data-panel]'));
        const buttons = Array.from(tabs.querySelectorAll<HTMLButtonElement>('[data-tab]'));
        tabs.classList.remove('hidden');
        tabs.classList.add('flex');
        contact.querySelectorAll<HTMLElement>('[data-panel-title]').forEach((t) => t.classList.add('sr-only'));
        const select = (name: string) => {
            buttons.forEach((b) => b.setAttribute('aria-selected', String(b.dataset.tab === name)));
            panels.forEach((p) => {
                p.hidden = p.dataset.panel !== name;
                p.classList.replace('mt-8', 'mt-5');
            });
        };
        const fromHash = () => (location.hash === '#appuntamento' ? 'appointment' : location.hash === '#richiesta' ? 'info' : null);
        select(fromHash() ?? contact.dataset.active ?? 'info');
        buttons.forEach((b) => b.addEventListener('click', () => select(b.dataset.tab ?? 'info')));
        document.querySelectorAll<HTMLAnchorElement>('[data-contact-tab]').forEach((a) =>
            a.addEventListener('click', () => select(a.dataset.contactTab ?? 'info')),
        );
        window.addEventListener('hashchange', () => {
            const t = fromHash();
            if (t) select(t);
        });
    }

    // Appuntamento: prima il giorno, poi gli orari di quel giorno.
    const booking = document.querySelector<HTMLFormElement>('form[data-booking]');
    if (booking) {
        const days = booking.querySelector<HTMLElement>('[data-booking-days]');
        const dayButtons = Array.from(booking.querySelectorAll<HTMLButtonElement>('[data-day]'));
        const groups = Array.from(booking.querySelectorAll<HTMLElement>('[data-day-times]'));
        const summary = booking.querySelector<HTMLElement>('[data-booking-summary]');
        days?.classList.remove('hidden');
        days?.classList.add('flex');
        booking.querySelectorAll<HTMLElement>('[data-day-title]').forEach((t) => t.classList.add('sr-only'));
        const showDay = (date: string) => {
            dayButtons.forEach((b) => b.setAttribute('aria-selected', String(b.dataset.day === date)));
            groups.forEach((g) => (g.hidden = g.dataset.dayTimes !== date));
        };
        showDay(groups.find((g) => g.dataset.initial === 'true')?.dataset.dayTimes ?? dayButtons[0]?.dataset.day ?? '');
        dayButtons.forEach((b) => b.addEventListener('click', () => showDay(b.dataset.day ?? '')));
        booking.querySelectorAll<HTMLInputElement>('input[name="slot"]').forEach((r) =>
            r.addEventListener('change', () => {
                if (summary && r.checked) summary.textContent = `Hai scelto: ${r.dataset.label}`;
            }),
        );
        booking.addEventListener('submit', (e) => {
            if (!booking.querySelector('input[name="slot"]:checked')) {
                e.preventDefault();
                e.stopImmediatePropagation();
                if (summary) {
                    summary.textContent = 'Scegli prima giorno e orario.';
                    summary.classList.add('text-red-700');
                    summary.scrollIntoView({ block: 'center', behavior: 'smooth' });
                }
            }
        });
    }

    // Invio richiesta: un solo clic
    document.querySelectorAll<HTMLFormElement>('form[data-once]').forEach((f) =>
        f.addEventListener('submit', () => {
            f.querySelectorAll<HTMLButtonElement>('button[type="submit"]').forEach((b) => {
                b.disabled = true;
                b.textContent = 'Invio in corso…';
            });
        }),
    );
});
