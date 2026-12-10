// Core helpers shared by every page: API client, escaping, toasts, modals, forms and tables.

export const rolePages = {
    admin: '/admin/dashboard.html',
    trainer: '/trainer/dashboard.html',
    student: '/student/dashboard.html',
};

const readCookie = (name) => {
    const cookie = document.cookie.split('; ').find((item) => item.startsWith(`${name}=`));
    return cookie ? decodeURIComponent(cookie.slice(name.length + 1)) : '';
};

export class ApiError extends Error {
    constructor(message, status, errors = {}) {
        super(message);
        this.status = status;
        this.errors = errors;
    }
}

export async function api(path, options = {}) {
    const headers = new Headers(options.headers || {});
    headers.set('Accept', 'application/json');
    const isForm = options.body instanceof FormData;
    if (options.body && !isForm) headers.set('Content-Type', 'application/json');
    const xsrf = readCookie('XSRF-TOKEN');
    if (xsrf) headers.set('X-XSRF-TOKEN', xsrf);

    let response;
    try {
        response = await fetch(path, { ...options, headers, credentials: 'same-origin' });
    } catch {
        throw new ApiError('Cannot reach the server. Check your connection and try again.', 0);
    }
    if (response.status === 204) return null;
    const result = await response.json().catch(() => ({}));
    if (response.status === 401 && !path.includes('/api/login')) {
        window.location.replace('/login.html');
        throw new ApiError('Your session has expired.', 401);
    }
    if (!response.ok) {
        const first = result.errors ? Object.values(result.errors).flat()[0] : null;
        throw new ApiError(first || result.message || 'The request could not be completed.', response.status, result.errors || {});
    }
    return result;
}

export const json = (data) => JSON.stringify(data);

export function esc(value = '') {
    return String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
}

export const qs = (sel, root = document) => root.querySelector(sel);
export const qsa = (sel, root = document) => [...root.querySelectorAll(sel)];

export function on(root, event, selector, handler) {
    root.addEventListener(event, (e) => {
        const target = e.target.closest(selector);
        if (target && root.contains(target)) handler(e, target);
    });
}

export function safeUrl(value) {
    try {
        const url = new URL(value);
        return ['https:', 'http:'].includes(url.protocol) ? url.href : null;
    } catch {
        return null;
    }
}

/* ---------- formatting ---------- */
export const fmtDate = (v) => (v ? new Date(v).toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' }) : '—');
export const fmtDateTime = (v) => (v ? new Date(v).toLocaleString(undefined, { year: 'numeric', month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' }) : '—');
export const num = (v) => new Intl.NumberFormat().format(Number(v ?? 0));
export const money = (v) => new Intl.NumberFormat(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(Number(v ?? 0));
export const pct = (v) => (v === null || v === undefined ? '—' : `${Number(v).toFixed(1).replace(/\.0$/, '')}%`);
export const toLocalInput = (iso) => {
    if (!iso) return '';
    const d = new Date(iso);
    const p = (n) => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}T${p(d.getHours())}:${p(d.getMinutes())}`;
};
export const toDateInput = (v) => (v ? String(v).slice(0, 10) : '');
export const days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

const badgeColors = {
    active: 'bg-emerald-100 text-emerald-800', published: 'bg-emerald-100 text-emerald-800', issued: 'bg-emerald-100 text-emerald-800',
    paid: 'bg-emerald-100 text-emerald-800', graded: 'bg-emerald-100 text-emerald-800', present: 'bg-emerald-100 text-emerald-800', completed: 'bg-emerald-100 text-emerald-800',
    draft: 'bg-stone-200 text-stone-700', inactive: 'bg-stone-200 text-stone-700', archived: 'bg-stone-200 text-stone-700', closed: 'bg-stone-200 text-stone-700',
    partial: 'bg-amber-100 text-amber-800', submitted: 'bg-amber-100 text-amber-800', leave: 'bg-amber-100 text-amber-800', returned: 'bg-amber-100 text-amber-800',
    unpaid: 'bg-red-100 text-red-800', absent: 'bg-red-100 text-red-800', revoked: 'bg-red-100 text-red-800', withdrawn: 'bg-red-100 text-red-800',
    waived: 'bg-sky-100 text-sky-800',
};
export const badge = (status) => `<span class="badge ${badgeColors[status] || 'bg-stone-200 text-stone-700'}">${esc(String(status ?? '—').replace(/_/g, ' '))}</span>`;
export const progressBar = (value) => {
    const v = Math.max(0, Math.min(100, Number(value) || 0));
    return `<div class="flex items-center gap-2"><div class="h-2 w-full min-w-[80px] overflow-hidden rounded-full bg-chocolate/10" role="progressbar" aria-valuenow="${v}" aria-valuemin="0" aria-valuemax="100"><div class="h-full rounded-full bg-gold" style="width:${v}%"></div></div><span class="w-10 text-right text-xs tabular-nums text-chocolate/80">${Math.round(v)}%</span></div>`;
};

/* ---------- feedback ---------- */
export function toast(message, type = 'success') {
    let region = qs('#toast-region');
    if (!region) {
        region = document.createElement('div');
        region.id = 'toast-region';
        region.className = 'fixed bottom-4 right-4 z-[100] flex w-[calc(100%-2rem)] max-w-sm flex-col gap-2';
        region.setAttribute('aria-live', 'polite');
        document.body.append(region);
    }
    const el = document.createElement('div');
    const color = type === 'error' ? 'border-red-300 bg-red-50 text-red-800' : 'border-gold/50 bg-white text-espresso';
    el.className = `rounded-lg border px-4 py-3 text-sm shadow-lg ${color}`;
    el.setAttribute('role', type === 'error' ? 'alert' : 'status');
    el.textContent = message;
    region.append(el);
    setTimeout(() => el.remove(), type === 'error' ? 7000 : 4000);
}

export function skeleton(rows = 4) {
    return `<div class="space-y-3 p-5" aria-busy="true" aria-label="Loading">${Array.from({ length: rows }, () => '<div class="skeleton h-5 w-full"></div>').join('')}</div>`;
}
export const emptyState = (title, hint = '') => `<div class="px-6 py-14 text-center"><div class="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-full bg-cream text-gold"><svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path d="M20 13V7a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v6m16 0v4a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-4m16 0h-5l-1 2h-4l-1-2H4"/></svg></div><p class="font-semibold">${esc(title)}</p>${hint ? `<p class="mt-1 text-sm text-chocolate/70">${esc(hint)}</p>` : ''}</div>`;
export const errorState = (message) => `<div class="m-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">${esc(message)}</div>`;

/* ---------- modal ---------- */
export function openModal({ title, body, size = 'max-w-lg', footer = '' }) {
    const previouslyFocused = document.activeElement;
    const overlay = document.createElement('div');
    overlay.className = 'fixed inset-0 z-50 flex items-end justify-center bg-espresso/60 p-0 sm:items-center sm:p-4';
    overlay.innerHTML = `<div class="flex max-h-[92vh] w-full ${size} flex-col rounded-t-2xl bg-white shadow-2xl sm:rounded-2xl" role="dialog" aria-modal="true" aria-label="${esc(title)}">
        <div class="flex items-center justify-between border-b border-chocolate/10 px-5 py-4"><h2 class="text-lg font-semibold">${esc(title)}</h2><button type="button" class="rounded p-1 text-chocolate/60 hover:bg-cream" data-close aria-label="Close"><svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M6 6l12 12M18 6L6 18"/></svg></button></div>
        <div class="overflow-y-auto px-5 py-4" data-modal-body>${body}</div>${footer ? `<div class="border-t border-chocolate/10 px-5 py-3" data-modal-footer>${footer}</div>` : ''}</div>`;
    document.body.append(overlay);
    document.body.classList.add('overflow-hidden');
    const close = () => {
        overlay.remove();
        document.body.classList.remove('overflow-hidden');
        document.removeEventListener('keydown', onKey);
        previouslyFocused?.focus?.();
    };
    const onKey = (e) => { if (e.key === 'Escape') close(); };
    document.addEventListener('keydown', onKey);
    overlay.addEventListener('mousedown', (e) => { if (e.target === overlay) close(); });
    overlay.querySelector('[data-close]').addEventListener('click', close);
    const first = overlay.querySelector('input,select,textarea,button:not([data-close])');
    first?.focus();
    return { el: overlay, body: overlay.querySelector('[data-modal-body]'), close };
}

export function confirmDialog(message, { confirmLabel = 'Confirm', danger = true } = {}) {
    return new Promise((resolve) => {
        const modal = openModal({
            title: 'Please confirm',
            size: 'max-w-md',
            body: `<p class="text-sm text-chocolate">${esc(message)}</p><div class="mt-5 flex justify-end gap-2"><button class="btn-ghost" data-cancel type="button">Cancel</button><button class="${danger ? 'btn-danger' : 'btn-primary'}" data-ok type="button">${esc(confirmLabel)}</button></div>`,
        });
        let answered = false;
        const done = (v) => { if (!answered) { answered = true; resolve(v); modal.close(); } };
        modal.el.querySelector('[data-ok]').addEventListener('click', () => done(true));
        modal.el.querySelector('[data-cancel]').addEventListener('click', () => done(false));
        modal.el.querySelector('[data-close]').addEventListener('click', () => done(false));
        modal.el.addEventListener('mousedown', (e) => { if (e.target === modal.el) done(false); });
    });
}

/* ---------- data helpers ---------- */
export async function fetchAll(path, params = {}) {
    const out = [];
    for (let page = 1; page <= 20; page++) {
        const query = new URLSearchParams({ ...params, per_page: 100, page });
        const { data } = await api(`${path}${path.includes('?') ? '&' : '?'}${query}`);
        if (Array.isArray(data)) return data;
        out.push(...data.data);
        if (page >= data.last_page) break;
    }
    return out;
}

/* ---------- forms ---------- */
function fieldHtml(f, value) {
    const id = `f-${f.name}`;
    const req = f.required ? 'required' : '';
    const common = `id="${id}" name="${esc(f.name)}" class="input" ${req} ${f.placeholder ? `placeholder="${esc(f.placeholder)}"` : ''}`;
    let control;
    switch (f.type) {
    case 'textarea':
        control = `<textarea ${common} rows="${f.rows || 3}">${esc(value ?? '')}</textarea>`;
        break;
    case 'select':
        control = `<select ${common}>${f.required ? '' : '<option value="">— None —</option>'}${(f.options || []).map((o) => `<option value="${esc(o.value)}" ${String(o.value) === String(value ?? '') ? 'selected' : ''}>${esc(o.label)}</option>`).join('')}</select>`;
        break;
    case 'checkbox':
        control = `<label class="flex items-center gap-2 text-sm"><input type="checkbox" id="${id}" name="${esc(f.name)}" class="h-4 w-4 rounded border-chocolate/30 accent-chocolate" ${value ? 'checked' : ''}> ${esc(f.checkboxLabel || f.label)}</label>`;
        break;
    case 'schedules':
        control = `<div data-schedules="${esc(f.name)}" class="space-y-2"></div><button type="button" class="btn-ghost btn-sm mt-2" data-add-schedule>+ Add weekly slot</button>`;
        break;
    default:
        control = `<input type="${f.type || 'text'}" ${common} ${f.min !== undefined ? `min="${f.min}"` : ''} ${f.step ? `step="${f.step}"` : ''} ${f.maxlength ? `maxlength="${f.maxlength}"` : ''} autocomplete="${f.autocomplete || 'off'}" value="${esc(value ?? '')}">`;
    }
    const label = f.type === 'checkbox' ? '' : `<label class="label" for="${id}">${esc(f.label)}${f.required ? ' <span class="text-red-600">*</span>' : ''}</label>`;
    return `<div class="${f.full === false ? '' : 'sm:col-span-2'}" data-field="${esc(f.name)}">${label}${control}${f.help ? `<p class="mt-1 text-xs text-chocolate/60">${esc(f.help)}</p>` : ''}<p class="mt-1 hidden text-xs text-red-700" data-error role="alert"></p></div>`;
}

function scheduleRow(row = {}) {
    return `<div class="flex flex-wrap items-center gap-2" data-schedule-row><select class="input !w-auto" data-k="day_of_week">${days.map((d, i) => `<option value="${i}" ${Number(row.day_of_week ?? 1) === i ? 'selected' : ''}>${d}</option>`).join('')}</select><input type="time" class="input !w-auto" data-k="starts_at" value="${esc(String(row.starts_at ?? '09:00').slice(0, 5))}" required><span class="text-sm">to</span><input type="time" class="input !w-auto" data-k="ends_at" value="${esc(String(row.ends_at ?? '10:00').slice(0, 5))}" required><button type="button" class="btn-danger btn-sm" data-remove-schedule aria-label="Remove slot">✕</button></div>`;
}

/**
 * Opens a validated form modal. fields: [{name,label,type,required,options|optionsLoader,...}]
 * onSubmit(payload) must return a promise; modal closes on success.
 */
export async function openForm({ title, fields, values = {}, submitLabel = 'Save', onSubmit, size = 'max-w-2xl' }) {
    const resolved = await Promise.all(fields.map(async (f) => (f.optionsLoader ? { ...f, options: await f.optionsLoader() } : f)));
    const modal = openModal({
        title,
        size,
        body: `<form novalidate class="grid gap-4 sm:grid-cols-2">${resolved.map((f) => fieldHtml(f, values[f.name])).join('')}
            <div class="sm:col-span-2 hidden rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800" data-form-error role="alert"></div>
            <div class="sm:col-span-2 flex justify-end gap-2 border-t border-chocolate/10 pt-4"><button type="button" class="btn-ghost" data-close-form>Cancel</button><button type="submit" class="btn-primary">${esc(submitLabel)}</button></div></form>`,
    });
    const form = modal.el.querySelector('form');
    modal.el.querySelector('[data-close-form]').addEventListener('click', modal.close);
    resolved.filter((f) => f.type === 'schedules').forEach((f) => {
        const box = form.querySelector(`[data-schedules="${f.name}"]`);
        (values[f.name] || []).forEach((row) => box.insertAdjacentHTML('beforeend', scheduleRow(row)));
    });
    on(form, 'click', '[data-add-schedule]', (e, btn) => btn.previousElementSibling.insertAdjacentHTML('beforeend', scheduleRow()));
    on(form, 'click', '[data-remove-schedule]', (e, btn) => btn.closest('[data-schedule-row]').remove());

    const showErrors = (errors, general) => {
        qsa('[data-error]', form).forEach((n) => { n.classList.add('hidden'); n.textContent = ''; });
        const banner = form.querySelector('[data-form-error]');
        banner.classList.add('hidden');
        let unmatched = general || '';
        Object.entries(errors || {}).forEach(([key, msgs]) => {
            const box = form.querySelector(`[data-field="${key.split('.')[0]}"] [data-error]`);
            if (box) { box.textContent = [].concat(msgs)[0]; box.classList.remove('hidden'); } else { unmatched = [].concat(msgs)[0]; }
        });
        if (unmatched) { banner.textContent = unmatched; banner.classList.remove('hidden'); }
    };

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const payload = {};
        const clientErrors = {};
        resolved.forEach((f) => {
            const el = form.elements[f.name];
            if (f.type === 'schedules') {
                payload[f.name] = qsa('[data-schedule-row]', form).map((row) => Object.fromEntries(qsa('[data-k]', row).map((i) => [i.dataset.k, i.dataset.k === 'day_of_week' ? Number(i.value) : i.value])));
                return;
            }
            if (!el) return;
            let v = f.type === 'checkbox' ? el.checked : el.value.trim?.() ?? el.value;
            if (f.required && (v === '' || v === null)) clientErrors[f.name] = `${f.label} is required.`;
            if (v === '' && !f.keepEmpty) v = f.omitIfEmpty ? undefined : null;
            if (v !== null && v !== undefined && v !== '') {
                if (f.type === 'number') v = Number(v);
                if (f.type === 'datetime-local') v = new Date(v).toISOString();
                if (f.type === 'select' && f.numeric) v = Number(v);
            }
            if (v !== undefined) payload[f.name] = v;
        });
        if (Object.keys(clientErrors).length) { showErrors(clientErrors); return; }
        showErrors({});
        const submit = form.querySelector('[type=submit]');
        submit.disabled = true;
        const label = submit.textContent;
        submit.textContent = 'Saving…';
        try {
            await onSubmit(payload);
            modal.close();
        } catch (err) {
            showErrors(err.errors, err.errors && Object.keys(err.errors).length ? '' : err.message);
        } finally {
            submit.disabled = false;
            submit.textContent = label;
        }
    });
    return modal;
}

/* ---------- tables ---------- */
export function renderTable(columns, rows, { rowAttrs = () => '' } = {}) {
    const head = columns.map((c) => `<th class="th ${c.cls || ''}">${esc(c.label)}</th>`).join('');
    const body = rows.map((row, i) => `<tr class="border-t border-chocolate/10 hover:bg-cream/50" data-row="${i}" ${rowAttrs(row)}>${columns.map((c) => `<td class="td ${c.cls || ''}">${c.html ? c.html(row) : esc(row[c.key] ?? '—')}</td>`).join('')}</tr>`).join('');
    return `<div class="overflow-x-auto"><table class="w-full min-w-[640px]"><thead class="bg-cream/60"><tr>${head}</tr></thead><tbody>${body}</tbody></table></div>`;
}

export function pagination(meta) {
    if (!meta || meta.last_page <= 1) return meta?.total !== undefined ? `<p class="px-4 py-3 text-xs text-chocolate/60">${num(meta.total)} record${meta.total === 1 ? '' : 's'}</p>` : '';
    return `<div class="flex items-center justify-between gap-3 border-t border-chocolate/10 px-4 py-3 text-sm"><span class="text-xs text-chocolate/60">Page ${meta.current_page} of ${meta.last_page} · ${num(meta.total)} records</span><div class="flex gap-2"><button class="btn-ghost btn-sm" data-page="${meta.current_page - 1}" ${meta.current_page <= 1 ? 'disabled' : ''}>Previous</button><button class="btn-ghost btn-sm" data-page="${meta.current_page + 1}" ${meta.current_page >= meta.last_page ? 'disabled' : ''}>Next</button></div></div>`;
}

export function pageHeader(title, subtitle = '', actions = '') {
    return `<div class="mb-6 flex flex-wrap items-end justify-between gap-3"><div><h1 class="text-2xl font-semibold tracking-tight">${esc(title)}</h1>${subtitle ? `<p class="mt-1 text-sm text-chocolate/70">${esc(subtitle)}</p>` : ''}</div><div class="flex flex-wrap gap-2" data-header-actions>${actions}</div></div>`;
}

export function statCard(label, value, hint = '', icon = '') {
    return `<div class="card p-5"><div class="flex items-start justify-between"><p class="text-xs font-semibold uppercase tracking-wide text-chocolate/60">${esc(label)}</p>${icon ? `<span class="text-gold">${icon}</span>` : ''}</div><p class="mt-2 text-3xl font-semibold tabular-nums">${esc(value)}</p>${hint ? `<p class="mt-1 text-xs text-chocolate/60">${esc(hint)}</p>` : ''}</div>`;
}

/**
 * Generic searchable, paginated list page.
 * cfg: {endpoint, columns, search, filters:[{name,label,options}], actions(row)->[{key,label,danger}], onAction(key,row,reload), create:{label,onClick(reload)}, empty:[title,hint], rowsOf}
 */
export function listPage(main, cfg) {
    const state = { page: 1, search: '', filters: {} };
    main.innerHTML = `${cfg.embedded ? '' : pageHeader(cfg.title, cfg.subtitle, cfg.create ? `<button class="btn-primary" data-create>${esc(cfg.create.label)}</button>` : '')}
        <div class="card overflow-hidden"><div class="flex flex-wrap items-center gap-3 border-b border-chocolate/10 p-4" data-toolbar>
        ${cfg.search ? `<input type="search" class="input !w-full sm:!w-72" placeholder="${esc(cfg.search)}" aria-label="Search" data-search>` : ''}
        ${(cfg.filters || []).map((f) => `<select class="input !w-auto" aria-label="${esc(f.label)}" data-filter="${esc(f.name)}"><option value="">${esc(f.label)}</option>${f.options.map((o) => `<option value="${esc(o.value)}">${esc(o.label)}</option>`).join('')}</select>`).join('')}
        </div><div data-list></div></div>`;
    const list = qs('[data-list]', main);
    let rows = [];

    async function load() {
        list.innerHTML = skeleton();
        try {
            const params = new URLSearchParams({ page: state.page, per_page: 15, ...(state.search ? { search: state.search } : {}) });
            Object.entries(state.filters).forEach(([k, v]) => v && params.set(k, v));
            const { data } = await api(`${cfg.endpoint}?${params}`);
            const meta = Array.isArray(data) ? null : data;
            rows = cfg.rowsOf ? cfg.rowsOf(data) : (Array.isArray(data) ? data : data.data);
            if (!rows.length) { list.innerHTML = emptyState(...(cfg.empty || ['Nothing here yet', 'Records will appear here once they exist.'])); return; }
            const columns = [...cfg.columns];
            if (cfg.actions) {
                columns.push({ label: 'Actions', cls: 'text-right', html: (row) => `<div class="flex flex-wrap justify-end gap-1.5">${cfg.actions(row).map((a) => `<button class="${a.danger ? 'btn-danger' : 'btn-ghost'} btn-sm" data-act="${esc(a.key)}">${esc(a.label)}</button>`).join('')}</div>` });
            }
            list.innerHTML = renderTable(columns, rows) + pagination(meta);
        } catch (err) {
            list.innerHTML = errorState(err.message);
        }
    }
    const reload = () => load();
    on(list, 'click', '[data-page]', (e, btn) => { state.page = Number(btn.dataset.page); load(); });
    on(list, 'click', '[data-act]', async (e, btn) => {
        const row = rows[Number(btn.closest('[data-row]').dataset.row)];
        try { await cfg.onAction(btn.dataset.act, row, reload); } catch (err) { toast(err.message, 'error'); }
    });
    let timer;
    qs('[data-search]', main)?.addEventListener('input', (e) => { clearTimeout(timer); timer = setTimeout(() => { state.search = e.target.value.trim(); state.page = 1; load(); }, 300); });
    on(main, 'change', '[data-filter]', (e, sel) => { state.filters[sel.dataset.filter] = sel.value; state.page = 1; load(); });
    qs('[data-create]', main)?.addEventListener('click', () => cfg.create.onClick(reload));
    load();
    return { reload };
}
