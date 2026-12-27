"use strict";

const root = document.documentElement;
const persian = root.lang === "fa";

// The language of the code

function show(language) {
  root.dataset.code = language;
  for (const button of document.querySelectorAll("button[data-code]")) {
    button.setAttribute("aria-pressed", button.dataset.code === language);
  }
}

function remember(language) {
  try {
    localStorage.setItem("code", language);
  } catch {}
}

show(root.dataset.code);

// A link that ends in ?code=php opens the page in that language.
if (new URLSearchParams(location.search).has("code")) {
  remember(root.dataset.code);
  history.replaceState(null, "", location.pathname + location.hash);
}

document.addEventListener("click", ({ target }) => {
  if (!target.matches("button[data-code]")) return;
  // What is being read stays where it is while the code above it changes.
  const read = [...document.querySelectorAll(".text > *, main > section, footer")].find((part) => part.getBoundingClientRect().bottom > 80);
  const { top } = read.getBoundingClientRect();
  show(target.dataset.code);
  if (scrollY) scrollBy({ top: read.getBoundingClientRect().top - top, behavior: "instant" });
  remember(target.dataset.code);
});

document.addEventListener("click", ({ target }) => {
  const copy = target.closest(".copy");
  const code = copy?.parentElement;
  if (copy) copied(copy, (code.querySelector(`pre.${root.dataset.code}`) ?? code.querySelector("pre")).innerText);
});

async function copied(button, text) {
  await navigator.clipboard.writeText(text);
  const status = document.querySelector("[role=status]");
  button.classList.add("copied");
  status.textContent = status.dataset.copied;
  setTimeout(() => {
    button.classList.remove("copied");
    status.textContent = "";
  }, 1500);
}

document.querySelector(".markdown")?.addEventListener("click", async ({ currentTarget }) => {
  copied(currentTarget, await (await fetch("index.md")).text());
});

// Light and dark

document.querySelector(".theme").addEventListener("click", () => {
  // With no choice saved, the page is light, as the pages of spirket.github.io are.
  const dark = root.dataset.theme !== "light";
  root.dataset.theme = dark ? "light" : "dark";
  try {
    localStorage.setItem("theme", root.dataset.theme);
  } catch {}
});

// The menu of a narrow screen

const menu = document.querySelector(".menu");
function toggle(open) {
  document.body.classList.toggle("opened", open);
  menu.setAttribute("aria-expanded", open);
}
menu?.addEventListener("click", () => toggle(!document.body.classList.contains("opened")));

// The search

const finder = document.querySelector(".finder");
const query = finder.querySelector("input");
const found = finder.querySelector("ol");
let entries = null;

// A search finds Persian text however its letters and digits were typed.
const plain = (text) =>
  text
    .toLowerCase()
    .replace(/[۰-۹]/g, (digit) => "۰۱۲۳۴۵۶۷۸۹".indexOf(digit))
    .replace(/ي/g, "ی")
    .replace(/ك/g, "ک")
    .replace(/\u200c/g, " ");

async function find() {
  finder.showModal();
  query.select();
  entries ??= await (await fetch(`${document.body.dataset.home}search.json`)).json();
  search();
}

function search() {
  const words = plain(query.value).split(/\s+/).filter(Boolean);
  const results = entries
    .map((entry, order) => {
      const title = plain(`${entry.page} ${entry.title}`);
      const text = plain(entry.text);
      const score = words.reduce((sum, word) => (title.includes(word) ? sum + 10 : text.includes(word) ? sum + 1 : -Infinity), 0);
      return { entry, order, text, score };
    })
    .filter(({ score, entry }) => (words.length ? score > 0 : entry.title === "" || entry.url.endsWith("/")))
    .sort((one, other) => other.score - one.score || one.order - other.order)
    .slice(0, 12);

  found.replaceChildren(
    ...results.map(({ entry, text }, index) => {
      const link = document.createElement("a");
      link.href = document.body.dataset.home + entry.url;
      link.setAttribute("aria-selected", index === 0);
      const title = document.createElement("strong");
      title.textContent = entry.title ? `${entry.page}: ${entry.title}` : entry.page;
      const line = document.createElement("span");
      const at = words.length ? text.indexOf(words[0]) : -1;
      const from = Math.max(0, at - 30);
      if (at < 0) line.textContent = entry.text.slice(0, 120);
      else {
        const match = document.createElement("mark");
        match.textContent = entry.text.slice(at, at + words[0].length);
        line.append((from ? "… " : "") + entry.text.slice(from, at), match, entry.text.slice(at + words[0].length, at + 120));
      }
      link.append(title, line);
      const item = document.createElement("li");
      item.append(link);
      return item;
    }),
  );
  if (!results.length) {
    const none = document.createElement("li");
    none.className = "none";
    none.textContent = finder.dataset.nothing;
    found.append(none);
  }
}

for (const button of document.querySelectorAll("button.search")) button.addEventListener("click", find);
query.addEventListener("input", () => entries && search());
finder.addEventListener("click", ({ target }) => {
  if (target === finder || target.closest("li a")) finder.close();
});
finder.addEventListener("keydown", (event) => {
  const links = [...found.querySelectorAll("a")];
  const at = links.findIndex((link) => link.getAttribute("aria-selected") === "true");
  // Escape would only empty the field at first.
  if (event.key === "Escape") finder.close();
  if (event.key === "Enter" && event.target === query) {
    event.preventDefault();
    links[at]?.click();
  }
  const step = { ArrowDown: 1, ArrowUp: -1 }[event.key];
  if (!step || !links.length) return;
  event.preventDefault();
  const next = links[(at + step + links.length) % links.length];
  links[at].setAttribute("aria-selected", "false");
  next.setAttribute("aria-selected", "true");
  next.scrollIntoView({ block: "nearest" });
});
document.addEventListener("keydown", (event) => {
  if (event.key === "Escape" && document.body.classList.contains("opened")) toggle(false);
  if (event.code === "KeyK" && (event.metaKey || event.ctrlKey)) {
    event.preventDefault();
    if (!finder.open) find();
  } else if (event.key === "/" && !event.target.matches("input, select") && !finder.open) {
    event.preventDefault();
    find();
  }
});

// The part of the page that is being read

const links = new Map([...document.querySelectorAll(".toc a")].map((link) => [link.hash.slice(1), link]));
const headings = [...document.querySelectorAll(".text h2[id]")];
function mark() {
  const end = scrollY + innerHeight >= root.scrollHeight - 4;
  const current = end
    ? headings.at(-1)
    : (headings.findLast((heading) => heading.getBoundingClientRect().top < innerHeight / 3) ?? headings[0]);
  for (const [id, link] of links) {
    if (id === current.id) link.setAttribute("aria-current", "true");
    else link.removeAttribute("aria-current");
  }
}
if (links.size) {
  addEventListener("scroll", mark, { passive: true });
  mark();
}

// Each cell of a table knows the name of its column, which a phone shows where the head of the table doesn't fit.
document.querySelectorAll(".table table").forEach((table) => {
  const labels = [...table.querySelectorAll("thead th")].map((head) => head.textContent.trim());
  table.querySelectorAll("tbody tr").forEach((row) => [...row.children].forEach((cell, at) => cell.dataset.label ?? (cell.dataset.label = labels[at] ?? "")));
});

// The first page has no menu of chapters, so a narrow screen gets one made from the page's own links.

if (document.body.classList.contains("home") && document.querySelector(".index")) {
  const button = document.createElement("button");
  button.type = "button";
  button.className = "menu";
  button.setAttribute("aria-expanded", "false");
  button.setAttribute("aria-controls", "menu");
  button.setAttribute("aria-label", persian ? "فهرست" : "Menu");
  button.innerHTML = '<svg class="icon" viewBox="0 0 20 20" aria-hidden="true"><path d="M3 6h14M3 10h14M3 14h14"/></svg>';
  document.querySelector(".tools").append(button);

  const panel = document.createElement("aside");
  panel.id = "menu";
  const ways = document.createElement("p");
  ways.className = "ways";
  for (const link of document.querySelectorAll(".bar nav a")) {
    if (link.closest("spirket-packages") || /github\.com/.test(link.href)) {
      const copy = document.createElement("a");
      copy.href = link.href;
      copy.textContent = link.textContent;
      if (link.closest("spirket-packages")) copy.className = "all";
      ways.prepend(copy);
    }
  }
  const chapters = document.createElement("nav");
  chapters.setAttribute("aria-label", document.querySelector(".index h2")?.textContent ?? "");
  for (const title of document.querySelectorAll(".index h3")) {
    const strong = document.createElement("strong");
    strong.textContent = title.textContent;
    const list = title.nextElementSibling?.cloneNode(true);
    if (list) chapters.append(strong, list);
  }
  panel.append(ways, chapters);
  document.querySelector(".bar").after(panel);

  const show = (open) => {
    document.body.classList.toggle("opened", open);
    button.setAttribute("aria-expanded", open);
  };
  button.addEventListener("click", () => show(!document.body.classList.contains("opened")));
  addEventListener("keydown", (event) => event.key === "Escape" && show(false));
  matchMedia("(min-width: 60.0625rem)").addEventListener("change", () => show(false));
}

// A long list or table shows its first rows on a narrow screen, with a button for the rest.

if (matchMedia("(max-width: 40rem)").matches) {
  const fold = (rows, keep, after) => {
    if (rows.length <= keep + 3) return;
    const rest = rows.slice(keep);
    const button = document.createElement("button");
    button.type = "button";
    button.className = "unfold";
    button.textContent = persian ? `نمایش هر ${rows.length.toLocaleString("fa-IR")} مورد` : `Show all ${rows.length}`;
    button.addEventListener("click", () => {
      for (const row of rest) row.hidden = false;
      button.remove();
    });
    for (const row of rest) row.hidden = true;
    after.after(button);
  };
  for (const table of document.querySelectorAll(".table")) {
    // A row that the address points at stays in view.
    if (location.hash && table.querySelector(`[id="${CSS.escape(location.hash.slice(1))}"]`)) continue;
    fold([...table.querySelectorAll("tbody tr")], 6, table);
  }
}
