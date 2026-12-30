// The course: programme, lessons, chapter questions and the exam.
// Every page works as plain text without this file, except the graded parts.

const post = async (url, payload) => {
    const response = await fetch(url, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
        },
        body: JSON.stringify(payload),
    });
    if (!response.ok) throw new Error(String(response.status));
    return response.json();
};

const element = (tag, className, text) => {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text) node.textContent = text;
    return node;
};

// Lessons already opened, kept in this browser only.
const READ_KEY = 'pensec_course_progress';
let read = [];
try {
    const stored = JSON.parse(localStorage.getItem(READ_KEY));
    if (Array.isArray(stored)) read = stored;
} catch (error) {
    // Storage refused or damaged: the ticks start from nothing.
}

const open = document.querySelector('[data-lesson-open]')?.dataset.lessonOpen;
if (open && !read.includes(open)) {
    read.push(open);
    try {
        localStorage.setItem(READ_KEY, JSON.stringify(read));
    } catch (error) {
        // Not kept, nothing else depends on it.
    }
}
document.querySelectorAll('[data-lesson]').forEach((link) => {
    if (!read.includes(link.dataset.lesson)) return;
    link.classList.add('is-read');
    link.append(element('span', 'sr-only', ' (otwarta)'));
});

// On a phone the list of lessons would push the lesson itself off the screen.
const lessonList = document.querySelector('[data-lesson-list]');
if (lessonList && window.matchMedia('(max-width: 980px)').matches) lessonList.open = false;

// Commands: a copy button, and one form that fills their placeholders in.
// [PASS] is left out on purpose, so that nobody types a password into a web page.
const FIELDS = {
    INTERFACE: ['Interfejs', 'eth0'],
    TARGET: ['Adres celu', '192.168.10.25'],
    IP: ['Adres hosta', '192.168.10.25'],
    NETWORK: ['Zakres sieci', '192.168.10.0/24'],
    LOCAL_IP: ['Własny adres', '192.168.10.50'],
    DC_IP: ['Kontroler domeny', '192.168.10.10'],
    PORTS: ['Porty', '80,443'],
    VLAN_ID: ['Numer VLAN', '20'],
    VLAN_INTERFACE: ['Interfejs VLAN', 'eth0.20'],
    SECONDS: ['Czas w sekundach', '60'],
    NAME: ['Nazwa domenowa', 'serwer.firma.local'],
    URL: ['Adres strony', 'http://192.168.10.25/'],
    SERVICE: ['Usługa', 'ssh'],
    SHARE: ['Udział', 'dokumenty'],
    MOUNT: ['Punkt montowania', '/mnt/udzial'],
    USER: ['Użytkownik', 'audyt'],
    USERS: ['Plik z nazwami kont', 'konta.txt'],
    CREDS_FILE: ['Plik z parami haseł', 'domyslne.txt'],
    ARGS_FILE: ['Plik z argumentami', 'argumenty.txt'],
    DB: ['Baza', 'sprzedaz'],
    TABLE: ['Tabela', 'klienci'],
};
const VALUES_KEY = 'pensec.course.values';
const SLOT = /(\[[A-Z][A-Z_]*\])/;

const lesson = document.querySelector('[data-lesson-text]');
if (lesson) {
    const commands = [];

    lesson.querySelectorAll('pre').forEach((pre) => {
        const code = pre.querySelector('code');
        if (!code || !code.classList.contains('language-bash')) {
            pre.classList.add('output');
            return;
        }

        const box = element('div', 'command');
        const button = element('button', '', 'Kopiuj');
        button.type = 'button';
        let reset;
        button.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(code.textContent.trimEnd());
                button.textContent = 'Skopiowano';
            } catch (error) {
                button.textContent = 'Zaznacz ręcznie';
            }
            clearTimeout(reset);
            reset = setTimeout(() => { button.textContent = 'Kopiuj'; }, 2000);
        });
        pre.replaceWith(box);
        box.append(button, pre);
        commands.push({ box, code, parts: code.textContent.split(SLOT) });
    });

    const names = [...new Set(commands.flatMap(({ parts }) => parts.map((part) => part.slice(1, -1))))].filter((name) => name in FIELDS);
    if (names.length) {
        let values = {};
        try {
            values = JSON.parse(sessionStorage.getItem(VALUES_KEY)) ?? {};
        } catch (error) {
            // Nothing remembered from the previous lesson.
        }

        const fill = () => commands.forEach(({ code, parts }) => {
            code.replaceChildren(...parts.map((part) => {
                if (!SLOT.test(part)) return part;
                const value = values[part.slice(1, -1)];
                return element('span', value ? 'slot is-filled' : 'slot', value || part);
            }));
        });

        const form = element('div', 'values glass');
        form.setAttribute('role', 'group');
        form.setAttribute('aria-labelledby', 'values-title');
        const title = element('h2', '', 'Dane do poleceń');
        title.id = 'values-title';
        const grid = element('div', 'values-grid');
        names.forEach((name) => {
            const id = 'value-' + name.toLowerCase();
            const field = element('div');
            const label = element('label', '', FIELDS[name][0]);
            label.htmlFor = id;
            const input = element('input', 'field');
            Object.assign(input, { id, type: 'text', autocomplete: 'off', spellcheck: false, placeholder: FIELDS[name][1], value: values[name] ?? '' });
            input.addEventListener('input', () => {
                values[name] = input.value.trim();
                fill();
                try {
                    sessionStorage.setItem(VALUES_KEY, JSON.stringify(values));
                } catch (error) {
                    // The commands on this page are filled in all the same.
                }
            });
            field.append(label, input);
            grid.append(field);
        });
        form.append(title, element('p', '', 'Wpisane wartości trafiają do wszystkich poleceń w lekcji i nie opuszczają przeglądarki.'), grid);
        commands.find(({ parts }) => parts.some((part) => names.includes(part.slice(1, -1)))).box.before(form);
        fill();
    }
}

// Questions at the end of a chapter.
const checkpoint = document.getElementById('checkpoint');
if (checkpoint) {
    const result = checkpoint.querySelector('.result');
    const button = checkpoint.querySelector('[type="submit"]');
    const questions = Array.from(checkpoint.querySelectorAll('.question'));
    const judge = (question, correct) => {
        const verdict = question.querySelector('.verdict');
        verdict.hidden = correct === null;
        verdict.textContent = correct ? 'Odpowiedź prawidłowa' : 'Odpowiedź nieprawidłowa';
        question.classList.toggle('is-right', correct === true);
        question.classList.toggle('is-wrong', correct === false);
    };

    questions.forEach((question) => question.addEventListener('change', () => {
        judge(question, null);
        result.textContent = '';
    }));
    checkpoint.addEventListener('submit', async (event) => {
        event.preventDefault();
        button.disabled = true;
        try {
            const answers = questions.map((question) => Number(question.querySelector('input:checked').value));
            const data = await post(checkpoint.dataset.url, { answers });
            questions.forEach((question, index) => judge(question, data.results[index]));
            result.textContent = `Wynik: ${data.score}% (${data.correct} z ${data.total})`;
        } catch (error) {
            result.textContent = 'Nie udało się ocenić odpowiedzi. Po odświeżeniu strony można spróbować ponownie.';
        } finally {
            button.disabled = false;
        }
    });
}

// The exam. The page holds no correct answers; the server grades every submission,
// also the second one that carries the name for the certificate.
const exam = document.getElementById('exam');
if (exam) {
    const $ = (id) => document.getElementById('exam-' + id);
    const steps = JSON.parse($('steps').textContent);
    const answers = [];
    const url = exam.dataset.url;

    const show = (focus) => {
        const step = steps[answers.length];
        $('count').textContent = `Krok ${answers.length + 1} z ${steps.length}`;
        $('progress').value = answers.length;
        $('prompt').textContent = step.prompt;
        $('context').hidden = !step.context;
        $('context').textContent = step.context ?? '';
        $('options').replaceChildren(...step.options.map((text, index) => {
            const label = element('label', 'option');
            const input = element('input');
            Object.assign(input, { type: 'radio', name: 'answer', value: index });
            label.append(input, element('span', '', text));
            return label;
        }));
        $('next').disabled = true;
        $('next').textContent = answers.length === steps.length - 1 ? 'Zakończ egzamin' : 'Potwierdź odpowiedź';
        if (focus) $('prompt').focus({ preventScroll: true });
        if (focus && exam.getBoundingClientRect().top < 0) exam.scrollIntoView();
    };

    $('options').addEventListener('change', () => { $('next').disabled = false; });
    $('step').addEventListener('submit', async (event) => {
        event.preventDefault();
        const chosen = Number($('options').querySelector('input:checked').value);
        if (answers.length < steps.length - 1) {
            answers.push(chosen);
            show(true);
            return;
        }

        // The last answer joins the list only once graded, so a failed request can be repeated.
        $('next').disabled = true;
        $('status').textContent = 'Ocenianie';
        try {
            const result = await post(url, { answers: [...answers, chosen] });
            answers.push(chosen);
            $('step').hidden = true;
            $('result').hidden = false;
            $('score').textContent = `Wynik: ${result.score}%`;
            $(result.passed ? 'passed' : 'failed').hidden = false;
            $('score').focus();
        } catch (error) {
            $('status').textContent = 'Nie udało się ocenić testu. Odpowiedzi są zachowane, można spróbować ponownie.';
            $('next').disabled = false;
        }
    });

    $('certificate').addEventListener('submit', async (event) => {
        event.preventDefault();
        const button = event.target.querySelector('button');
        const status = event.target.querySelector('.result');
        const name = document.getElementById('student-name').value.trim();
        if (!name) {
            status.textContent = 'Certyfikat wymaga imienia i nazwiska.';
            return;
        }
        button.disabled = true;
        status.textContent = 'Wystawianie certyfikatu';
        try {
            const result = await post(url, { answers, name });
            window.location.href = result.certificate_url;
        } catch (error) {
            status.textContent = 'Nie udało się wystawić certyfikatu. Można spróbować ponownie.';
            button.disabled = false;
        }
    });

    $('step').hidden = false;
    show(false);
}
