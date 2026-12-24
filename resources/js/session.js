// Session continuity for signed-in pages.
//
// 1. Activity heartbeat. The server extends the session on every request, but a member can
//    work for a long time without one: typing a long text into a field that is only sent on
//    "save", or reading a questionnaire page. After real keyboard, pointer or scroll activity
//    the page pings the server at most every few minutes. An idle tab sends nothing, so the
//    inactivity timeout (SESSION_LIFETIME) still applies.
// 2. Graceful expiry. If a Livewire request or a ping finds the session gone (HTTP 419/401),
//    what the member typed is kept in this tab's sessionStorage and the page reloads: signed
//    out, the server sends them to the login page with a Persian message and brings them back
//    here afterwards, where the text is put back into the form.

const meta = (name) => document.querySelector(`meta[name="${name}"]`)?.getAttribute('content') ?? null;

const DRAFT_KEY = 'zaryab:draft';
const RELOAD_KEY = 'zaryab:expired-reload';
const DRAFT_MAX_AGE = 6 * 60 * 60 * 1000;
// Never kept, even in this tab: secrets, one-time codes, identity and payment numbers.
const SENSITIVE = /pass|code|otp|token|secret|national|card|iban|sheba/i;
const TEXT_TYPES = ['', 'text', 'textarea', 'select-one', 'number', 'email', 'tel', 'url', 'search', 'date'];

const lifetimeMinutes = Number(meta('session-lifetime') || 0);
const pingUrl = meta('session-ping');
const owner = meta('session-owner');
const here = () => location.pathname + location.search;

const modelOf = (el) => {
    for (const name of el.getAttributeNames()) {
        if (name.startsWith('wire:model')) return el.getAttribute(name);
    }
    return null;
};

const draftFields = () =>
    [...document.querySelectorAll('input, textarea, select')].filter((el) => {
        const model = modelOf(el);
        return (
            model &&
            TEXT_TYPES.includes((el.type || '').toLowerCase()) &&
            !SENSITIVE.test(model) &&
            !SENSITIVE.test(el.name || '') &&
            el.autocomplete !== 'one-time-code' &&
            !el.closest('[data-no-draft]')
        );
    });

function saveDraft() {
    if (!owner) return;
    const fields = draftFields()
        .filter((el) => el.value !== '')
        .map((el) => ({ model: modelOf(el), value: el.value }));
    if (fields.length === 0) return;
    try {
        sessionStorage.setItem(DRAFT_KEY, JSON.stringify({ path: here(), owner, at: Date.now(), fields }));
    } catch {
        // Storage full or disabled: nothing more we can do without sending data anywhere.
    }
}

function notice(text) {
    const box = document.createElement('div');
    box.setAttribute('role', 'status');
    box.dataset.draftRestored = '';
    box.className =
        'fixed inset-x-4 top-20 z-[60] mx-auto flex max-w-lg items-start gap-3 rounded-xl border border-gold-200 bg-gold-50 px-4 py-3 text-sm leading-7 text-gold-900 shadow-lg';
    const p = document.createElement('p');
    p.className = 'flex-1';
    p.textContent = text;
    const close = document.createElement('button');
    close.type = 'button';
    close.className = 'font-semibold text-gold-800 hover:underline';
    close.textContent = 'باشه';
    close.addEventListener('click', () => box.remove());
    box.append(p, close);
    document.body.append(box);
}

function restoreDraft() {
    let draft;
    try {
        draft = JSON.parse(sessionStorage.getItem(DRAFT_KEY) || 'null');
    } catch {
        draft = null;
    }
    if (!draft || !owner) return; // keep it while the member is on the login page
    if (draft.owner !== owner || Date.now() - draft.at > DRAFT_MAX_AGE) {
        sessionStorage.removeItem(DRAFT_KEY);
        return;
    }
    if (draft.path !== here()) return;
    sessionStorage.removeItem(DRAFT_KEY);

    const fields = draftFields();
    let restored = 0;
    for (const { model, value } of draft.fields) {
        const el = fields.find((f) => modelOf(f) === model);
        if (!el || el.value === value) continue;
        el.value = value;
        ['input', 'change'].forEach((type) => el.dispatchEvent(new Event(type, { bubbles: true })));
        restored++;
    }
    if (restored > 0) {
        notice('متنی که پیش از پایان نشست وارد کرده بودید دوباره در فرم قرار گرفت. لطفاً آن را بررسی و ذخیره کنید.');
    }
}

let expiring = false;
function sessionEnded() {
    if (expiring) return true;
    // A second expiry right after a reload means something else is wrong (for example cookies
    // are blocked): let Livewire show its own message instead of reloading in a loop.
    const last = Number(sessionStorage.getItem(RELOAD_KEY) || 0);
    if (Date.now() - last < 15000) return false;
    expiring = true;
    saveDraft();
    sessionStorage.setItem(RELOAD_KEY, String(Date.now()));
    location.reload();
    return true;
}

let lastContact = Date.now();
let lastActivity = 0;

async function ping() {
    lastContact = Date.now();
    try {
        const response = await fetch(pingUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': meta('csrf-token') ?? '',
            },
        });
        if (response.status === 401 || response.status === 419) sessionEnded();
    } catch {
        // Offline for a moment: the next activity tries again.
    }
}

if (lifetimeMinutes > 0 && pingUrl) {
    // Ping at most every 5 minutes, and well inside short lifetimes.
    const every = Math.min(5, Math.max(1, lifetimeMinutes / 4)) * 60 * 1000;
    const mark = () => {
        lastActivity = Date.now();
    };
    ['keydown', 'input', 'pointerdown', 'wheel', 'touchstart', 'scroll'].forEach((type) =>
        window.addEventListener(type, mark, { passive: true, capture: true }),
    );
    setInterval(() => {
        if (lastActivity > lastContact && Date.now() - lastContact >= every) ping();
    }, 30 * 1000);
}

const boot = () => {
    window.Livewire.hook('request', ({ succeed, fail }) => {
        succeed(() => {
            lastContact = Date.now();
        });
        fail(({ status, preventDefault }) => {
            if ((status === 419 || status === 401) && sessionEnded()) preventDefault();
        });
    });
};
if (window.Livewire) boot();
else document.addEventListener('livewire:init', boot);

document.addEventListener('livewire:initialized', restoreDraft);
