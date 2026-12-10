import { api, esc, json, qs, rolePages, toast } from './core.js';
import { buildShell } from './shell.js';
import { adminPages } from './pages-admin.js';
import { trainerPages } from './pages-trainer.js';
import { studentPages } from './pages-student.js';
import { profilePage } from './pages-common.js';

const pages = { ...adminPages, ...trainerPages, ...studentPages };
const root = document.documentElement;

async function boot() {
    const { role, page } = root.dataset;
    if (page === 'login') return initLogin();
    if (page === 'index') return initIndex();
    if (page === 'certificate') return initCertificate();
    if (!role) return;

    const app = qs('#app');
    app.innerHTML = '<div class="flex min-h-screen items-center justify-center"><div class="h-8 w-8 animate-spin rounded-full border-4 border-gold border-t-transparent" role="status" aria-label="Loading"></div></div>';
    let user;
    try {
        ({ data: user } = await api('/api/user'));
    } catch {
        window.location.replace('/login.html');
        return;
    }
    if (user.role !== role) { window.location.replace(rolePages[user.role] || '/login.html'); return; }

    const main = buildShell(app, role, page === `${role}-profile` ? '' : page, user);
    try {
        if (page === `${role}-profile`) await profilePage({ main, role, user });
        else if (pages[page]) await pages[page]({ main, user, role });
        else main.innerHTML = '<p class="py-20 text-center text-chocolate/70">This page does not exist.</p>';
    } catch (e) {
        main.innerHTML = `<div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">${esc(e.message)}</div>`;
    }
    document.title = `${(qs('h1', main)?.textContent || 'Dashboard')} | SZ IT Solutions LMS`;
}

async function initIndex() {
    try {
        const { data: user } = await api('/api/user');
        qsAll('[data-auth-link]').forEach((a) => { a.href = rolePages[user.role] || '/login.html'; a.textContent = 'Open my dashboard'; });
    } catch { /* anonymous visitor */ }
}
const qsAll = (s) => [...document.querySelectorAll(s)];

function initLogin() {
    const form = qs('#login-form');
    const notice = qs('#notice');
    const show = (msg) => { notice.textContent = msg; notice.className = 'mt-6 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800'; };
    api('/api/user').then(({ data }) => window.location.replace(rolePages[data.role] || '/login.html')).catch(() => {});
    qs('[data-toggle-pw]')?.addEventListener('click', (e) => {
        const input = qs('#password'); const hidden = input.type === 'password';
        input.type = hidden ? 'text' : 'password'; e.currentTarget.textContent = hidden ? 'Hide' : 'Show';
    });
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const button = form.querySelector('button[type="submit"]');
        const email = form.elements.email.value.trim(); const password = form.elements.password.value;
        if (!email || !password) { show('Enter your email and password.'); return; }
        button.disabled = true; button.textContent = 'Signing in…'; notice.className = 'hidden';
        try {
            await api('/sanctum/csrf-cookie');
            const { data: user } = await api('/api/login', { method: 'POST', body: json({ email, password }) });
            window.location.assign(rolePages[user.role] || '/login.html');
        } catch (error) {
            show(error.status === 429 ? 'Too many attempts. Please wait a minute and try again.' : error.message);
            button.disabled = false; button.textContent = 'Sign in';
        }
    });
}

async function initCertificate() {
    const box = qs('#certificate');
    const params = new URLSearchParams(window.location.search);
    const id = (params.get('id') || '').trim();
    qs('#verify-form')?.addEventListener('submit', (e) => {
        e.preventDefault();
        const value = qs('#verify-id').value.trim();
        if (value) window.location.search = `?id=${encodeURIComponent(value)}`;
    });
    if (!id) { box.innerHTML = '<p class="text-center text-chocolate/70">Enter a certificate ID above to verify it.</p>'; return; }
    qs('#verify-id').value = id;
    try {
        const { data } = await api(`/api/certificates/verify?identifier=${encodeURIComponent(id)}`);
        const issued = new Date(data.issued_at).toLocaleDateString(undefined, { year: 'numeric', month: 'long', day: 'numeric' });
        box.innerHTML = `<div class="mx-auto max-w-3xl rounded-2xl border-[10px] border-double border-gold bg-white p-8 text-center shadow-xl sm:p-14" data-cert>
            <p class="text-xs font-bold uppercase tracking-[0.35em] text-gold">SZ IT Solutions</p>
            <h1 class="mt-4 text-3xl font-semibold tracking-tight sm:text-5xl">Certificate of Completion</h1>
            <p class="mt-8 text-sm text-chocolate/70">This is to certify that</p>
            <p class="mt-3 border-b border-gold/60 pb-3 text-3xl font-semibold sm:text-4xl">${esc(data.student_name)}</p>
            <p class="mt-6 text-sm text-chocolate/70">has successfully completed the course</p>
            <p class="mt-2 text-xl font-semibold sm:text-2xl">${esc(data.course_title ?? 'Course')}</p>
            <div class="mt-10 flex flex-wrap items-end justify-between gap-4 text-left text-sm"><div><p class="text-chocolate/60">Date of issue</p><p class="font-semibold">${esc(issued)}</p></div><div class="text-right"><p class="text-chocolate/60">Certificate ID</p><p class="font-mono font-semibold">${esc(data.identifier)}</p></div></div>
            <p class="mt-8 inline-flex items-center gap-2 rounded-full bg-emerald-100 px-4 py-1 text-xs font-semibold text-emerald-800">✓ Verified authentic</p></div>
            <div class="mt-6 text-center print:hidden"><button class="btn-primary" id="print-cert">Print / Save as PDF</button></div>`;
        qs('#print-cert').addEventListener('click', () => window.print());
    } catch (e) {
        box.innerHTML = `<div class="mx-auto max-w-lg rounded-xl border border-red-200 bg-red-50 p-6 text-center text-red-800" role="alert"><p class="font-semibold">Certificate not found</p><p class="mt-1 text-sm">${e.status === 404 ? 'No valid certificate matches this ID. It may be mistyped or revoked.' : esc(e.message)}</p></div>`;
    }
}

boot();
