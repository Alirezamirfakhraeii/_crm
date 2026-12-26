'use strict';
// فایل manifest فقط فهرست نام تصاویر عمومی است. هیچ ارتباط FTP در مرورگر وجود ندارد.
const CDN = 'https://cdn.asagallery.shop/images/';
const PAGE_SIZE = 48;
const filePattern = /^[A-Za-z0-9_-]{1,100}\.(?:webp|jpe?g|png|avif)$/i;
const grid = document.getElementById('grid');
const query = document.getElementById('query');
const status = document.getElementById('status');
const count = document.getElementById('count');
const category = document.getElementById('category');
const more = document.getElementById('more');
const back = document.getElementById('back');
const toast = document.getElementById('toast');
const digits = new Intl.NumberFormat('fa-IR');
let items = [], filtered = [], visible = 0, ready = false, toastTimer;
const params = new URL(location.href).searchParams;
let selected = params.get('code') || '';
let selectedCategory = params.get('category') || '';
const UNCATEGORIZED = '__uncategorized__';
const categoryLabels = new Map();
const normalize = value => String(value).trim().replace(/[۰-۹٠-٩]/g, c =>
    String(c.charCodeAt(0) - (c >= '۰' ? 0x06f0 : 0x0660))).replace(/ي/g,'ی').replace(/ك/g,'ک').replace(/\u200c/g,' ').replace(/\s+/g,' ').toLowerCase();
function galleryLink(code = '', categoryValue = '') {
    const url = new URL(location.pathname.endsWith('/index.html') ? './index.html' : './', location.href);
    if (code) url.searchParams.set('code', code);
    if (categoryValue) url.searchParams.set('category', categoryValue);
    return url.href;
}
function notify(message) {
    toast.textContent = message;
    toast.hidden = false;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => { toast.hidden = true; }, 2500);
}
// ابزار Share خود گوشی در صورت پشتیبانی؛ در مرورگر دسکتاپ لینک کپی می‌شود.
async function copyLink(url) {
    try {
        if (navigator.clipboard?.writeText) {
            await navigator.clipboard.writeText(url);
            notify('لینک کپی شد.');
            return;
        }
    } catch { /* مرورگر ممکن است دسترسی کلیپ‌بورد را ندهد. */ }
    window.prompt('لینک را کپی کنید:', url);
}
async function shareLink(title, url) {
    if (navigator.share) {
        try {
            await navigator.share({ title, url });
            return;
        } catch (error) {
            if (error?.name === 'AbortError') return;
        }
    }
    await copyLink(url);
}
function button(label, kind, action) {
    const element = document.createElement('button');
    element.type = 'button';
    element.className = 'button ' + kind;
    element.textContent = label;
    element.addEventListener('click', action);
    return element;
}
function createCard(item) {
    // textContent و نام فایل محدودشده جلوی تزریق HTML یا آدرس نامعتبر را می‌گیرند.
    const card = document.createElement('article');
    card.className = 'card';
    const link = document.createElement('a');
    link.className = 'image';
    link.href = CDN + encodeURIComponent(item.file);
    link.target = '_blank';
    link.rel = 'noopener noreferrer';
    link.setAttribute('aria-label', 'مشاهده تصویر ' + item.code);
    const image = document.createElement('img');
    image.src = link.href;
    image.alt = item.name ? item.name + ' - ' + item.code : 'محصول ' + item.code;
    image.loading = 'lazy';
    image.decoding = 'async';
    image.addEventListener('error', () => {
        image.remove();
        link.classList.add('unavailable');
        link.textContent = 'تصویر در دسترس نیست';
    }, { once: true });
    link.append(image);
    const body = document.createElement('div');
    body.className = 'card-body';
    const label = document.createElement('span');
    label.className = 'code-label';
    label.textContent = 'کد محصول';
    const code = document.createElement('strong');
    code.className = 'code';
    code.textContent = item.code;
    const actions = document.createElement('div');
    actions.className = 'card-actions';
    actions.append(
        button('اشتراک‌گذاری', 'button-primary', () => shareLink((item.name ?? 'محصول آسا') + ' - ' + item.code, galleryLink(item.code))),
        button('لینک عکس', 'button-light', () => copyLink(link.href))
    );
    if (item.name) {
        const name = document.createElement('h2');
        name.className = 'product-name';
        name.textContent = item.name;
        body.append(name);
    }
    body.append(label, code);
    const group = document.createElement('span');
    group.className = 'category-label';
    group.textContent = item.categories.length ? item.categories.join('، ') : 'بدون دسته‌بندی';
    body.append(group, actions);
    card.append(link, body);
    return card;
}
function renderMore() {
    const fragment = document.createDocumentFragment();
    for (const item of filtered.slice(visible, visible + PAGE_SIZE)) fragment.append(createCard(item));
    grid.append(fragment);
    visible = Math.min(visible + PAGE_SIZE, filtered.length);
    more.hidden = visible >= filtered.length;
}
function filter() {
    if (!ready) return;
    const term = normalize(query.value);
    filtered = items.filter(item => {
        if (selected) return normalize(item.code) === normalize(selected) && (normalize(item.code).includes(term) || normalize(item.name || '').includes(term));
        const inCategory = selectedCategory === '' || (selectedCategory === UNCATEGORIZED
            ? item.categories.length === 0 : item.categories.includes(selectedCategory));
        return inCategory && (normalize(item.code).includes(term) || normalize(item.name || '').includes(term));
    });
    visible = 0;
    grid.replaceChildren();
    count.textContent = digits.format(filtered.length) + ' محصول';
    status.hidden = filtered.length !== 0;
    status.textContent = 'محصولی با این کد پیدا نشد.';
    back.hidden = !selected && !selectedCategory;
    renderMore();
}
query.addEventListener('input', () => {
    if (selected) {
        selected = '';
        history.replaceState(null, '', galleryLink('', selectedCategory));
    }
    filter();
});
category.addEventListener('change', () => {
    selected = '';
    selectedCategory = category.value;
    history.replaceState(null, '', galleryLink('', selectedCategory));
    filter();
});
back.addEventListener('click', () => {
    selected = '';
    selectedCategory = '';
    category.value = '';
    query.value = '';
    history.replaceState(null, '', galleryLink());
    filter();
});
more.addEventListener('click', renderMore);
document.getElementById('share-gallery').addEventListener('click', () => shareLink('گالری محصولات آسا', galleryLink('', selectedCategory)));
function buildCategories() {
    // شمارنده از فهرست واقعی محاسبه می‌شود و هر محصول در دسته‌های خودش قابل مشاهده است.
    categoryLabels.clear();
    let unknown = 0;
    for (const item of items) {
        if (!item.categories.length) unknown++;
        for (const label of item.categories) categoryLabels.set(label, (categoryLabels.get(label) || 0) + 1);
    }
    category.replaceChildren(new Option('همه دسته‌ها (' + digits.format(items.length) + ')', ''));
    for (const [label, n] of [...categoryLabels].sort((a,b) => a[0].localeCompare(b[0], 'fa'))) {
        category.add(new Option(label + ' (' + digits.format(n) + ')', label));
    }
    if (unknown) category.add(new Option('بدون دسته‌بندی (' + digits.format(unknown) + ')', UNCATEGORIZED));
    category.disabled = category.options.length <= 1;
    if (selectedCategory !== '' && ![...category.options].some(o => o.value === selectedCategory)) selectedCategory = '';
    category.value = selectedCategory;
}
async function start() {
    try {
        const response = await fetch('./manifest.json', { cache: 'no-cache', credentials: 'omit' });
        if (!response.ok) throw new Error('manifest');
        const manifest = await response.json();
        // نسخه قبلی manifest همچنان کار می‌کند؛ با اجرای Sync جدید دسته‌ها اضافه می‌شوند.
        const rows = [2,3].includes(manifest.schema) ? manifest.items
            : manifest.schema === 1 && Array.isArray(manifest.files) ? manifest.files.map(file => ({file, categories: []})) : null;
        if (!Array.isArray(rows) || rows.length > 100000) throw new Error('shape');
        const seen = new Set();
        items = [];
        for (const row of rows) {
            if (!row || typeof row !== 'object') continue;
            const file = row.file;
            if (typeof file !== 'string' || !filePattern.test(file)) continue;
            const code = file.slice(0, file.lastIndexOf('.'));
            if (seen.has(code)) continue;
            seen.add(code);
            const categories = Array.isArray(row.categories) ? [...new Set(row.categories.filter(c =>
                typeof c === 'string' && c.trim() !== '' && c.length <= 400 && c !== UNCATEGORIZED))] : [];
            const name = typeof row.name === 'string' && row.name.trim() !== '' && row.name.length <= 1200 ? row.name.trim() : null;
            items.push({ file, code, name, categories });
        }
        if (!items.length) throw new Error('empty');
        ready = true;
        buildCategories();
        filter();
    } catch {
        status.textContent = 'فهرست تصاویر هنوز آماده نشده یا در دسترس نیست. لطفاً بعداً دوباره تلاش کنید.';
        query.disabled = true;
    }
}
start();
