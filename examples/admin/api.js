// What both pages need: the address of the API, and one function that asks it.
// Set `base` to the path that you gave to the package's routes.
const base = '/admin/card-to-card';
const token = document.querySelector('meta[name="csrf-token"]').content;

const $ = id => document.getElementById(id);
const persian = text => String(text).replace(/\d/g, digit => '۰۱۲۳۴۵۶۷۸۹'[digit]);

/** Answers with the JSON of the API. With 422 it is what is wrong with a card: `field`, `taken`, and `message`. */
async function ask(method, path, body) {
    if (location.protocol === 'file:') return demo(method, path, body);
    const answer = await fetch(base + path, {
        method, body: body && JSON.stringify(body), cache: 'no-store',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
    });
    const said = await answer.json().catch(() => ({}));
    if (!answer.ok && !(answer.status === 422 && said.field)) throw new Error(answer.status);
    return said;
}

async function attempt(work) {
    $('error').textContent = '';
    try { await work(); } catch { $('error').textContent = 'انجام نشد. صفحه را تازه کنید و دوباره امتحان کنید.'; }
}

/** Makes an element. Text goes in as text, so a name can't bring HTML with it. */
function make(tag, className, ...children) {
    const element = document.createElement(tag);
    element.className = className;
    element.append(...children);
    return element;
}

function button(text, className, click) {
    const element = make('button', 'button ' + className, text);
    element.type = 'button';
    element.addEventListener('click', click);
    return element;
}

// Made-up answers, to see the pages by opening the file. Your copy doesn't need them.
const made = {
    cards: [
        { id: '1', number: '6037991234567893', holder: 'سارا احمدی', bank: 'ملی', account: '', sheba: '', phone: 'online' },
        { id: '2', number: '6104331234567890', holder: 'سارا احمدی', bank: 'ملت', account: '', sheba: '', phone: 'none' },
    ],
    phones: [{ id: 1, name: 'گوشی فروشگاه', cards: ['1'], last_seen_at: Date.now() / 1000 - 240, online: true }],
};
function demo(method, path, body) {
    const [, list, id] = path.split('/'), found = made[list].findIndex(one => String(one.id) === id);
    if (method === 'GET') return id ? { connected: false } : made;
    if (method === 'DELETE') made[list].splice(found, 1);
    if (method === 'PUT') Object.assign(made.cards[found], body, { number: made.cards[found].number });
    if (method !== 'POST') return { done: true };
    if (list === 'phones') return { phone: 2, qr: 'sample-qr.svg', url: '#', address: 'https://shop.example/card-to-card', code: 'K7M2P-9QXRT' };
    const card = { ...body, id: String(Date.now()), phone: 'none' };
    made.cards.push(card);
    return card;
}
