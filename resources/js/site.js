import { Plant } from './plant.js';

// Phone menu.
const menuButton = document.querySelector('[data-menu]');
const menuPanel = document.getElementById('menu');

function setMenu(open) {
    menuPanel.hidden = !open;
    menuButton.setAttribute('aria-expanded', String(open));
}

if (menuButton && menuPanel) {
    menuButton.addEventListener('click', () => setMenu(menuPanel.hidden));
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !menuPanel.hidden) {
            setMenu(false);
            menuButton.focus();
        }
    });
    document.addEventListener('click', (event) => {
        if (!menuPanel.hidden && (event.target.closest('#menu a') || !event.target.closest('.nav'))) {
            setMenu(false);
        }
    });
}

// The answer to a sent form is far down the page and the browser returns to the top.
const answer = document.querySelector('[data-form-answer]');
if (answer) {
    answer.scrollIntoView({ block: 'center', behavior: 'instant' });
    answer.focus({ preventScroll: true });
}

// The plant and its tabs. `data-building` is the building's index in plant.js.
const canvas = document.getElementById('plant');
if (canvas) {
    const tabs = Array.from(document.querySelectorAll('.place-tab'));
    const building = (tab) => Number(tab.dataset.building);
    const plant = new Plant(canvas, building(tabs.find((tab) => tab.getAttribute('aria-selected') === 'true')));

    const choose = (tab) => {
        tabs.forEach((other) => {
            const active = other === tab;
            other.setAttribute('aria-selected', String(active));
            other.tabIndex = active ? 0 : -1;
            document.getElementById(other.getAttribute('aria-controls')).classList.toggle('is-active', active);
        });
        plant.i = building(tab);
    };

    tabs.forEach((tab, index) => {
        tab.addEventListener('click', () => choose(tab));
        tab.addEventListener('keydown', (event) => {
            const step = { ArrowRight: 1, ArrowLeft: -1 }[event.key];
            if (!step) return;
            event.preventDefault();
            const next = tabs[(index + step + tabs.length) % tabs.length];
            choose(next);
            next.focus();
        });
    });

    canvas.addEventListener('click', (event) => {
        const tab = tabs.find((other) => building(other) === plant.hit(event));
        if (tab) choose(tab);
    });
    canvas.addEventListener('pointermove', (event) => {
        if (event.pointerType !== 'mouse') return;
        plant.h = plant.hit(event);
        canvas.style.cursor = plant.h >= 0 ? 'pointer' : 'default';
    });
    canvas.addEventListener('pointerleave', () => { plant.h = -1; });
}

// Search and place filter on the scope page. The list itself is in the markup.
const search = document.getElementById('scope-search');
if (search) {
    const input = document.getElementById('q');
    const chips = Array.from(search.querySelectorAll('.chip'));
    const count = document.getElementById('scope-count');
    const empty = document.getElementById('scope-empty');
    const plain = (text) => text.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/ł/g, 'l');
    const areas = Array.from(document.querySelectorAll('.scope-area')).map((element) => ({
        element,
        title: plain(element.querySelector('h2').textContent),
        tests: Array.from(element.querySelectorAll('li')).map((item) => ({ item, text: plain(item.textContent) })),
    }));

    const filter = () => {
        const words = plain(input.value).split(/\s+/).filter(Boolean);
        const place = chips.find((chip) => chip.getAttribute('aria-pressed') === 'true').dataset.place;
        let total = 0;
        areas.forEach(({ element, title, tests }) => {
            let shown = 0;
            tests.forEach(({ item, text }) => {
                const match = (!place || element.dataset.place === place) && words.every((word) => (title + ' ' + text).includes(word));
                item.hidden = !match;
                shown += match;
            });
            element.hidden = shown === 0;
            total += shown;
        });
        count.textContent = 'Liczba testów: ' + total;
        empty.hidden = total > 0;
    };
    const press = (chip) => {
        chips.forEach((other) => other.setAttribute('aria-pressed', String(other === chip)));
        filter();
    };

    input.addEventListener('input', filter);
    chips.forEach((chip) => chip.addEventListener('click', () => press(chip)));
    document.getElementById('scope-reset').addEventListener('click', () => {
        input.value = '';
        press(chips[0]);
        input.focus();
    });
    search.hidden = false;
    filter(); // The browser may bring back a phrase typed before leaving the page.
}
