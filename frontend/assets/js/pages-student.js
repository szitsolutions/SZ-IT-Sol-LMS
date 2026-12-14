import { api, badge, emptyState, errorState, esc, fmtDate, fmtDateTime, json, listPage, num, on, openForm, openModal, pageHeader, pct, progressBar, qs, qsa, renderTable, safeUrl, skeleton, statCard, toast } from './core.js';
import { donut } from './charts.js';

const typeLabel = { video: 'Video', document: 'Document', presentation: 'Slides', link: 'Link', other: 'Resource' };
const resourceRow = (r) => `<li class="flex items-start gap-3 py-3"><input type="checkbox" class="mt-1 h-4 w-4 accent-chocolate" data-done="${r.id}" ${r.completed ? 'checked' : ''} aria-label="Mark ${esc(r.title)} as completed"><div class="min-w-0 flex-1"><p class="text-sm font-medium ${r.completed ? 'text-chocolate/60 line-through' : ''}">${esc(r.title)} <span class="ml-1 rounded bg-cream px-1.5 py-0.5 text-[11px] font-semibold text-chocolate">${esc(typeLabel[r.resource_type] ?? 'Resource')}</span></p>${r.description ? `<p class="text-xs text-chocolate/60">${esc(r.description)}</p>` : ''}</div>${safeUrl(r.drive_url) ? `<a class="btn-ghost btn-sm shrink-0" target="_blank" rel="noopener noreferrer" href="${esc(safeUrl(r.drive_url))}">Open</a>` : ''}</li>`;

function bindCompletion(root, reload) {
    on(root, 'change', '[data-done]', async (e, box) => {
        box.disabled = true;
        try {
            await api(`/api/student/resources/${box.dataset.done}/complete`, { method: box.checked ? 'POST' : 'DELETE', ...(box.checked ? { body: '{}' } : {}) });
            reload();
        } catch (err) { toast(err.message, 'error'); box.checked = !box.checked; box.disabled = false; }
    });
}

export const studentPages = {
    async 'student-dashboard'({ main, user }) {
        main.innerHTML = pageHeader('Dashboard', 'Your learning at a glance.') + skeleton(6);
        try {
            const [{ data: d }, { data: courses }, { data: asg }, { data: ann }] = await Promise.all([
                api('/api/student/dashboard'), api('/api/student/resources'), api('/api/student/assignments?per_page=50'), api('/api/student/announcements?per_page=3'),
            ]);
            const s = d.stats;
            const due = asg.data.filter((a) => !a.submissions?.length && new Date(a.due_at) > new Date()).sort((a, b) => new Date(a.due_at) - new Date(b.due_at)).slice(0, 5);
            main.innerHTML = pageHeader('Dashboard', `Hello ${user.name.split(' ')[0]} — here is where you stand.`) + `
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
                ${statCard('Courses', num(s.courses), 'Active enrollments')}${statCard('To do', num(s.pending_assignments), 'Assignments due')}${statCard('Attendance', pct(s.attendance_percentage))}${statCard('Average grade', pct(s.average_grade))}${statCard('Open quizzes', num(s.open_quizzes))}
            </div>
            <div class="mt-6 grid gap-6 lg:grid-cols-3">
                <section class="card p-5 lg:col-span-2"><div class="mb-4 flex items-center justify-between"><h2 class="font-semibold">My courses</h2><a class="text-sm underline" href="/student/courses.html">View all</a></div>
                ${courses.length ? `<div class="space-y-4">${courses.map((c) => `<div><div class="mb-1 flex justify-between text-sm"><span class="font-medium">${esc(c.course ?? c.batch)}</span><span class="text-chocolate/60">${esc(c.batch)}</span></div>${progressBar(c.progress)}</div>`).join('')}</div>` : emptyState('Not enrolled yet', 'Your courses will appear here once you are enrolled in a batch.')}</section>
                <section class="card p-5"><h2 class="mb-4 font-semibold">Upcoming deadlines</h2>${due.length ? `<ul class="divide-y divide-chocolate/10">${due.map((a) => `<li class="py-2.5 text-sm"><p class="font-medium">${esc(a.title)}</p><p class="text-xs text-chocolate/60">Due ${esc(fmtDateTime(a.due_at))}</p></li>`).join('')}</ul>` : '<p class="py-6 text-center text-sm text-chocolate/60">Nothing due. Nice work!</p>'}</section>
            </div>
            <section class="card mt-6 p-5"><div class="mb-4 flex items-center justify-between"><h2 class="font-semibold">Latest announcements</h2><a class="text-sm underline" href="/student/announcements.html">View all</a></div>
            ${ann.data.length ? `<ul class="divide-y divide-chocolate/10">${ann.data.map((a) => `<li class="py-3"><p class="font-medium">${esc(a.title)}</p><p class="line-clamp-2 text-sm text-chocolate/70">${esc(a.body)}</p><p class="mt-1 text-xs text-chocolate/50">${esc(fmtDate(a.published_at))}</p></li>`).join('')}</ul>` : '<p class="py-6 text-center text-sm text-chocolate/60">No announcements yet.</p>'}</section>`;
        } catch (e) { main.innerHTML = pageHeader('Dashboard') + errorState(e.message); }
    },

    async 'student-courses'({ main }) {
        main.innerHTML = pageHeader('My courses', 'Everything you are enrolled in.') + skeleton(4);
        try {
            const [{ data: dash }, { data: courses }] = await Promise.all([api('/api/student/dashboard'), api('/api/student/resources')]);
            const progress = Object.fromEntries(courses.map((c) => [c.batch_id, c]));
            main.innerHTML = pageHeader('My courses', 'Everything you are enrolled in.') + (dash.enrollments.length ? `<div class="grid gap-5 md:grid-cols-2">${dash.enrollments.map((en) => {
                const c = progress[en.batch_id];
                return `<article class="card flex flex-col p-5"><p class="text-xs font-semibold uppercase tracking-wide text-gold">${esc(en.batch?.name ?? '')}</p><h2 class="mt-1 text-lg font-semibold">${esc(en.batch?.course?.title ?? 'Course')}</h2><p class="mt-2 line-clamp-3 text-sm text-chocolate/70">${esc(en.batch?.course?.description ?? 'No description provided.')}</p>
                <div class="mt-4">${progressBar(c?.progress ?? 0)}<p class="mt-1 text-xs text-chocolate/60">${c?.resources.filter((r) => r.completed).length ?? 0} of ${c?.resources.length ?? 0} materials completed · enrolled ${esc(fmtDate(en.enrolled_at))}</p></div>
                <a class="btn-primary mt-4 self-start" href="/student/learning-resources.html">Open materials</a></article>`;
            }).join('')}</div>` : `<div class="card">${emptyState('You are not enrolled in any course yet', 'Please contact the administration to be enrolled.')}</div>`);
        } catch (e) { main.innerHTML = pageHeader('My courses') + errorState(e.message); }
    },

    async 'student-resources'({ main }) {
        const draw = async () => {
            main.innerHTML = pageHeader('Learning materials', 'Videos, documents and links from your trainers. Tick items off as you finish them.') + `<div data-body>${skeleton(5)}</div>`;
            try {
                const { data } = await api('/api/student/resources');
                qs('[data-body]', main).innerHTML = data.length ? data.map((c) => `<section class="card mb-5 overflow-hidden"><div class="flex flex-wrap items-center justify-between gap-3 border-b border-chocolate/10 px-5 py-4"><div><h2 class="font-semibold">${esc(c.course ?? c.batch)}</h2><p class="text-xs text-chocolate/60">${esc(c.batch)}</p></div><div class="w-48">${progressBar(c.progress)}</div></div>${c.resources.length ? `<ul class="divide-y divide-chocolate/10 px-5">${c.resources.map(resourceRow).join('')}</ul>` : emptyState('No materials yet', 'Your trainer has not published any materials.')}</section>`).join('') : `<div class="card">${emptyState('Nothing to study yet', 'Materials appear here once you are enrolled and your trainer publishes them.')}</div>`;
            } catch (e) { qs('[data-body]', main).innerHTML = errorState(e.message); }
        };
        bindCompletion(main, draw);
        draw();
    },

    'student-assignments'({ main }) {
        const submit = (a, reload) => openForm({ title: `Submit — ${a.title}`, size: 'max-w-xl', submitLabel: 'Submit work', fields: [
            { name: 'submission_text', label: 'Your answer / notes', type: 'textarea', rows: 5 }, { name: 'drive_url', label: 'Link (Google Drive etc.)', type: 'url', placeholder: 'https://…' },
        ], values: { submission_text: a.submissions?.[0]?.submission_text, drive_url: a.submissions?.[0]?.drive_url },
        onSubmit: async (p) => {
            if (!p.submission_text && !p.drive_url) throw new Error('Provide submission text or a Drive link.');
            await api(`/api/student/assignments/${a.id}/submit`, { method: 'POST', body: json(p) });
            toast('Work submitted.'); reload();
        } });
        listPage(main, {
            title: 'Assignments', subtitle: 'Submit work before the deadline and read your feedback.', endpoint: '/api/student/assignments',
            empty: ['No assignments yet', 'Assignments from your trainers will show up here.'],
            columns: [
                { label: 'Assignment', html: (a) => `<p class="font-medium">${esc(a.title)}</p><p class="text-xs text-chocolate/60">${esc(a.batch?.course?.title ?? '')}</p>` },
                { label: 'Due', html: (a) => `${esc(fmtDateTime(a.due_at))}${new Date(a.due_at) < new Date() ? ' <span class="text-xs font-semibold text-red-700">(closed)</span>' : ''}` },
                { label: 'Marks', html: (a) => { const s = a.submissions?.[0]; return s?.marks !== null && s?.marks !== undefined ? `${s.marks} / ${a.total_marks}` : `— / ${a.total_marks}`; } },
                { label: 'Status', html: (a) => badge(a.submissions?.[0]?.status ?? 'not submitted') },
            ],
            actions: (a) => [{ key: 'view', label: 'Details' }, ...(a.submissions?.[0]?.status !== 'graded' && new Date(a.due_at) > new Date() ? [{ key: 'submit', label: a.submissions?.length ? 'Resubmit' : 'Submit' }] : [])],
            async onAction(key, a, reload) {
                if (key === 'submit') { await submit(a, reload); return; }
                const s = a.submissions?.[0];
                openModal({ title: a.title, size: 'max-w-xl', body: `<div class="space-y-3 text-sm"><p class="whitespace-pre-line">${esc(a.instructions)}</p>${safeUrl(a.reference_url) ? `<p><a class="underline" target="_blank" rel="noopener noreferrer" href="${esc(safeUrl(a.reference_url))}">Reference material</a></p>` : ''}<p class="text-chocolate/70">Due ${esc(fmtDateTime(a.due_at))} · ${a.total_marks} marks</p>
                    ${s ? `<div class="rounded-lg bg-cream p-4"><p class="font-semibold">Your submission ${badge(s.status)}</p><p class="mt-1 text-xs text-chocolate/60">Submitted ${esc(fmtDateTime(s.submitted_at))}</p>${s.file_path ? `<p class="mt-2 text-xs text-chocolate/60">Legacy attachment retained but downloads are disabled: ${esc(s.file_name ?? 'uploaded file')}</p>` : ''}${s.marks !== null ? `<p class="mt-2 font-semibold">Marks: ${esc(s.marks)} / ${a.total_marks}</p>` : ''}${s.feedback ? `<p class="mt-1">Feedback: ${esc(s.feedback)}</p>` : ''}</div>` : ''}</div>` });
            },
        });
    },

    'student-quizzes'({ main }) {
        const take = async (quiz, reload) => {
            let started;
            try { started = (await api(`/api/student/quizzes/${quiz.id}/start`, { method: 'POST', body: '{}' })).data; } catch (e) { toast(e.message, 'error'); return; }
            const modal = openModal({ title: quiz.title, size: 'max-w-3xl', body: '' });
            modal.el.querySelector('[data-close]').remove();
            modal.el.addEventListener('mousedown', (e) => e.stopPropagation(), true);
            const deadline = quiz.duration_minutes ? Date.now() + quiz.duration_minutes * 60000 : null;
            modal.body.innerHTML = `${deadline ? '<p class="sticky top-0 z-10 mb-3 rounded-lg bg-espresso px-4 py-2 text-sm font-semibold text-gold" data-timer aria-live="off"></p>' : ''}${quiz.instructions ? `<p class="mb-4 text-sm text-chocolate/80">${esc(quiz.instructions)}</p>` : ''}
            <form class="space-y-5">${started.questions.map((q, i) => `<fieldset class="rounded-lg border border-chocolate/10 p-4" data-q="${q.id}"><legend class="px-1 text-sm font-semibold">${i + 1}. ${esc(q.question_text)} <span class="font-normal text-chocolate/60">(${q.marks} mark${Number(q.marks) === 1 ? '' : 's'}${q.question_type === 'multiple_choice' ? ' · select all that apply' : ''})</span></legend>
            <div class="mt-2 space-y-2">${q.options.map((o) => `<label class="flex cursor-pointer items-start gap-2 rounded-md p-2 text-sm hover:bg-cream"><input class="mt-0.5 accent-chocolate" type="${q.question_type === 'multiple_choice' ? 'checkbox' : 'radio'}" name="q${q.id}" value="${o.id}"><span>${esc(o.option_text)}</span></label>`).join('')}</div></fieldset>`).join('')}
            <p class="hidden rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800" data-err role="alert"></p><div class="flex justify-end"><button class="btn-primary" type="submit">Submit quiz</button></div></form>`;
            const form = qs('form', modal.body);
            let done = false;
            const finish = async (auto) => {
                if (done) return; done = true; clearInterval(tick);
                const answers = qsa('[data-q]', form).map((f) => ({ question_id: Number(f.dataset.q), option_ids: qsa('input:checked', f).map((i) => Number(i.value)) })).filter((a) => a.option_ids.length);
                try {
                    const { data } = await api(`/api/student/quiz-attempts/${started.attempt_id}/submit`, { method: 'POST', body: json({ answers }) });
                    modal.body.innerHTML = `<div class="py-8 text-center"><p class="text-lg font-semibold">${auto ? 'Time is up — your answers were submitted.' : 'Quiz submitted!'}</p><p class="mt-2 text-3xl font-semibold">${data.score_visible ? `${esc(data.score)} marks` : 'Score pending'}</p><p class="mt-1 text-sm text-chocolate/60">${data.score_visible ? 'Your result is also saved under Results.' : 'Your trainer will release scores later.'}</p><button class="btn-primary mt-6" data-finish>Close</button></div>`;
                    qs('[data-finish]', modal.body).addEventListener('click', () => { modal.close(); reload(); });
                } catch (e) { done = false; const err = qs('[data-err]', modal.body); if (err) { err.textContent = e.message; err.classList.remove('hidden'); } }
            };
            const tick = setInterval(() => {
                const left = Math.max(0, Math.round((deadline - Date.now()) / 1000));
                const t = qs('[data-timer]', modal.body); if (t) t.textContent = `Time left: ${Math.floor(left / 60)}:${String(left % 60).padStart(2, '0')}`;
                if (left <= 0) finish(true);
            }, 1000);
            if (!deadline) clearInterval(tick);
            form.addEventListener('submit', (e) => { e.preventDefault(); finish(false); });
        };
        listPage(main, {
            title: 'Quizzes', subtitle: 'Timed, auto-graded quizzes for your batches.', endpoint: '/api/student/quizzes',
            empty: ['No quizzes open right now', 'Quizzes appear here when your trainer publishes them.'],
            columns: [
                { label: 'Quiz', html: (q) => `<p class="font-medium">${esc(q.title)}</p><p class="text-xs text-chocolate/60">${esc(q.batch?.course?.title ?? '')}</p>` },
                { label: 'Questions', html: (q) => num(q.questions_count) }, { label: 'Time limit', html: (q) => (q.duration_minutes ? `${q.duration_minutes} min` : 'None') },
                { label: 'Closes', html: (q) => (q.ends_at ? fmtDateTime(q.ends_at) : 'No deadline') }, { label: 'Attempts', html: (q) => `${num(q.attempts_used)} / ${num(q.attempt_limit)}` },
            ],
            actions: (q) => (q.attempts_used < q.attempt_limit && q.questions_count > 0 ? [{ key: 'start', label: 'Start quiz' }] : [{ key: 'none', label: q.attempts_used >= q.attempt_limit ? 'Completed' : 'Unavailable' }]),
            async onAction(key, q, reload) { if (key === 'start') await take(q, reload); },
        });
    },

    async 'student-attendance'({ main }) {
        main.innerHTML = pageHeader('Attendance', 'Your class attendance record.') + skeleton(4);
        try {
            const { data } = await api('/api/student/attendance');
            const s = data.summary;
            main.innerHTML = pageHeader('Attendance', 'Your class attendance record.') + `<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5"><div class="card p-5 xl:col-span-2">${donut(s.percentage, 'Overall attendance')}</div>${statCard('Sessions', num(s.total_sessions))}${statCard('Present', num(s.present))}${statCard('Absent / leave', `${num(s.absent)} / ${num(s.leave)}`)}</div>
            <section class="card mt-6 overflow-hidden"><div class="border-b border-chocolate/10 px-5 py-4"><h2 class="font-semibold">History</h2></div>${data.history.length ? renderTable([{ label: 'Date', html: (h) => fmtDate(h.session_date) }, { label: 'Session', key: 'title' }, { label: 'Status', html: (h) => badge(h.records?.[0]?.status ?? 'not marked') }, { label: 'Remarks', html: (h) => esc(h.records?.[0]?.remarks ?? '—') }], data.history) : emptyState('No sessions recorded yet')}</section>`;
        } catch (e) { main.innerHTML = pageHeader('Attendance') + errorState(e.message); }
    },

    async 'student-results'({ main }) {
        main.innerHTML = pageHeader('Results', 'Graded assignments and quiz scores.') + skeleton(4);
        try {
            const { data } = await api('/api/student/results');
            main.innerHTML = pageHeader('Results', 'Graded assignments and quiz scores.') + `<div class="mb-6 grid gap-4 sm:grid-cols-3">${statCard('Average score', pct(data.average_percentage))}${statCard('Graded items', num(data.items.length))}</div>
            <section class="card overflow-hidden">${data.items.length ? renderTable([{ label: 'Item', html: (i) => `<p class="font-medium">${esc(i.title)}</p><p class="text-xs capitalize text-chocolate/60">${esc(i.type)}</p>` }, { label: 'Marks', html: (i) => `${i.marks} / ${i.total}` }, { label: 'Score', html: (i) => progressBar(i.percentage) }, { label: 'Feedback', html: (i) => esc(i.feedback ?? '—') }, { label: 'Date', html: (i) => fmtDate(i.date) }], data.items) : emptyState('No results yet', 'Your grades appear here once work is graded.')}</section>`;
        } catch (e) { main.innerHTML = pageHeader('Results') + errorState(e.message); }
    },

    async 'student-certificates'({ main }) {
        main.innerHTML = pageHeader('Certificates', 'Your earned certificates of completion.') + skeleton(3);
        try {
            const [{ data }, { data: results }] = await Promise.all([api('/api/student/certificates'), api('/api/student/final-results')]);
            main.innerHTML = pageHeader('Certificates', 'Your earned certificates of completion.') + (data.length ? `<div class="grid gap-5 md:grid-cols-2">${data.map((c) => `<article class="card border-gold/40 p-5"><p class="text-xs font-semibold uppercase tracking-[0.2em] text-gold">Certificate</p><h2 class="mt-1 text-lg font-semibold">${esc(c.batch?.course?.title ?? 'Course')}</h2><p class="mt-1 text-sm text-chocolate/70">Issued ${esc(fmtDate(c.issued_at))}</p><p class="mt-3 font-mono text-xs">${esc(c.identifier)}</p><a class="btn-primary mt-4" target="_blank" rel="noopener" href="/certificate.html?id=${encodeURIComponent(c.identifier)}">View &amp; print</a></article>`).join('')}</div>` : `<div class="card">${emptyState('No certificates yet', 'Complete a course to earn your certificate.')}</div>`);
            const statusLabel = { not_submitted: 'Not submitted', pending: 'Pending approval', approved: 'Approved', rejected: 'Rejected — contact your trainer to resubmit' };
            const statusSection = `<section class="mb-6"><h2 class="mb-3 text-lg font-semibold">Final results</h2>${results.length ? `<div class="grid gap-4 sm:grid-cols-2">${results.map((r) => `<article class="card p-5"><div class="flex flex-wrap items-start justify-between gap-2"><div><h3 class="font-semibold">${esc(r.course ?? 'Course')}</h3><p class="text-xs text-chocolate/60">${esc(r.batch)}</p></div>${badge(r.status)}</div><p class="mt-3 text-sm">${esc(statusLabel[r.status] ?? 'Pending review')}</p>${r.outcome ? `<p class="mt-1 text-sm text-chocolate/70">Outcome: ${esc(r.outcome)}${r.grade ? ` · ${esc(r.grade)}` : ''}${r.percentage !== null ? ` · ${esc(r.percentage)}%` : ''}</p>` : ''}${r.certificate ? `<a class="btn-primary mt-4 inline-flex" target="_blank" rel="noopener" href="/certificate.html?id=${encodeURIComponent(r.certificate.identifier)}">View &amp; print certificate</a>` : ''}</article>`).join('')}</div>` : `<div class="card">${emptyState('No finished batches yet', 'Final-result status appears after your batch is finished.')}</div>`}</section>`;
            main.insertAdjacentHTML('beforeend', statusSection);
        } catch (e) { main.innerHTML = pageHeader('Certificates') + errorState(e.message); }
    },

    'student-announcements'({ main }) {
        listPage(main, {
            title: 'Announcements', subtitle: 'News from your administrators and trainers.', endpoint: '/api/student/announcements', empty: ['No announcements yet'],
            columns: [{ label: 'Announcement', html: (a) => `<p class="font-medium">${esc(a.title)}</p><p class="whitespace-pre-line text-sm text-chocolate/80">${esc(a.body)}</p>` }, { label: 'Published', html: (a) => fmtDate(a.published_at) }],
        });
    },
};
