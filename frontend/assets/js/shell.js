// Application shell: responsive sidebar, top bar, notifications and sign-out.
import { api, esc, fmtDateTime, on, qs, toast, rolePages, json } from './core.js';

const icon = (d) => `<svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="${d}"/></svg>`;
const I = {
    home: 'M3 11l9-8 9 8M5 9.5V20h5v-6h4v6h5V9.5',
    users: 'M16 19v-1a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v1M9.5 10a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7zM21 19v-1a4 4 0 0 0-3-3.9M16 3.1a3.5 3.5 0 0 1 0 6.8',
    teacher: 'M12 3l10 5-10 5L2 8l10-5zM6 10.5V16c0 1.5 2.7 3 6 3s6-1.5 6-3v-5.5',
    book: 'M4 5a2 2 0 0 1 2-2h13v16H6a2 2 0 0 0-2 2V5zM19 19v2H6',
    layers: 'M12 3l9 5-9 5-9-5 9-5zM3 13l9 5 9-5M3 17.5l9 5 9-5',
    link: 'M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1',
    cash: 'M3 7h18v10H3zM12 14a2 2 0 1 0 0-4 2 2 0 0 0 0 4zM7 10v.01M17 14v.01',
    award: 'M12 15a6 6 0 1 0 0-12 6 6 0 0 0 0 12zM8.5 14l-1.5 7 5-3 5 3-1.5-7',
    bell: 'M18 8a6 6 0 1 0-12 0c0 7-3 8-3 8h18s-3-1-3-8M13.7 20a2 2 0 0 1-3.4 0',
    chart: 'M4 20V10M10 20V4M16 20v-7M22 20H2',
    gear: 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z',
    calendar: 'M3 6a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6zM16 2v4M8 2v4M3 10h18',
    task: 'M9 11l3 3 8-8M20 12v7a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h9',
    quiz: 'M9 9a3 3 0 1 1 4.5 2.6c-.9.5-1.5 1.2-1.5 2.4M12 18v.01M3 12a9 9 0 1 0 18 0 9 9 0 0 0-18 0z',
    megaphone: 'M3 11v2a1 1 0 0 0 1 1h2l5 4V6L6 10H4a1 1 0 0 0-1 1zM15 8.5a5 5 0 0 1 0 7M18 6a8.5 8.5 0 0 1 0 12',
    user: 'M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2M12 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8z',
    results: 'M9 17v-6M13 17V7M17 17v-3M5 21h14a2 2 0 0 0 2-2V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2z',
};

export const navs = {
    admin: [
        ['Overview', [['admin-dashboard', 'Dashboard', 'home', '/admin/dashboard.html'], ['admin-reports', 'Reports', 'chart', '/admin/reports.html']]],
        ['People', [['admin-students', 'Students', 'users', '/admin/students.html'], ['admin-trainers', 'Trainers', 'teacher', '/admin/trainers.html']]],
        ['Academics', [['admin-courses', 'Courses', 'book', '/admin/courses.html'], ['admin-batches', 'Batches', 'layers', '/admin/batches.html'], ['admin-enrollments', 'Enrollments', 'link', '/admin/enrollments.html'], ['admin-approvals', 'Result approvals', 'results', '/admin/approvals.html'], ['admin-certificates', 'Certificates', 'award', '/admin/certificates.html']]],
        ['Operations', [['admin-fees', 'Fees & payments', 'cash', '/admin/fees.html'], ['admin-announcements', 'Announcements', 'megaphone', '/admin/announcements.html'], ['admin-settings', 'Settings & audit', 'gear', '/admin/settings.html']]],
    ],
    trainer: [
        ['Teaching', [['trainer-dashboard', 'Dashboard', 'home', '/trainer/dashboard.html'], ['trainer-students', 'My students', 'users', '/trainer/students.html'], ['trainer-attendance', 'Attendance', 'calendar', '/trainer/attendance.html']]],
        ['Content', [['trainer-resources', 'Learning materials', 'book', '/trainer/resources.html'], ['trainer-assignments', 'Assignments', 'task', '/trainer/assignments.html'], ['trainer-quizzes', 'Quizzes', 'quiz', '/trainer/quizzes.html'], ['trainer-announcements', 'Announcements', 'megaphone', '/trainer/announcements.html']]],
    ],
    student: [
        ['Learning', [['student-dashboard', 'Dashboard', 'home', '/student/dashboard.html'], ['student-courses', 'My courses', 'book', '/student/courses.html'], ['student-resources', 'Learning materials', 'layers', '/student/learning-resources.html'], ['student-assignments', 'Assignments', 'task', '/student/assignments.html'], ['student-quizzes', 'Quizzes', 'quiz', '/student/quizzes.html']]],
        ['Progress', [['student-attendance', 'Attendance', 'calendar', '/student/attendance.html'], ['student-results', 'Results', 'results', '/student/results.html'], ['student-certificates', 'Certificates', 'award', '/student/certificates.html'], ['student-announcements', 'Announcements', 'megaphone', '/student/announcements.html']]],
    ],
};
const profileLinks = { admin: '/admin/profile.html', trainer: '/trainer/profile.html', student: '/student/profile.html' };
const roleLabel = { admin: 'Administrator', trainer: 'Trainer', student: 'Student' };

export function buildShell(root, role, pageKey, user) {
    const nav = navs[role].map(([group, items]) => `<p class="mb-1 mt-5 px-3 text-[11px] font-semibold uppercase tracking-[0.18em] text-gold/70">${esc(group)}</p>${items.map(([key, label, ic, href]) => `<a href="${href}" ${key === pageKey ? 'aria-current="page"' : ''} class="group flex items-center gap-3 rounded-lg px-3 py-2 text-sm transition ${key === pageKey ? 'bg-gold/15 font-semibold text-gold' : 'text-cream/80 hover:bg-white/5 hover:text-cream'}">${icon(I[ic])}<span class="flex-1">${esc(label)}</span>${key === 'admin-approvals' ? '<span class="hidden min-w-5 rounded-full bg-gold px-1.5 text-center text-[10px] font-bold leading-5 text-espresso" data-approval-count></span>' : ''}</a>`).join('')}`).join('');
    const initials = user.name.split(/\s+/).map((p) => p[0]).slice(0, 2).join('').toUpperCase();

    root.innerHTML = `<a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-2 focus:top-2 focus:z-[200] focus:rounded focus:bg-gold focus:px-3 focus:py-2">Skip to content</a>
    <div class="min-h-screen lg:grid lg:grid-cols-[17rem_1fr]">
        <div class="fixed inset-0 z-30 hidden bg-espresso/60 lg:hidden" data-scrim></div>
        <aside class="fixed inset-y-0 left-0 z-40 flex w-72 -translate-x-full flex-col bg-espresso text-cream transition-transform lg:sticky lg:top-0 lg:h-screen lg:w-auto lg:translate-x-0" data-sidebar aria-label="Main navigation">
            <a href="${rolePages[role]}" class="flex items-center gap-3 border-b border-white/10 px-5 py-5"><span class="flex h-9 w-9 items-center justify-center rounded-lg bg-gold font-extrabold text-espresso">SZ</span><span class="leading-tight"><span class="block text-sm font-bold tracking-wide">SZ IT Solutions</span><span class="block text-[11px] uppercase tracking-[0.2em] text-gold/80">Learning Management</span></span></a>
            <nav class="flex-1 overflow-y-auto px-3 pb-6">${nav}</nav>
            <div class="border-t border-white/10 p-3"><a href="${profileLinks[role]}" class="flex items-center gap-3 rounded-lg px-3 py-2 hover:bg-white/5"><span class="flex h-9 w-9 items-center justify-center rounded-full bg-chocolate text-sm font-semibold text-gold">${esc(initials)}</span><span class="min-w-0 leading-tight"><span class="block truncate text-sm font-medium">${esc(user.name)}</span><span class="block text-xs text-cream/60">${roleLabel[role]}</span></span></a>
            <button class="mt-1 w-full rounded-lg px-3 py-2 text-left text-sm text-cream/70 hover:bg-white/5 hover:text-cream" data-logout>Sign out</button></div>
        </aside>
        <div class="min-w-0">
            <header class="sticky top-0 z-20 flex items-center justify-between gap-3 border-b border-chocolate/10 bg-cream/90 px-4 py-3 backdrop-blur sm:px-8">
                <button class="rounded-lg p-2 hover:bg-white lg:hidden" data-menu aria-label="Open menu"><svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M4 6h16M4 12h16M4 18h16"/></svg></button>
                <p class="hidden text-sm text-chocolate/70 sm:block">Welcome back, <strong class="font-semibold text-espresso">${esc(user.name.split(' ')[0])}</strong></p>
                <div class="relative ml-auto"><button class="relative rounded-lg p-2 hover:bg-white" data-bell aria-label="Notifications" aria-expanded="false">${icon(I.bell)}<span class="absolute right-1 top-1 hidden h-4 min-w-4 rounded-full bg-gold px-1 text-[10px] font-bold leading-4 text-espresso" data-bell-count></span></button>
                <div class="absolute right-0 mt-2 hidden w-80 max-w-[calc(100vw-2rem)] rounded-xl border border-chocolate/10 bg-white shadow-xl" data-bell-panel></div></div>
            </header>
            <main id="main" class="mx-auto w-full max-w-7xl px-4 py-6 sm:px-8 sm:py-8" tabindex="-1"></main>
        </div>
    </div>`;

    const sidebar = qs('[data-sidebar]', root);
    const scrim = qs('[data-scrim]', root);
    const toggle = (open) => { sidebar.classList.toggle('-translate-x-full', !open); scrim.classList.toggle('hidden', !open); };
    qs('[data-menu]', root).addEventListener('click', () => toggle(true));
    scrim.addEventListener('click', () => toggle(false));
    qs('[data-logout]', root).addEventListener('click', async () => {
        try { await api('/api/logout', { method: 'POST', body: '{}' }); } catch { /* session already gone */ }
        window.location.replace('/login.html');
    });
    setupNotifications(root);
    if (role === 'admin') setupApprovalCount(root);

    return qs('#main', root);
}

function setupApprovalCount(root) {
    const badge = qs('[data-approval-count]', root);
    const load = async () => {
        try {
            const { data } = await api('/api/admin/final-results/pending-count');
            badge.textContent = data.count > 99 ? '99+' : String(data.count);
            badge.classList.toggle('hidden', data.count === 0);
        } catch (err) {
            toast(err.message, 'error');
        }
    };
    load();
    setInterval(load, 60000);
}

function setupNotifications(root) {
    const bell = qs('[data-bell]', root);
    const panel = qs('[data-bell-panel]', root);
    const count = qs('[data-bell-count]', root);
    let items = [];

    const render = () => {
        const unread = items.filter((n) => !n.read_at).length;
        count.textContent = unread > 9 ? '9+' : String(unread);
        count.classList.toggle('hidden', unread === 0);
        panel.innerHTML = `<div class="flex items-center justify-between border-b border-chocolate/10 px-4 py-3"><p class="text-sm font-semibold">Notifications</p><button class="text-xs font-semibold text-chocolate underline" data-read-all>Mark all read</button></div>
        <ul class="max-h-80 divide-y divide-chocolate/10 overflow-y-auto">${items.length ? items.map((n) => {
        const d = JSON.parse(n.data || '{}');
        return `<li><button class="block w-full px-4 py-3 text-left hover:bg-cream/60 ${n.read_at ? '' : 'bg-gold/10'}" data-read="${esc(n.id)}"><span class="block text-sm font-medium">${esc(d.title || 'Notification')}</span><span class="block text-xs text-chocolate/70">${esc(d.message || '')}</span><span class="mt-1 block text-[11px] text-chocolate/50">${esc(fmtDateTime(n.created_at))}</span></button></li>`;
    }).join('') : '<li class="px-4 py-8 text-center text-sm text-chocolate/60">You are all caught up.</li>'}</ul>`;
    };
    const load = async () => {
        try { items = (await api('/api/notifications?per_page=10')).data.data; render(); } catch { /* non-critical */ }
    };
    bell.addEventListener('click', () => {
        const open = panel.classList.toggle('hidden') === false;
        bell.setAttribute('aria-expanded', String(open));
    });
    document.addEventListener('click', (e) => { if (!root.querySelector('[data-bell]').parentElement.contains(e.target)) panel.classList.add('hidden'); });
    on(panel, 'click', '[data-read]', async (e, btn) => {
        try { await api(`/api/notifications/${btn.dataset.read}/read`, { method: 'POST', body: '{}' }); await load(); } catch (err) { toast(err.message, 'error'); }
    });
    on(panel, 'click', '[data-read-all]', async () => {
        try { await api('/api/notifications/read-all', { method: 'POST', body: json({}) }); await load(); } catch (err) { toast(err.message, 'error'); }
    });
    load();
    setInterval(load, 60000);
}
