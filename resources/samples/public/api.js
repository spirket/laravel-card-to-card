// What the manager's pages need: the address of the API, and one function that asks it.
// Set `base` to the path that you gave to the package's routes.
const base = '/admin/card-to-card';

const $ = id => document.getElementById(id);
const persian = text => String(text).replace(/\d/g, digit => '۰۱۲۳۴۵۶۷۸۹'[digit]);

/** Laravel puts its CSRF token in this cookie. */
const token = () => decodeURIComponent(document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/)?.[1] ?? '');

/**
 * Answers with the JSON of the API. With 422 it is what is wrong with a card: `field`, `taken`, and `message`. With 409
 * somebody decided before.
 */
async function ask(method, path, body) {
    const answer = await fetch(base + path, {
        method, body: body && JSON.stringify(body), cache: 'no-store',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': token() },
    });
    const said = await answer.json().catch(() => ({}));
    if (!answer.ok && ![409, 422].includes(answer.status)) throw new Error(answer.status);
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
