import '../css/app.css';

const rolePages = {
    admin: '/admin/dashboard.html',
    trainer: '/trainer/dashboard.html',
    student: '/student/dashboard.html',
};

const readCookie = (name) => {
    const cookie = document.cookie.split('; ').find((item) => item.startsWith(`${name}=`));
    return cookie ? decodeURIComponent(cookie.slice(name.length + 1)) : '';
};

async function api(path, options = {}) {
    const headers = new Headers(options.headers || {});
    headers.set('Accept', 'application/json');
    if (options.body) headers.set('Content-Type', 'application/json');
    const xsrfToken = readCookie('XSRF-TOKEN');
    if (xsrfToken) headers.set('X-XSRF-TOKEN', xsrfToken);

    const response = await fetch(path, {
        ...options,
        headers,
        credentials: 'same-origin',
    });

    if (response.status === 204) return null;
    const result = await response.json().catch(() => ({}));
    if (!response.ok) {
        const validationMessage = result.errors
            ? Object.values(result.errors).flat()[0]
            : result.message;
        throw new Error(validationMessage || 'The request could not be completed.');
    }

    return result;
}

function showNotice(message, isError = false) {
    const notice = document.querySelector('#notice');
    if (!notice) return;
    notice.textContent = message;
    notice.classList.remove('hidden', 'border-red-300', 'bg-red-50', 'text-red-800', 'border-gold/40', 'bg-white');
    notice.classList.add(...(isError
        ? ['border-red-300', 'bg-red-50', 'text-red-800']
        : ['border-gold/40', 'bg-white', 'text-chocolate']));
}

function escapeHtml(value = '') {
    return String(value).replace(/[&<>"']/g, (char) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    })[char]);
}

function safeDriveUrl(value) {
    try {
        const url = new URL(value);
        if (url.protocol === 'https:' && ['drive.google.com', 'docs.google.com'].includes(url.hostname)) {
            return url.href;
        }
    } catch {
        return null;
    }

    return null;
}

function renderTable(items, columns, emptyMessage) {
    if (!items.length) return `<p class="text-sm text-chocolate/70">${escapeHtml(emptyMessage)}</p>`;

    const headings = columns.map(([, title]) => `<th class="px-3 py-2 text-left text-xs font-semibold uppercase tracking-wide text-chocolate/70">${escapeHtml(title)}</th>`).join('');
    const rows = items.map((item) => `<tr class="border-t border-cream">${columns.map(([key]) => `<td class="px-3 py-3 text-sm">${escapeHtml(item[key] ?? '')}</td>`).join('')}</tr>`).join('');
    return `<div class="overflow-x-auto"><table class="w-full min-w-[380px]"><thead><tr>${headings}</tr></thead><tbody>${rows}</tbody></table></div>`;
}

async function routeUser() {
    try {
        const { data: user } = await api('/api/user');
        if (rolePages[user.role]) window.location.replace(rolePages[user.role]);
    } catch {
        window.location.replace('/login.html');
    }
}

async function handleLogin() {
    const form = document.querySelector('#login-form');
    if (!form) return;
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const button = form.querySelector('button[type="submit"]');
        button.disabled = true;
        try {
            await api('/sanctum/csrf-cookie');
            const formData = new FormData(form);
            const { data: user } = await api('/api/login', {
                method: 'POST',
                body: JSON.stringify({
                    email: formData.get('email'),
                    password: formData.get('password'),
                }),
            });
            window.location.assign(rolePages[user.role] || '/login.html');
        } catch (error) {
            showNotice(error.message, true);
        } finally {
            button.disabled = false;
        }
    });
}

async function verifyRole(role) {
    try {
        const { data: user } = await api('/api/user');
        if (user.role !== role || !rolePages[user.role]) {
            window.location.replace(rolePages[user.role] || '/login.html');
            return null;
        }
        document.querySelectorAll('[data-user-name]').forEach((el) => { el.textContent = user.name; });
        return user;
    } catch {
        window.location.replace('/login.html');
        return null;
    }
}

async function loadAdminDashboard() {
    if (!await verifyRole('admin')) return;
    try {
        const [summary, students, trainers, courses] = await Promise.all([
            api('/api/admin/dashboard'),
            api('/api/admin/students'),
            api('/api/admin/trainers'),
            api('/api/admin/courses'),
        ]);
        const metrics = [
            ['Students', summary.data.students],
            ['Trainers', summary.data.trainers],
            ['Courses', summary.data.courses],
            ['Batches', summary.data.batches],
            ['Enrollments', summary.data.enrollments],
        ];
        document.querySelector('#metrics').innerHTML = metrics.map(([label, count]) => `
            <article class="rounded-xl border border-gold/30 bg-white p-5 shadow-sm">
                <h2 class="text-sm font-medium text-chocolate">${escapeHtml(label)}</h2>
                <p class="mt-3 text-3xl font-semibold">${Number(count)}</p>
            </article>`).join('');
        document.querySelector('#students').innerHTML = renderTable(students.data, [['name', 'Name'], ['email', 'Email'], ['status', 'Status']], 'No students found.');
        document.querySelector('#trainers').innerHTML = renderTable(trainers.data, [['name', 'Name'], ['email', 'Email'], ['status', 'Status']], 'No trainers found.');
        document.querySelector('#course-list').innerHTML = renderTable(courses.data, [['title', 'Course'], ['status', 'Status'], ['duration_hours', 'Hours']], 'No courses found.');
    } catch (error) {
        showNotice(error.message, true);
    }
}

async function loadTrainerDashboard() {
    if (!await verifyRole('trainer')) return;
    try {
        const { data } = await api('/api/trainer/dashboard');
        const container = document.querySelector('#batch-list');
        if (!data.batches.length) {
            container.innerHTML = '<p class="rounded-xl border border-gold/30 bg-white p-5 text-sm text-chocolate">No batches are currently assigned to you.</p>';
            return;
        }
        container.innerHTML = data.batches.map((batch) => `
            <article class="rounded-xl border border-gold/30 bg-white p-5 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wide text-gold">${escapeHtml(batch.course?.title || 'Course')}</p>
                <h2 class="mt-2 text-lg font-semibold">${escapeHtml(batch.name)}</h2>
                <p class="mt-3 text-sm text-chocolate">${Number(batch.enrollments_count)} active students</p>
                <p class="mt-1 text-sm text-chocolate">${escapeHtml(batch.starts_at || 'Schedule not set')}</p>
            </article>`).join('');
    } catch (error) {
        showNotice(error.message, true);
    }
}

async function loadStudentDashboard() {
    if (!await verifyRole('student')) return;
    try {
        const { data } = await api('/api/student/dashboard');
        const container = document.querySelector('#enrollment-list');
        if (!data.enrollments.length) {
            container.innerHTML = '<p class="rounded-xl border border-gold/30 bg-white p-5 text-sm text-chocolate">You do not have an active enrollment yet. Contact your administrator for assistance.</p>';
            return;
        }
        container.innerHTML = data.enrollments.map((enrollment) => {
            const course = enrollment.batch?.course;
            const resources = enrollment.batch?.resources || [];
            const links = resources.map((resource) => {
                const url = safeDriveUrl(resource.drive_url);
                const title = escapeHtml(resource.title);
                return `<li>${url
                    ? `<a class="break-words text-sm text-chocolate underline decoration-gold underline-offset-4 hover:text-espresso" href="${escapeHtml(url)}" target="_blank" rel="noopener noreferrer">${title}</a>`
                    : `<span class="text-sm">${title} (link unavailable)</span>`}</li>`;
            }).join('');
            return `<article class="rounded-xl border border-gold/30 bg-white p-5 shadow-sm">
                <p class="text-xs font-semibold uppercase tracking-wide text-gold">${escapeHtml(enrollment.batch?.name || 'Batch')}</p>
                <h2 class="mt-2 text-lg font-semibold">${escapeHtml(course?.title || 'Course')}</h2>
                <p class="mt-2 text-sm text-chocolate">${escapeHtml(course?.description || 'Course description will appear here.')}</p>
                <h3 class="mt-5 text-sm font-semibold">Learning resources</h3>
                ${links ? `<ul class="mt-2 space-y-2">${links}</ul><p class="mt-3 text-xs text-chocolate/70">Google Drive access depends on the owner’s sharing permissions.</p>` : '<p class="mt-2 text-sm text-chocolate/70">No published resources yet.</p>'}
            </article>`;
        }).join('');
    } catch (error) {
        showNotice(error.message, true);
    }
}

function handleLogout() {
    document.querySelectorAll('[data-logout]').forEach((button) => {
        button.addEventListener('click', async () => {
            button.disabled = true;
            try {
                await api('/api/logout', { method: 'POST', body: '{}' });
                window.location.assign('/login.html');
            } catch (error) {
                showNotice(error.message, true);
                button.disabled = false;
            }
        });
    });
}

handleLogin();
handleLogout();

const role = document.documentElement.dataset.role;
if (role === 'admin') loadAdminDashboard();
if (role === 'trainer') loadTrainerDashboard();
if (role === 'student') loadStudentDashboard();
if (document.body.dataset.landing === 'true') routeUser();
