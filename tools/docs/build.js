// Writes the pages of docs/ from README.md and README.fa.md, so the guide is written once. Each "##" heading is a page.
// Code blocks for Go, Rust, and PHP that follow each other become one block, and the reader chooses the language.
const fs = require("fs");
const path = require("path");
const hljs = require("highlight.js");
const { marked } = require("marked");

const docs = path.join(__dirname, "../../docs");
const name = "laravel-card-to-card";
const repo = path.join(__dirname, "../..");
const site = `https://spirket.github.io/${name}/`;
const person = "https://github.com/m-negahi";
const repository = `https://github.com/spirket/${name}`;

// A browser keeps style.css and site.js for a while. Their address changes with them, so a new page never gets an old one.
const version = require("crypto")
  .createHash("sha1")
  .update(["style.css", "site.js"].map((file) => fs.readFileSync(path.join(docs, file))).join(""))
  .digest("hex")
  .slice(0, 8);

// This release always has the newest app, and both guides link to it.
const download = `${repository}/releases/download/app/card-to-card.apk`;

// The pages, in the order of the "##" headings of both guides, without "License".
const order = ["install", "app", "connect", "iphone", "panel", "pay", "decide", "match", "daily", "settings", "safety", "upgrade", "notes"];
// The parts of a page that "On this page" lists, in the order of its "###" headings.
const parts = {
  install: ["tables", "routes", "cards", "account"],
  iphone: ["automation", "iphone-sms", "iphone-differences"],
  panel: ["api", "samples", "own-page"],
  pay: ["page", "deliver"],
  decide: ["facts", "audit"],
  settings: ["fixed", "list", "columns", "prune"],
  upgrade: ["to-eight", "to-seven", "to-six"],
};
const guides = { en: "README.md", fa: "README.fa.md" };
const commands = { go: "go get github.com/spirket/laravel-card-to-card", rust: "cargo add laravel-pardakht laravel-card-to-card", php: "composer require spirket/laravel-card-to-card" };

const languages = {
  en: {
    dir: "ltr",
    url: site,
    other: { lang: "fa", label: "فارسی" },
    title: "Laravel Card to Card — Match bank deposits to orders",
    description:
      "Accept card-to-card transfers in Laravel. Match deposit notifications from the shop’s Android phone or iPhone to pending orders with Laravel Pardakht.",
    titles: {
      install: "Install Laravel Card to Card in PHP, Go, or Rust",
      app: "Install the Android app",
      connect: "Connect an Android phone to your site",
      iphone: "Connect an iPhone without an app",
      panel: "Manage cards and phones in your admin panel",
      pay: "Take a card to card payment in Laravel",
      decide: "Confirm deposits in your own application",
      match: "How a deposit is matched to its order",
      daily: "Daily use of the Android app",
      settings: "Configure Laravel Card to Card",
      safety: "Security of the payments and the phones",
      upgrade: "Upgrade Laravel Card to Card",
      notes: "Roadmap and contributing",
    },
    summaries: {
      install: "Add the gateway, the tables, and the routes to your application, and add your first card with a seeder.",
      app: "Download the app on the phone that gets the bank's SMS, and set its lock pattern.",
      connect: "Scan a QR code with the app, and choose the bank's SMS of each card.",
      iphone: "Use an automation in Shortcuts to send the bank's SMS to your site.",
      panel: "Manage the cards, the phones, and the deposits with functions or a JSON API, with sample pages.",
      pay: "Start and verify a payment as with any other gateway, show it on your own page, and deliver the order once.",
      decide: "Let the phone only report deposits, and confirm them in your own panel, with your access control and an audit log.",
      match: "What identifies the payment of a deposit, and which deposits wait for a person.",
      daily: "What the app shows each day, and what to do with a deposit that it can't match.",
      settings: "Every setting, how your application provides it, and the tables of the package.",
      safety: "What leaves the phone, what the site stores, and what to do about a forged SMS or a lost phone.",
      upgrade: "Review Laravel Card to Card migrations, phone setup and configuration changes before updating your store.",
      notes: "The planned features, what is open source, and how to contribute.",
    },
    groups: {
      "Get started": ["install", "app", "connect", "iphone"],
      Payments: ["pay", "decide", "match", "panel"],
      Reference: ["daily", "settings", "safety", "upgrade", "notes"],
    },
    headline: "Card to card payments, confirmed automatically",
    lead: "The bank texts you about each deposit. An app on your Android phone reads that SMS and tells your shop, so the order goes on without you.",
    get: "Download the app",
    needs: "For Android 8 or later. An iPhone needs no app",
    start: "Install in Laravel",
    sim: {
      title: "Try a payment",
      about: "The order is 2,500,000 rials. The customer opened this page at 12:30.",
      ask: "What happens?",
      pay: "Pay exactly this amount",
      unit: "rials",
      equal: "equal to 250,137 tomans",
      keep: "The last digits identify the payment.",
      card: "To Sara Ahmadi, Bank Melli",
      sms: "The SMS on the shop's phone",
      cases: {
        exact: ["Pays exactly", "Confirmed automatically", "The amount belongs to this order alone."],
        round: ["Rounds it", "Waits for you", "No order has this amount. You pick the order in the app."],
        late: ["SMS is late", "Confirmed automatically", "The customer's 10 minutes are over, but the amount stays theirs for 15."],
        offline: ["Phone was offline", "Confirmed automatically", "The site hears of it at 14:10. The time of the SMS decides."],
        forged: ["SMS is forged", "Waits for you", "The balance doesn't match the previous SMS."],
      },
      more: "How a deposit is matched",
    },
    ways: {
      title: "Ready in three steps",
      steps: [
        ["install", "Add the package", "It is a gateway for laravel-pardakht. Your cards are in the database.", "pay-page", "The sample payment page"],
        ["app", "Install the app", "Download it on the phone that gets the bank's SMS, and scan the QR code of your site.", "connect-page", "The page with the QR code"],
        ["connect", "Choose one SMS", "Choose a deposit SMS of your bank. The app reads the next ones automatically.", "app-reading", "The app shows the amount that it read"],
      ],
    },
    app: "The app",
    phones: {
      title: "The app in your pocket",
      lead: "It opens with a pattern, a fingerprint, or a face. Its screens are in Persian.",
      list: [
        ["home", "What needs you is first, then the payments that wait."],
        ["deposit", "A deposit without an order: pick the order that it is for."],
        ["unread", "A new kind of SMS: tap the amount, and the app learns it."],
        ["health", "Each shop shows what stops its confirmation, and how to put it right."],
      ],
    },
    add: "The same code as any other gateway",
    addLead: "Only the name of the gateway is new. The order comes back to you as from Zarinpal or a bank.",
    second: "Taking a payment",
    language: "Code in",
    does: "Features",
    features: [
      ["match", "No server in between", "The money goes straight to your card. No other server and no fee of ours."],
      ["pay", "Several cards", "The customer picks one, and copies its number and the amount with a tap."],
      ["connect", "Several shops", "One phone serves them all, also when they share a card."],
      ["safety", "Your SMS stay yours", "Only what the SMS says of a deposit goes to your site."],
      ["panel", "Your own panel", "Cards, phones, and deposits, with a JSON API or a line of code."],
      ["daily", "You decide", "Confirm automatically, by hand in the app, or in your own panel."],
    ],
    index: "Documentation",
    guide: "Guide",
    source: "GitHub",
    menuOfPackages: "Packages",
    packages: "All packages",
    family: "A Spirket package",
    brand: "Spirket",
    spirket: "https://spirket.github.io/",
    made: "Made by",
    author: "Morteza Negahi",
    skip: "Skip to content",
    search: "Search",
    searchFor: "Search the guide",
    nothing: "Nothing found.",
    theme: "Switch between light and dark",
    menu: "Menu",
    copy: "Copy",
    copied: "Copied",
    markdown: "Copy as Markdown",
    onPage: "On this page",
    edit: "Edit this page",
    problem: "Report a problem",
    changes: "Changelog",
    note: "Note",
    warning: "Warning",
    previousPage: "Previous",
    nextPage: "Next",
  },
  fa: {
    dir: "rtl",
    url: `${site}fa/`,
    other: { lang: "en", label: "English" },
    title: "تأیید خودکار پرداخت کارت‌به‌کارت در لاراول | Laravel Card to Card",
    description:
      "پیامک واریز بانک روی گوشی اندروید یا آیفون فروشنده را به سفارش فروشگاه وصل کنید و پرداخت کارت‌به‌کارت را در Laravel Pardakht تأیید کنید.",
    titles: {
      install: "نصب Laravel Card to Card در PHP، Go یا Rust",
      app: "نصب برنامه‌ی اندروید",
      connect: "اتصال گوشی اندروید به سایت",
      iphone: "اتصال آیفون بدون برنامه",
      panel: "مدیریت کارت‌ها و گوشی‌ها در پنل مدیریت",
      pay: "دریافت پرداخت کارت به کارت در لاراول",
      decide: "تایید واریز در برنامه‌ی خودتان",
      match: "روش تشخیص سفارش هر واریز",
      daily: "کار روزانه با برنامه‌ی اندروید",
      settings: "تنظیمات Laravel Card to Card",
      safety: "امنیت پرداخت‌ها و گوشی‌ها",
      upgrade: "به‌روزرسانی Laravel Card to Card",
      notes: "برنامه‌های آینده و مشارکت",
    },
    summaries: {
      install: "درگاه، جدول‌ها و مسیرها را به برنامه‌ی خود اضافه کنید و کارت اول را با یک seeder ثبت کنید.",
      app: "برنامه را روی گوشی‌ای که پیامک بانک به آن می‌آید دانلود کنید و الگوی قفل آن را تعیین کنید.",
      connect: "کد QR را با برنامه اسکن کنید و پیامک بانک هر کارت را انتخاب کنید.",
      iphone: "با یک اتوماسیون در Shortcuts پیامک بانک را به سایت خود بفرستید.",
      panel: "کارت‌ها، گوشی‌ها و واریزها را با چند تابع یا یک API مدیریت کنید، همراه با صفحه‌های نمونه.",
      pay: "پرداخت را مانند هر درگاه دیگر شروع و تایید کنید، در صفحه‌ی خودتان نشان دهید و سفارش را یک بار تحویل دهید.",
      decide: "گوشی فقط واریزها را گزارش می‌کند و تایید در پنل شما، با دسترسی‌های خودتان و ثبت هر تصمیم، انجام می‌شود.",
      match: "چه چیزی پرداخت هر واریز را مشخص می‌کند و کدام واریزها منتظر تصمیم شما می‌مانند.",
      daily: "برنامه هر روز چه چیزی نشان می‌دهد و با واریزی که سفارش آن پیدا نشده چه باید کرد.",
      settings: "همه‌ی گزینه‌ها، روش خواندن آن‌ها از برنامه‌ی شما و جدول‌های پکیج.",
      safety: "چه اطلاعاتی از گوشی خارج می‌شود، سایت چه چیزی را ذخیره می‌کند و با پیامک جعلی یا گوشی گم‌شده چه باید کرد.",
      upgrade: "قبل از به‌روزرسانی Laravel Card to Card، تغییرات مایگریشن‌ها، تنظیمات گوشی و پیکربندی فروشگاه را بررسی کنید.",
      notes: "امکانات آینده، بخش‌های متن‌باز و روش مشارکت.",
    },
    groups: {
      شروع: ["install", "app", "connect", "iphone"],
      پرداخت‌ها: ["pay", "decide", "match", "panel"],
      مرجع: ["daily", "settings", "safety", "upgrade", "notes"],
    },
    headline: "پرداخت کارت به کارت با تایید خودکار",
    lead: "بانک برای هر واریز به شما پیامک می‌دهد. برنامه‌ای روی گوشی اندروید شما همان پیامک را می‌خواند و واریز را به سایت گزارش می‌کند تا سفارش بدون دخالت شما ادامه پیدا کند.",
    get: "دانلود برنامه",
    needs: "برای اندروید ۸ به بالا. آیفون برنامه نمی‌خواهد",
    start: "نصب در لاراول",
    sim: {
      title: "یک پرداخت را امتحان کنید",
      about: "مبلغ سفارش ۲٬۵۰۰٬۰۰۰ ریال است. مشتری ساعت ۱۲:۳۰ این صفحه را باز کرده است.",
      ask: "چه اتفاقی می‌افتد؟",
      pay: "دقیقاً این مبلغ را کارت به کارت کنید",
      unit: "ریال",
      equal: "برابر با ۲۵۰٬۱۳۷ تومان",
      keep: "رقم‌های آخر، پرداخت شما را مشخص می‌کنند.",
      card: "به کارت سارا احمدی، بانک ملی",
      sms: "پیامک روی گوشی فروشگاه",
      cases: {
        exact: ["دقیق واریز می‌کند", "خودکار تایید شد", "این مبلغ فقط برای همین سفارش است."],
        round: ["مبلغ را گرد می‌کند", "منتظر شماست", "هیچ سفارشی این مبلغ را ندارد. سفارش آن را در برنامه انتخاب می‌کنید."],
        late: ["پیامک دیر می‌رسد", "خودکار تایید شد", "۱۰ دقیقه‌ی مشتری تمام شده است، ولی این مبلغ تا ۱۵ دقیقه برای او می‌ماند."],
        offline: ["گوشی آفلاین بوده است", "خودکار تایید شد", "گزارش ساعت ۱۴:۱۰ به سایت می‌رسد. زمان پیامک ملاک است."],
        forged: ["پیامک جعلی است", "منتظر شماست", "موجودی با پیامک قبلی سازگار نیست."],
      },
      more: "روش تشخیص واریز",
    },
    ways: {
      title: "در سه قدم آماده است",
      steps: [
        ["install", "پکیج را اضافه کنید", "یک درگاه برای laravel-pardakht است. کارت‌ها در دیتابیس شما هستند.", "pay-page", "صفحه‌ی پرداخت نمونه"],
        ["app", "برنامه را نصب کنید", "روی گوشی‌ای که پیامک بانک به آن می‌آید آن را دانلود کنید و کد QR سایت را اسکن کنید.", "connect-page", "صفحه‌ی کد QR"],
        ["connect", "یک پیامک را انتخاب کنید", "یک پیامک واریز بانک خود را انتخاب کنید. برنامه پیامک‌های بعدی را خودکار می‌خواند.", "app-reading", "برنامه مبلغی را که خوانده است نشان می‌دهد"],
      ],
    },
    app: "برنامه",
    phones: {
      title: "فروشگاه در جیب شما",
      lead: "برنامه با الگو، اثر انگشت یا چهره باز می‌شود.",
      list: [
        ["home", "اول کارهای شما، بعد پرداخت‌های منتظر."],
        ["deposit", "واریز بدون سفارش: سفارش آن را انتخاب کنید."],
        ["unread", "پیامک ناآشنا: روی مبلغ بزنید تا برنامه یاد بگیرد."],
        ["health", "هر فروشگاه نشان می‌دهد چه چیزی مانع تایید شده است و چطور برطرف می‌شود."],
      ],
    },
    add: "همان کد درگاه‌های دیگر",
    addLead: "فقط نام درگاه جدید است. سفارش مثل زرین‌پال یا درگاه بانک به شما برمی‌گردد.",
    second: "دریافت پرداخت",
    language: "زبان کد",
    does: "امکانات",
    features: [
      ["match", "بدون واسطه", "پول مستقیم به کارت شما واریز می‌شود. سرور واسطی وجود ندارد و ما کارمزدی نمی‌گیریم."],
      ["pay", "چند کارت", "مشتری یکی را انتخاب می‌کند و شماره‌ی کارت و مبلغ را با یک لمس کپی می‌کند."],
      ["connect", "چند فروشگاه", "یک گوشی برای همه کافی است، حتی اگر کارت آن‌ها یکی باشد."],
      ["safety", "پیامک‌ها پیش خودتان", "فقط اطلاعات همان واریز به سایت شما فرستاده می‌شود."],
      ["panel", "پنل خودتان", "مدیریت کارت‌ها، گوشی‌ها و واریزها در پنل خودتان، با API یا یک خط کد."],
      ["daily", "تصمیم با شما", "تایید خودکار، تایید دستی در برنامه‌ی گوشی یا تایید در پنل خودتان."],
    ],
    index: "مستندات",
    guide: "راهنما",
    source: "گیت‌هاب",
    menuOfPackages: "پکیج‌ها",
    packages: "همه‌ی پکیج‌ها",
    family: "از پکیج‌های اسپرکت",
    brand: "اسپرکت",
    spirket: "https://spirket.github.io/fa/",
    made: "ساخته‌ی",
    author: "مرتضی نگهی",
    skip: "رفتن به محتوا",
    search: "جست‌وجو",
    searchFor: "جست‌وجو در راهنما",
    nothing: "چیزی پیدا نشد.",
    theme: "تغییر حالت روشن و تیره",
    menu: "فهرست",
    copy: "کپی",
    copied: "کپی شد",
    markdown: "کپی به‌صورت Markdown",
    onPage: "در این صفحه",
    edit: "ویرایش این صفحه",
    problem: "گزارش مشکل",
    changes: "تغییرات نسخه‌ها",
    note: "نکته",
    warning: "هشدار",
    previousPage: "قبلی",
    nextPage: "بعدی",
  },
};

// The languages of the code, in the order of every menu. A new visitor sees the first one.
const codes = { rust: "Rust", go: "Go", php: "PHP" };
const firstCode = Object.keys(codes)[0];

const escape = (text) => text.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;");

// Persian text reads from right to left inside code that doesn't, so each piece of it keeps to itself.
const highlight = (source, language) =>
  hljs
    .highlight(source, { language: { sh: "bash" }[language] ?? language })
    .value.replace(/(\/\/ )([^<\n]*[\u0600-\u06ff][^<\n]*)/g, '$1<bdi dir="rtl">$2</bdi>')
    .replace(/(<span class="hljs-string">)([^<]*[\u0600-\u06ff][^<]*)(<\/span>)/g, "$1<bdi>$2</bdi>$3");

const icon = (shape, kind = "") => `<svg class="icon ${kind}" viewBox="0 0 20 20" aria-hidden="true"><path d="${shape}"/></svg>`;
const icons = {
  search: icon("M9 15A6 6 0 1 0 9 3a6 6 0 0 0 0 12Zm4.5-1.5L17 17"),
  theme: icon("M10 17a7 7 0 1 0 0-14v14Zm0 0a7 7 0 0 1 0-14"),
  menu: icon("M3 6h14M3 10h14M3 14h14"),
  copy: icon("M7 7V3h10v10h-4M3 7h10v10H3z"),
  download: icon("M10 3v10m-4-4 4 4 4-4M4 17h12"),
  forward: icon("M4 10h12m-5-5 5 5-5 5", "arrow"),
  back: icon("m12 5-5 5 5 5", "arrow"),
};
// The mark of Spirket, and the flags beside the name of the other language, as on spirket.github.io.
const mark = `<svg class="mark" viewBox="0 0 32 32" aria-hidden="true"><path d="M5 3v10c0 8 3 13 8 15M27 3v10c0 8-3 13-8 15"/><path class="day" d="M13.75 7h4.5v13h-4.5z"/></svg>`;
const flags = {
  fa: `<svg class="flag" viewBox="0 0 24 16" aria-hidden="true"><path fill="#239f40" d="M0 0h24v5.4H0z"/><path fill="#fff" d="M0 5.4h24v5.2H0z"/><path fill="#da0000" d="M0 10.6h24V16H0z"/><circle cx="12" cy="8" r="1.5" fill="#da0000"/></svg>`,
  en: `<svg class="flag" viewBox="0 0 24 16" aria-hidden="true"><path fill="#012169" d="M0 0h24v16H0z"/><path stroke="#fff" stroke-width="3.2" d="m0 0 24 16M24 0 0 16"/><path stroke="#c8102e" stroke-width="1.3" d="m0 0 24 16M24 0 0 16"/><path stroke="#fff" stroke-width="5.4" d="M12 0v16M0 8h24"/><path stroke="#c8102e" stroke-width="3.2" d="M12 0v16M0 8h24"/></svg>`,
};

const copyButton = (text) => `<button type="button" class="copy" aria-label="${text.copy}" title="${text.copy}">${icons.copy}</button>`;

function languageSwitch(text, label = "") {
  return `<div class="switch" role="group" aria-label="${text.language}" dir="ltr">${Object.entries(codes)
    .map(([id, title]) => `<button type="button" data-code="${id}">${label}${title}</button>`)
    .join("")}</div>`;
}

// Code blocks are kept apart while the text around them becomes HTML. Blocks that follow each other are the tabs of one
// block when each names its language: by its own, as in "```rust", or after it, as in "```shell go rust" for a command.
function blocks(source) {
  const found = [];
  const body = source.replace(/(?:```[a-z]+(?: [a-z ]+)?\n[^]*?\n```\n*)+/g, (group) => {
    const parts = [...group.matchAll(/```([a-z]+)(?: ([a-z ]+))?\n([^]*?)\n```/g)].flatMap(([, language, tabs, code]) =>
      (tabs?.split(" ") ?? [language in codes ? language : undefined]).map((tab) => ({ language, tab, code })),
    );
    const members = parts.every(({ tab }) => tab) ? [parts] : parts.map((part) => [part]);
    return members.map((one) => `{{code ${found.push(one) - 1}}}\n\n`).join("");
  });

  return { body, found };
}

// A block that starts with its file's name as a comment, such as "// bootstrap/app.go", shows the name above the code.
function panel({ language, tab, code }) {
  const [, file, rest = code] = code.match(/^\/\/ ((?:[\w.-]+\/)+[\w-]+\.(?:go|rs|php))\n([^]*)$/) ?? [];
  return `<pre${tab ? ` class="${tab}"` : ""} tabindex="0"${file ? ` data-file="${file}"` : ""}><code>${highlight(rest, language)}</code></pre>`;
}

// head is the bar above a block of code, with a tab for each language that the block has.
const head = (ids, text) =>
  `<div class="head" role="group" aria-label="${text.language}">${ids.map((id) => `<button type="button" data-code="${id}">${codes[id]}</button>`).join("")}</div>`;

const figure = (members, text) =>
  `<figure class="code" dir="ltr">${new Set(members.map(({ code }) => code)).size > 1 ? head(Object.keys(codes).filter((id) => members.some(({ tab }) => tab === id)), text) : ""}${Object.keys(codes)
    .flatMap((id) => members.filter(({ tab }) => tab === id))
    .concat(members.filter(({ tab }) => !tab))
    .map(panel)
    .join("")}${copyButton(text)}</figure>`;

// anchor is the name that GitHub gives a heading, which the links of the English guide use.
const anchor = (title) => title.toLowerCase().replace(/[^a-z0-9 -]/g, "").replace(/ /g, "-");

// pagesOf splits a guide at its "##" headings. The Persian guide names each heading in the line before it.
function pagesOf(id) {
  const text = languages[id];
  const source = fs
    .readFileSync(path.join(repo, guides[id]), "utf8")
    .replace(/^<\/?div[^>]*>\n/gm, "")
    .replace(/^<a name="([^"]+)"><\/a>\n\n(#+ .*)$/gm, "$2 {#$1}");
  const found = source
    .split(/^(?=## )/m)
    .slice(1, -1)
    .map((part) => {
      const [, title, name = anchor(title), body] = part.match(/^## (.*?)(?: \{#([^}]+)\})?\n([^]*)$/);
      return { title, name, body };
    });
  if (!source.includes(download)) throw new Error(`${guides[id]} doesn't link to the app`);
  if (found.length !== order.length) throw new Error(`${guides[id]} has ${found.length} pages, and the site has ${order.length}`);
  // A link to a heading of the guide becomes a link to its page.
  const pageOf = Object.fromEntries(found.map(({ name }, at) => [name, order[at]]));
  // A link to a "###" heading goes to that heading on its page.
  const partOf = Object.fromEntries(
    found.flatMap(({ body }, at) =>
      [...body.matchAll(/^### (.*?)(?: \{#([^}]+)\})?$/gm)].map(([, heading, name = anchor(heading)], part) => [name, `../${order[at]}/#${(parts[order[at]] ?? [])[part]}`]),
    ),
  );
  const pages = found.map(({ title, body }, at) => {
    const names = [...(parts[order[at]] ?? [])];
    return {
      id: order[at],
      title,
      summary: text.summaries[order[at]],
      body: body
        .replace(/\]\(#([^)]+)\)/g, (_, name) => {
          if (partOf[name]) return `](${partOf[name]})`;
          if (!pageOf[name]) throw new Error(`${guides[id]} links to #${name}, which is no page`);
          return `](../${pageOf[name]}/)`;
        })
        .replace(/^### (.*?)(?: \{#[^}]+\})?$/gm, (_, heading) => {
          if (!names.length) throw new Error(`"${heading}" in ${guides[id]} needs a name in parts`);
          return `### ${heading} {#${names.shift()}}`;
        }),
    };
  });

  return Object.entries(text.groups).flatMap(([group, members]) => members.map((member) => ({ group, ...pages.find((page) => page.id === member) })));
}

function article(page, text) {
  const contents = [];
  const { body: source, found } = blocks(page.body);
  const body = marked
    .parse(source)
    // "> [!NOTE]" and "> [!WARNING]", as GitHub writes them.
    .replace(/<blockquote>\s*<p>\[!(NOTE|WARNING|CAUTION)\]\s*([^]*?)<\/blockquote>/g, (_, mark, rest) => {
      const kind = mark === "NOTE" ? "note" : "warning";
      return `<div class="callout ${kind}" role="note"><strong>${text[kind]}</strong><p>${rest}</div>`;
    })
    .replace(/<h3>(.*?) \{#([a-z-]+)\}<\/h3>/g, (_, title, anchor) => {
      contents.push({ title, anchor });
      return `<h2 id="${anchor}"><a href="#${anchor}">${title}</a></h2>`;
    })
    .replace(/<p>\{\{code (\d+)\}\}<\/p>/g, (_, at) => figure(found[at], text))
    .replace(/<table>[^]*?<\/table>/g, (table) => `<div class="table" tabindex="0">${table}</div>`)
    .replace(/src="docs\//g, `loading="lazy" src="${text.dir === "rtl" ? "../../" : "../"}`)
    // The download is the button of its page.
    .replace(`<a href="${download}">card-to-card.apk</a>`, `<a class="button" href="${download}">${icons.download}card-to-card.apk</a>`);
  if (/\{\{|\{#/.test(body)) throw new Error(`${page.id} has a mark that wasn't replaced`);

  return {
    contents,
    // A slug in Persian letters reads from right to left, and everything else in code from left to right.
    body: body.replace(/<code>([^<]*)/g, (_, code) => `<code dir="${/[\u0600-\u06ff]/.test(code) && !/[A-Za-z]/.test(code) ? "rtl" : "ltr"}">${code}`),
  };
}

// markdown is the page for a reader that isn't a browser.
const markdown = (page, text) =>
  `# ${text.titles[page.id]}\n\n${page.summary}\n${page.body.replace(/\]\(\.\.\/([a-z]+)\/\)/g, "](../$1/index.md)").replace(/^### (.*?) \{#[a-z-]+\}$/gm, "## $1").replace(/src="docs\//g, `src="${site}`).replace(/^```([a-z]+) [a-z ]+$/gm, "```$1")}`;

// sections are what the search looks through: each part of a page, without its marks.
function sections(page, body) {
  return body
    .split(/(?=<h2 id=")/)
    .map((part) => {
      const heading = part.match(/^<h2 id="([a-z-]+)"><a[^>]*>(.*?)<\/a><\/h2>/);
      const plain = part
        .slice(heading?.[0].length ?? 0)
        .replace(/<\/(p|td|th|li|pre|h2)>|<\/code>(?=<code)/g, " ")
        .replace(/<[^>]+>/g, "")
        .replace(/&lt;/g, "<")
        .replace(/&gt;/g, ">")
        .replace(/&quot;/g, '"')
        .replace(/&#(?:39|x27);/g, "'")
        .replace(/&amp;/g, "&")
        .replace(/\s+/g, " ")
        .trim();
      return {
        page: page.title,
        title: heading?.[2].replace(/<[^>]+>/g, "") ?? "",
        url: `${page.id}/${heading ? `#${heading[1]}` : ""}`,
        text: heading ? plain : `${page.summary} ${plain}`,
      };
    })
    .filter(({ text }) => text);
}

// linked is what search engines read about a page: https://schema.org in JSON-LD.
function linked(id, at, title, description) {
  const text = languages[id];
  const author = { "@type": "Person", "@id": `${person}#person`, name: languages.en.author, alternateName: languages.fa.author, url: person };
  const source = {
    "@type": "SoftwareSourceCode",
    "@id": `${site}#package`,
    name,
    alternateName: ["Laravel Card to Card", "کارت به کارت لاراول"],
    description: languages.en.description,
    url: site,
    codeRepository: repository,
    programmingLanguage: Object.values(codes),
    license: "https://opensource.org/license/mit",
    author,
  };
  const graph = at
    ? [
        { "@type": "TechArticle", headline: title, description, inLanguage: id, url: `${text.url}${at}`, author, about: { "@id": source["@id"] }, isPartOf: { "@id": `${text.url}#site` } },
        {
          "@type": "BreadcrumbList",
          itemListElement: [
            { "@type": "ListItem", position: 1, name, item: text.url },
            { "@type": "ListItem", position: 2, name: title, item: `${text.url}${at}` },
          ],
        },
      ]
    : [{ "@type": "WebSite", "@id": `${text.url}#site`, name, alternateName: text.title, url: text.url, inLanguage: id }, source];

  return JSON.stringify({ "@context": "https://schema.org", "@graph": graph }).replace(/</g, "\\u003c");
}

// footer has the author, and the ways into the project.
function footer(id) {
  const text = languages[id];

  return `<footer><a class="family" href="${text.spirket}">${text.family}</a><span>${text.made} <a href="${person}" rel="author">${text.author}</a></span><a href="${text.spirket}packages/">${text.packages}</a><a href="${repository}">${text.source}</a><a href="${repository}/blob/main/LICENSE">MIT</a></footer>`;
}

function layout(id, { at = "", title, headline = title, description, kind, main }) {
  const text = languages[id];
  const up = "../".repeat((id === "fa") + (at !== ""));
  const home = at ? "../" : "./";
  // The way to the other language is in the bar, and in the menu of a narrow screen.
  const other = `<a class="other" href="${up}${text.other.lang === "fa" ? "fa/" : ""}${at || (text.other.lang === "fa" ? "" : "./")}" lang="${text.other.lang}" hreflang="${text.other.lang}">${flags[text.other.lang]}${text.other.label}</a>`;

  return `<!doctype html>
<html lang="${id}" dir="${text.dir}" data-code="${firstCode}">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>${title}</title>
  <meta name="description" content="${escape(description)}">
  <meta name="author" content="${text.author}">
  <link rel="canonical" href="${text.url}${at}">
  <link rel="alternate" hreflang="en" href="${languages.en.url}${at}">
  <link rel="alternate" hreflang="fa" href="${languages.fa.url}${at}">
  <link rel="alternate" hreflang="x-default" href="${languages.en.url}${at}">
  <meta name="robots" content="max-image-preview:large">
  <meta property="og:type" content="${at ? "article" : "website"}">
  <meta property="og:site_name" content="${name}">
  <meta property="og:locale" content="${id === "fa" ? "fa_IR" : "en_US"}">
  <meta property="og:locale:alternate" content="${id === "fa" ? "en_US" : "fa_IR"}">
  <meta property="og:title" content="${escape(title)}">
  <meta property="og:description" content="${escape(description)}">
  <meta property="og:url" content="${text.url}${at}">
  <meta property="og:image" content="${site}images/social.jpg">
  <meta property="og:image:width" content="1280">
  <meta property="og:image:height" content="640">
  <meta property="og:image:alt" content="${escape(text.title)}">
  <meta name="twitter:card" content="summary_large_image">
  <link rel="alternate" type="text/markdown" href="${text.url}${at}index.md">
  <script type="application/ld+json">${linked(id, at, headline, description)}</script>
  <link rel="icon" href="${up}images/icon.svg" type="image/svg+xml">
  <link rel="preload" href="${up}fonts/${id === "fa" ? "vazirmatn-arabic" : "schibsted-grotesk"}.woff2" as="font" type="font/woff2" crossorigin>
  <link rel="stylesheet" href="${up}style.css?v=${version}">
  <script src="https://spirket.github.io/assets/packages-menu.js" defer></script>
  <script>try { document.documentElement.dataset.theme = localStorage.getItem("theme") ?? ""; const code = new URLSearchParams(location.search).get("code") ?? localStorage.getItem("code"); document.documentElement.dataset.code = ${JSON.stringify(Object.keys(codes)).replace(/"/g, "'")}.includes(code) ? code : "${firstCode}"; } catch {}</script>
  <script src="${up}site.js?v=${version}" defer></script>
</head>
<body class="${kind}" data-home="${home}">
  <a class="skip" href="#content">${text.skip}</a>
  <header class="bar">
    <div class="inner">
      <div class="names"><a class="brand" href="${text.spirket}">${mark}<span>${text.brand}</span></a><i aria-hidden="true">/</i><a class="name" href="${home}" dir="ltr">${name}</a></div>
      <nav>
        <a href="${home}install/"${kind === "docs" ? ' aria-current="true"' : ""}>${text.guide}</a>
        <a href="${home}app/">${text.app}</a>
        <a href="${repository}">${text.source}</a>
        <spirket-packages lang="${id}" current="${name}"><a href="${text.spirket}packages/">${text.menuOfPackages}</a></spirket-packages>
      </nav>
      <div class="tools">
        <button type="button" class="search" aria-label="${text.search}">${icons.search}<span>${text.search}</span><kbd aria-hidden="true">/</kbd></button>
        <button type="button" class="theme" aria-label="${text.theme}">${icons.theme}</button>
        ${other}
        ${kind === "docs" ? `<button type="button" class="menu" aria-expanded="false" aria-controls="menu" aria-label="${text.menu}">${icons.menu}</button>` : ""}
      </div>
    </div>
  </header>
${main.replace("<!--other-->", other)}
  <p class="unseen" role="status" data-copied="${text.copied}"></p>
  <dialog class="finder" aria-label="${text.searchFor}" data-nothing="${text.nothing}">
    <form method="dialog">${icons.search}<input type="search" placeholder="${text.searchFor}" aria-label="${text.searchFor}" autocomplete="off"><button aria-label="Esc">Esc</button></form>
    <ol></ol>
  </dialog>
</body>
</html>
`;
}

// What the bank writes in each case of the box on the first page: the amount, the balance, and the time.
const texts = {
  exact: ["2,501,370", "48,210,400", "12:33"],
  round: ["2,500,000", "48,209,030", "12:33"],
  late: ["2,501,370", "48,210,400", "12:43"],
  offline: ["2,501,370", "48,210,400", "12:33"],
  forged: ["2,501,370", "9,000,000", "12:33"],
};

function homePage(id, pages) {
  const text = languages[id];
  const { sim, ways, phones } = text;
  const images = `${id === "fa" ? "../" : ""}images/`;
  const digits = (number) => (id === "fa" ? number.replace(/\d/g, (digit) => "۰۱۲۳۴۵۶۷۸۹"[digit]).replace(/,/g, "٬") : number);
  const code = blocks(pages.find((page) => page.id === "pay").body).found[0];
  const guide = Object.keys(text.groups)
    .map((group) => {
      const items = pages.filter((page) => page.group === group).map((page) => `<li><a href="${page.id}/">${page.title}</a></li>`);
      return `<div><h3>${group}</h3><ul>${items.join("")}</ul></div>`;
    })
    .join("\n        ");
  // Every case is in the page, and the buttons are radios, so the box works without a script.
  const choices = Object.entries(sim.cases)
    .map(([name, [label]], at) => `<label><input type="radio" name="case" value="${name}"${at ? "" : " checked"}><span>${label}</span></label>`)
    .join("");
  const results = Object.entries(sim.cases)
    .map(([name, [, result, why]]) => {
      const [amount, balance, time] = texts[name];
      return `<div class="result" data-case="${name}">
            <p class="sms" dir="rtl" lang="fa"><span>بانک ملی</span><span>واریز <b dir="ltr">${amount}</b></span><span>مانده <b dir="ltr">${balance}</b></span><time dir="ltr">${time}</time></p>
            <p class="outcome ${name === "round" || name === "forged" ? "waits" : "paid"}"><strong>${result}</strong><span>${why}</span></p>
          </div>`;
    })
    .join("\n          ");
  const steps = ways.steps
    .map(([page, title, line, picture, alt]) => `<li><a href="${page}/"><span class="shot ${picture}"><img src="${images}${picture}.webp" alt="${alt}" loading="lazy"></span><strong>${title}</strong><span>${line}</span></a></li>`)
    .join("\n        ");
  const screens = phones.list
    .map(([picture, line]) => `<li><img src="${images}app-${picture}.webp" alt="" width="720" height="1800" loading="lazy"><p>${line}</p></li>`)
    .join("\n        ");
  const features = text.features
    .map(([page, title, line]) => `<li><a href="${page}/"><strong>${title}</strong><span>${line}</span></a></li>`)
    .join("\n        ");

  return layout(id, {
    title: text.title,
    description: text.description,
    kind: "home",
    main: `  <main id="content">
    <section class="hero">
      <div class="promise">
        <h1>${text.headline}</h1>
        <p>${text.lead}</p>
        <p class="calls"><a class="button" href="${download}">${icons.download}${text.get}</a><a class="button plain" href="install/">${text.start}</a></p>
        <p class="needs">${text.needs}</p>
      </div>
      <form class="sim">
        <h2>${sim.title}</h2>
        <p class="about">${sim.about}</p>
        <fieldset><legend>${sim.ask}</legend><div class="choices">${choices}</div></fieldset>
        <div class="sides">
          <div class="customer">
            <div class="slot"></div>
            <div class="slip">
              <p>${sim.pay}</p>
              <p class="amount"><b dir="ltr">${digits("2,50")}<mark>${digits("1,370")}</mark></b> ${sim.unit}</p>
              <p class="soft">${sim.equal}</p>
              <p class="keep">${sim.keep}</p>
              <hr>
              <p class="soft">${sim.card}</p>
              <p class="card" dir="ltr">${digits("6037 9912 3456 7893")}</p>
            </div>
          </div>
          <div class="shop" aria-live="polite">
          <p class="soft">${sim.sms}</p>
          ${results}
          </div>
        </div>
        <p class="more"><a href="match/">${sim.more}${icons.forward}</a></p>
      </form>
    </section>
    <section class="begin">
      <h2>${ways.title}</h2>
      <ol>
        ${steps}
      </ol>
    </section>
    <section class="phones">
      <h2>${phones.title}</h2>
      <p class="lead">${phones.lead}</p>
      <ul tabindex="0" aria-label="${phones.title}">
        ${screens}
      </ul>
      <p class="calls"><a class="button" href="${download}">${icons.download}${text.get}</a><a class="button plain" href="app/">${text.titles.app}</a></p>
    </section>
    <section class="add">
      <div>
        <h2>${text.add}</h2>
        <p>${text.addLead}</p>
        <p class="more"><a href="pay/">${text.second}${icons.forward}</a></p>
      </div>
      <div class="try">
        ${languageSwitch(text)}
        <div class="command" dir="ltr">${Object.keys(codes).map((id) => `<pre class="${id}"><code>${commands[id]}</code></pre>`).join("")}${copyButton(text)}</div>
        ${figure(code, text)}
      </div>
    </section>
    <section class="does">
      <h2>${text.does}</h2>
      <ul>
        ${features}
      </ul>
    </section>
    <section class="index" id="guide">
      <h2>${text.index}</h2>
      <div>
        ${guide}
      </div>
    </section>
    ${footer(id)}
  </main>`,
  });
}

function docsPage(id, pages, index) {
  const text = languages[id];
  const page = pages[index];
  const { contents, body } = article(page, text);
  const menu = Object.keys(text.groups)
    .map((group) => {
      const items = pages
        .filter((one) => one.group === group)
        .map((one) => `<li><a href="../${one.id}/"${one === page ? ' aria-current="page"' : ""}>${one.title}</a></li>`);
      return `<strong>${group}</strong><ul>${items.join("")}</ul>`;
    })
    .join("\n        ");
  const toc = contents.map(({ title, anchor }) => `<li><a href="#${anchor}">${title}</a></li>`).join("");
  const step = (one, label, kind) =>
    one ? `<a class="${kind}" href="../${one.id}/"><span>${label}</span><strong>${one.title}</strong></a>` : "<span></span>";

  return layout(id, {
    at: `${page.id}/`,
    title: `${text.titles[page.id]} | Laravel Card to Card`,
    headline: text.titles[page.id],
    description: page.summary,
    kind: "docs",
    main: `  <div class="columns">
    <aside id="menu">
      <div class="code-in"><span>${text.language}</span>${languageSwitch(text)}</div>
      <p class="ways"><a class="all" href="${text.spirket}packages/">${icons.back}${text.packages}</a><!--other--></p>
      <nav aria-label="${text.guide}">
        ${menu}
      </nav>
    </aside>
    <main id="content">
      <p class="crumb"><a href="../" dir="ltr">${name}</a><i aria-hidden="true">/</i><span>${page.group}</span></p>
      <h1>${text.titles[page.id]}</h1>
      <p class="lead">${page.summary}</p>
      ${contents.length > 1 ? `<details class="jump"><summary>${text.onPage}</summary><ul>${toc}</ul></details>` : ""}
      <div class="text">
${body}
      </div>
      <p class="help"><a href="${repository}/edit/main/${guides[id]}">${text.edit}</a><a href="${repository}/issues/new?title=${encodeURIComponent(`Docs: ${page.id}`)}">${text.problem}</a><a href="${repository}/blob/main/CHANGELOG.md">${text.changes}</a></p>
      <nav class="steps" aria-label="${text.previousPage} / ${text.nextPage}">${step(pages[index - 1], text.previousPage, "previous")}${step(pages[index + 1], text.nextPage, "next")}</nav>
      ${footer(id)}
    </main>
    <div class="side">
      <button type="button" class="markdown">${icons.copy}<span>${text.markdown}</span></button>
      ${contents.length > 1 ? `<nav class="toc" aria-label="${text.onPage}"><strong>${text.onPage}</strong><ul>${toc}</ul></nav>` : ""}
    </div>
  </div>`,
  });
}

const addresses = [""];
const index = [];
for (const id of Object.keys(languages)) {
  const text = languages[id];
  const root = id === "en" ? docs : path.join(docs, id);
  const pages = pagesOf(id);
  // A Latin word in a Persian line is written between two left-to-right marks. Beside a dot or a dash a browser
  // doesn't obey them, so in a page they become an element that keeps the word's own order.
  const isolate = (html) => html.replace(/(<(script|style|title)\b[\s\S]*?<\/\2>)|(<[^>]*>)|\u200e([^\u200e<>]{1,40})\u200e/g, (all, block, name, tag, word) => block ?? tag ?? `<bdi dir="ltr">${word}</bdi>`);
  const write = (file, content) => {
    fs.mkdirSync(path.dirname(path.join(root, file)), { recursive: true });
    fs.writeFileSync(path.join(root, file), file.endsWith(".html") ? isolate(content) : content);
  };
  const list = pages.map((page) => `- [${text.titles[page.id]}](${text.url}${page.id}/index.md): ${page.summary}`).join("\n");

  write("index.html", homePage(id, pages));
  write("index.md", `# ${text.title}\n\n${text.description}\n\n${text.lead}\n\n- [${text.get}](${download})\n${list}\n`);
  pages.forEach((page, at) => {
    write(`${page.id}/index.html`, docsPage(id, pages, at));
    write(`${page.id}/index.md`, markdown(page, text));
    if (id === "en") addresses.push(`${page.id}/`);
  });
  index.push(`## ${text.index}\n\n${list}`);
  write("search.json", JSON.stringify(pages.flatMap((page) => sections(page, article(page, text).body))));
}

// llms.txt lists the pages for language models, as https://llmstxt.org describes.
fs.writeFileSync(
  path.join(docs, "llms.txt"),
  `# ${name}\n\n> ${languages.en.description}\n\n${index.join("\n\n")}\n\n## Source\n\n- [Repository](${repository})\n- [The app](${download})\n- Author: ${languages.en.author}\n`,
);

const alternates = (at) =>
  [
    ["en", languages.en.url],
    ["fa", languages.fa.url],
    ["x-default", languages.en.url],
  ]
    .map(([language, url]) => `    <xhtml:link rel="alternate" hreflang="${language}" href="${url}${at}"/>`)
    .join("\n");
fs.writeFileSync(
  path.join(docs, "sitemap.xml"),
  `<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">
${Object.values(languages)
  .flatMap(({ url }) => addresses.map((at) => `  <url>\n    <loc>${url}${at}</loc>\n${alternates(at)}\n  </url>`))
  .join("\n")}
</urlset>
`,
);

// GitHub Pages shows 404.html at any depth, so its links are whole addresses.
fs.writeFileSync(
  path.join(docs, "404.html"),
  `<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex">
  <title>Page not found | Laravel Card to Card</title>
  <link rel="icon" href="${site}images/icon.svg" type="image/svg+xml">
  <link rel="stylesheet" href="${site}style.css?v=${version}">
</head>
<body class="lost">
  <main>
    <h1>This page is not here</h1>
    <p><a class="button" href="${site}">Go to the first page${icons.forward}</a></p>
    <p lang="fa" dir="rtl"><a href="${languages.fa.url}">این صفحه وجود ندارد. رفتن به صفحه‌ی اول</a></p>
  </main>
</body>
</html>
`,
);
