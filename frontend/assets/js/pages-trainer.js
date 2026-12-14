import { api, badge, confirmDialog, emptyState, errorState, esc, fmtDate, fmtDateTime, json, listPage, num, on, openForm, openModal, pageHeader, pct, progressBar, qs, qsa, renderTable, safeUrl, skeleton, statCard, toLocalInput, toast } from './core.js';

const statuses = (list) => list.map((s) => ({ value: s, label: s[0].toUpperCase() + s.slice(1) }));
let batchCache;
const myBatches = async () => { batchCache ??= (await api('/api/trainer/dashboard')).data.batches; return batchCache; };
const batchOpts = async () => (await myBatches()).filter((b) => b.status !== 'archived').map((b) => ({ value: b.id, label: `${b.name} — ${b.course?.title ?? ''}` }));

export const trainerPages = {
    async 'trainer-dashboard'({ main }) {
        main.innerHTML = pageHeader('Dashboard', 'Your classes, students and pending work.') + skeleton(5);
        try {
            const { data } = await api('/api/trainer/dashboard');
            const s = data.stats;
            main.innerHTML = pageHeader('Dashboard', 'Your classes, students and pending work.', '<a class="btn-primary" href="/trainer/attendance.html">Mark attendance</a>') + `
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                ${statCard('My batches', num(s.batches))}${statCard('Active students', num(s.students))}${statCard('Submissions to grade', num(s.pending_grading), 'Awaiting your review')}
                ${statCard('Open assignments', num(s.open_assignments), 'Published, not yet due')}${statCard('Published materials', num(s.resources))}${statCard('Live quizzes', num(s.quizzes))}
            </div>
            <section class="card mt-6 overflow-hidden"><div class="border-b border-chocolate/10 px-5 py-4"><h2 class="font-semibold">My batches</h2></div>
            ${data.batches.length ? renderTable([
                { label: 'Batch', html: (b) => `<p class="font-medium">${esc(b.name)}</p><p class="text-xs text-chocolate/60">${esc(b.course?.title ?? '')}</p>` },
                { label: 'Dates', html: (b) => `${fmtDate(b.starts_at)} → ${fmtDate(b.ends_at)}` }, { label: 'Students', html: (b) => num(b.enrollments_count) }, { label: 'Status', html: (b) => badge(b.status) },
            ], data.batches) : emptyState('No batches assigned yet', 'An administrator will assign batches to you.')}</section>`;
        } catch (e) { main.innerHTML = pageHeader('Dashboard') + errorState(e.message); }
    },

    async 'trainer-students'({ main }) {
        main.innerHTML = pageHeader('My students', 'Progress across your batches.') + skeleton(5);
        try {
            const batches = await myBatches();
            const draw = async (batchId = '', search = '') => {
                const box = qs('[data-table]', main);
                box.innerHTML = skeleton(4);
                const params = new URLSearchParams({ ...(batchId ? { batch_id: batchId } : {}), ...(search ? { search } : {}) });
                const { data } = await api(`/api/trainer/students?${params}`);
                box.innerHTML = data.length ? renderTable([
                    { label: 'Student', html: (s) => `<p class="font-medium">${esc(s.name)}</p><p class="text-xs text-chocolate/60">${esc(s.identifier ?? s.email)}</p>` }, { label: 'Batch', key: 'batch' },
                    { label: 'Attendance', html: (s) => (s.attendance_percentage === null ? '<span class="text-chocolate/50">No sessions</span>' : progressBar(s.attendance_percentage)) },
                    { label: 'Avg. grade', html: (s) => (s.average_grade === null ? '<span class="text-chocolate/50">Not graded</span>' : progressBar(s.average_grade)) }, { label: 'Graded work', html: (s) => num(s.graded_submissions) },
                ], data) : emptyState('No students found', 'Students appear here once they are enrolled in your batches.');
            };
            main.innerHTML = pageHeader('My students', 'Progress across your batches.') + `<div class="card overflow-hidden"><div class="flex flex-wrap gap-3 border-b border-chocolate/10 p-4"><input type="search" class="input !w-full sm:!w-72" placeholder="Search name or ID…" aria-label="Search" data-q><select class="input !w-auto" aria-label="Batch" data-b><option value="">All batches</option>${batches.map((b) => `<option value="${b.id}">${esc(b.name)}</option>`).join('')}</select></div><div data-table></div></div>`;
            let t;
            const go = () => draw(qs('[data-b]', main).value, qs('[data-q]', main).value.trim());
            qs('[data-b]', main).addEventListener('change', go);
            qs('[data-q]', main).addEventListener('input', () => { clearTimeout(t); t = setTimeout(go, 300); });
            draw();
        } catch (e) { main.innerHTML = pageHeader('My students') + errorState(e.message); }
    },

    async 'trainer-final-results'({ main }) {
        const draw = async () => {
            main.innerHTML = pageHeader('Final results', 'Submit one result for each student after a batch is finished.') + skeleton(4);
            try {
                const { data: batches } = await api('/api/trainer/final-results');
                main.innerHTML = pageHeader('Final results', 'Submit one result for each student after a batch is finished.') + (batches.length
                    ? batches.map((batch) => `<section class="card mb-6 overflow-hidden" data-batch="${esc(batch.id)}">
                        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-chocolate/10 px-5 py-4">
                            <div><h2 class="font-semibold">${esc(batch.name)} <span class="font-normal text-chocolate/60">· ${esc(batch.course ?? '')}</span></h2><p class="text-xs text-chocolate/60">Finished ${esc(fmtDate(batch.ends_at))} · ${batch.students.length} students</p></div>
                            <button class="btn-primary btn-sm" data-submit-all ${batch.students.some((s) => s.result?.status !== 'approved') ? '' : 'disabled'}>Submit all</button>
                        </div>
                        <div class="grid gap-4 p-4 sm:grid-cols-2">${batch.students.map((student) => {
                            const result = student.result;
                            const locked = result?.status === 'approved';
                            return `<article class="rounded-lg border border-chocolate/10 p-4" data-student="${esc(student.student_id)}">
                                <div class="flex flex-wrap items-start justify-between gap-2"><div><h3 class="font-semibold">${esc(student.name)}</h3><p class="text-xs text-chocolate/60">${esc(student.identifier ?? '')} · ${esc(student.enrollment_status)}</p></div>${result ? badge(result.status) : badge('not submitted')}</div>
                                ${result?.review_note ? `<p class="mt-2 rounded bg-amber-50 p-2 text-xs text-amber-900">Admin note: ${esc(result.review_note)}</p>` : ''}
                                <div class="mt-3 grid gap-3 sm:grid-cols-2">
                                    <label class="text-xs font-medium text-chocolate/70">Outcome<select class="input mt-1" data-outcome ${locked ? 'disabled' : ''}><option value="pass" ${result?.outcome === 'pass' ? 'selected' : ''}>Pass</option><option value="fail" ${result?.outcome === 'fail' ? 'selected' : ''}>Fail</option></select></label>
                                    <label class="text-xs font-medium text-chocolate/70">Percentage<input class="input mt-1" data-percentage type="number" min="0" max="100" step="0.01" value="${esc(result?.percentage ?? '')}" ${locked ? 'disabled' : ''}></label>
                                    <label class="text-xs font-medium text-chocolate/70">Grade<input class="input mt-1" data-grade maxlength="50" value="${esc(result?.grade ?? '')}" ${locked ? 'disabled' : ''}></label>
                                    <label class="text-xs font-medium text-chocolate/70 sm:col-span-2">Remarks<textarea class="input mt-1" data-remarks rows="2" maxlength="5000" ${locked ? 'disabled' : ''}>${esc(result?.remarks ?? '')}</textarea></label>
                                </div>
                                ${locked ? '<p class="mt-3 text-xs text-emerald-800">Approved results are locked.</p>' : '<button class="btn-ghost btn-sm mt-3" data-submit-one>Submit result</button>'}
                            </article>`;
                        }).join('')}</div>
                    </section>`).join('')
                    : `<div class="card">${emptyState('No finished batches', 'Your batches and eligible students will appear here once a batch is archived or its end date has passed.')}</div>`);
            } catch (e) {
                main.innerHTML = pageHeader('Final results') + errorState(e.message);
            }
        };
        const values = (row) => ({
            student_id: Number(row.dataset.student),
            outcome: qs('[data-outcome]', row).value,
            percentage: qs('[data-percentage]', row).value || null,
            grade: qs('[data-grade]', row).value.trim() || null,
            remarks: qs('[data-remarks]', row).value.trim() || null,
        });
        on(main, 'click', '[data-submit-one]', async (e, button) => {
            const row = button.closest('[data-student]');
            const batch = button.closest('[data-batch]');
            button.disabled = true;
            try {
                await api('/api/trainer/final-results', { method: 'POST', body: json({ batch_id: Number(batch.dataset.batch), ...values(row) }) });
                toast('Final result submitted for approval.'); await draw();
            } catch (err) { toast(err.message, 'error'); button.disabled = false; }
        });
        on(main, 'click', '[data-submit-all]', async (e, button) => {
            const batch = button.closest('[data-batch]');
            const results = qsa('[data-student]', batch).filter((row) => !row.querySelector('[data-outcome]').disabled).map(values);
            button.disabled = true;
            try {
                await api('/api/trainer/final-results/submit-all', { method: 'POST', body: json({ batch_id: Number(batch.dataset.batch), results }) });
                toast('All eligible results submitted for approval.'); await draw();
            } catch (err) { toast(err.message, 'error'); button.disabled = false; }
        });
        await draw();
    },

    'trainer-attendance'({ main }) {
        const markSheet = async (session, reload) => {
            const modal = openModal({ title: `${session.title} — ${fmtDate(session.session_date)}`, size: 'max-w-2xl', body: skeleton(4) });
            try {
                const { data: roster } = await api(`/api/trainer/students?batch_id=${session.batch_id}`);
                const existing = Object.fromEntries((session.records || []).map((r) => [r.student_id, r]));
                if (!roster.length) { modal.body.innerHTML = emptyState('No active students in this batch'); return; }
                modal.body.innerHTML = `<form><div class="mb-3 flex justify-end"><button type="button" class="btn-ghost btn-sm" data-all>Mark all present</button></div><div class="divide-y divide-chocolate/10">${roster.map((s) => `<div class="flex flex-wrap items-center gap-3 py-2.5" data-student="${s.student_id}"><div class="min-w-0 flex-1"><p class="truncate text-sm font-medium">${esc(s.name)}</p><p class="text-xs text-chocolate/60">${esc(s.identifier ?? '')}</p></div>
                    <div class="flex gap-3 text-sm" role="radiogroup" aria-label="Attendance for ${esc(s.name)}">${['present', 'absent', 'leave'].map((st) => `<label class="flex items-center gap-1"><input type="radio" class="accent-chocolate" name="st-${s.student_id}" value="${st}" ${(existing[s.student_id]?.status ?? 'present') === st ? 'checked' : ''}>${st[0].toUpperCase() + st.slice(1)}</label>`).join('')}</div>
                    <input class="input !w-full sm:!w-44" placeholder="Remarks" maxlength="1000" aria-label="Remarks for ${esc(s.name)}" value="${esc(existing[s.student_id]?.remarks ?? '')}"></div>`).join('')}</div>
                    <div class="mt-4 flex justify-end gap-2"><button type="button" class="btn-ghost" data-cancel>Cancel</button><button class="btn-primary" type="submit">Save attendance</button></div></form>`;
                qs('[data-all]', modal.el).addEventListener('click', () => qsa('input[value=present]', modal.el).forEach((r) => { r.checked = true; }));
                qs('[data-cancel]', modal.el).addEventListener('click', modal.close);
                qs('form', modal.el).addEventListener('submit', async (e) => {
                    e.preventDefault();
                    const btn = qs('[type=submit]', e.target); btn.disabled = true;
                    const records = qsa('[data-student]', e.target).map((row) => ({ student_id: Number(row.dataset.student), status: qs('input[type=radio]:checked', row).value, remarks: qs('input[type=text],input:not([type])', row).value.trim() || null }));
                    try { await api(`/api/trainer/attendance/${session.id}`, { method: 'PUT', body: json({ records }) }); toast('Attendance saved.'); modal.close(); reload(); } catch (err) { toast(err.message, 'error'); btn.disabled = false; }
                });
            } catch (err) { modal.body.innerHTML = errorState(err.message); }
        };
        listPage(main, {
            title: 'Attendance', subtitle: 'Create class sessions and mark who attended.', endpoint: '/api/trainer/attendance',
            empty: ['No sessions yet', 'Create a session for one of your batches to mark attendance.'],
            columns: [
                { label: 'Date', html: (s) => fmtDate(s.session_date) }, { label: 'Session', key: 'title' },
                { label: 'Batch', html: (s) => `${esc(s.batch?.name ?? '')}<p class="text-xs text-chocolate/60">${esc(s.batch?.course?.title ?? '')}</p>` },
                { label: 'Marked', html: (s) => { const r = s.records || []; return r.length ? `<span class="text-emerald-700">${r.filter((x) => x.status === 'present').length}P</span> · <span class="text-red-700">${r.filter((x) => x.status === 'absent').length}A</span> · <span class="text-amber-700">${r.filter((x) => x.status === 'leave').length}L</span>` : '<span class="text-chocolate/50">Not marked</span>'; } },
            ],
            create: { label: '+ New session', onClick: (reload) => openForm({ title: 'New class session', size: 'max-w-lg', submitLabel: 'Create session', fields: [
                { name: 'batch_id', label: 'Batch', type: 'select', required: true, numeric: true, optionsLoader: batchOpts }, { name: 'session_date', label: 'Date', type: 'date', required: true, full: false }, { name: 'title', label: 'Session title', required: true, full: false, placeholder: 'e.g. Week 3 – Forms' }],
            values: { session_date: new Date().toISOString().slice(0, 10) }, onSubmit: async (p) => { await api('/api/trainer/attendance', { method: 'POST', body: json(p) }); toast('Session created.'); reload(); } }) },
            actions: () => [{ key: 'mark', label: 'Mark attendance' }, { key: 'delete', label: 'Delete', danger: true }],
            async onAction(key, s, reload) {
                if (key === 'mark') await markSheet(s, reload);
                else if (await confirmDialog('Delete this session and all of its attendance records?', { confirmLabel: 'Delete' })) { await api(`/api/trainer/attendance/${s.id}`, { method: 'DELETE' }); toast('Session deleted.'); reload(); }
            },
        });
    },

    'trainer-assignments'({ main }) {
        const fields = (editing) => [
            ...(editing ? [] : [{ name: 'batch_id', label: 'Batch', type: 'select', required: true, numeric: true, optionsLoader: batchOpts }]),
            { name: 'title', label: 'Title', required: true }, { name: 'instructions', label: 'Instructions', type: 'textarea', rows: 5, required: true },
            { name: 'due_at', label: 'Due date & time', type: 'datetime-local', required: true, full: false }, { name: 'total_marks', label: 'Total marks', type: 'number', min: 1, required: true, full: false },
            { name: 'reference_url', label: 'Reference link (optional)', type: 'url', full: false, placeholder: 'https://…' },
            { name: 'status', label: 'Status', type: 'select', required: true, options: statuses(['draft', 'published', 'closed', 'archived']), full: false },
        ];
        const submissions = async (assignment, reload) => {
            const modal = openModal({ title: `Submissions — ${assignment.title}`, size: 'max-w-4xl', body: skeleton(4) });
            const draw = async () => {
                const { data } = await api(`/api/trainer/assignments/${assignment.id}`);
                const subs = data.submissions || [];
                modal.body.innerHTML = subs.length ? renderTable([
                    { label: 'Student', html: (s) => esc(s.student?.name ?? '—') }, { label: 'Submitted', html: (s) => fmtDateTime(s.submitted_at) },
                    { label: 'Work', html: (s) => [s.submission_text ? `<span title="${esc(s.submission_text)}">${esc(s.submission_text.slice(0, 60))}${s.submission_text.length > 60 ? '…' : ''}</span>` : '', safeUrl(s.drive_url) ? `<a class="underline" target="_blank" rel="noopener noreferrer" href="${esc(safeUrl(s.drive_url))}">Drive link</a>` : '', s.file_path ? `<span class="text-xs text-chocolate/60">Legacy file: ${esc(s.file_name ?? 'unavailable')}</span>` : ''].filter(Boolean).join('<br>') || '—' },
                    { label: 'Status', html: (s) => badge(s.status) }, { label: 'Marks', html: (s) => (s.marks === null ? '—' : `${s.marks} / ${data.total_marks}`) },
                    { label: '', html: (s) => `<button class="btn-ghost btn-sm" data-grade="${s.id}">${s.marks === null ? 'Grade' : 'Re-grade'}</button>` },
                ], subs) : emptyState('No submissions yet');
                subs.forEach((s) => { s._total = data.total_marks; });
                modal.subs = subs;
            };
            on(modal.el, 'click', '[data-grade]', (e, btn) => {
                const s = modal.subs.find((x) => x.id === Number(btn.dataset.grade));
                openForm({ title: `Grade ${s.student?.name}`, size: 'max-w-md', submitLabel: 'Save grade', fields: [
                    { name: 'marks', label: `Marks (out of ${s._total})`, type: 'number', min: 0, step: '0.01', required: true, full: false }, { name: 'status', label: 'Result', type: 'select', required: true, options: [{ value: 'graded', label: 'Graded' }, { value: 'returned', label: 'Return for rework' }], full: false },
                    { name: 'feedback', label: 'Feedback', type: 'textarea', rows: 4 }], values: { marks: s.marks, status: s.status === 'returned' ? 'returned' : 'graded', feedback: s.feedback },
                onSubmit: async (p) => { await api(`/api/trainer/submissions/${s.id}/grade`, { method: 'POST', body: json(p) }); toast('Grade saved.'); await draw(); } });
            });
            try { await draw(); } catch (err) { modal.body.innerHTML = errorState(err.message); }
        };
        listPage(main, {
            title: 'Assignments', subtitle: 'Create work, collect submissions and give feedback.', endpoint: '/api/trainer/assignments',
            empty: ['No assignments yet', 'Create an assignment for one of your batches.'],
            columns: [
                { label: 'Assignment', html: (a) => `<p class="font-medium">${esc(a.title)}</p>` }, { label: 'Due', html: (a) => fmtDateTime(a.due_at) }, { label: 'Marks', key: 'total_marks' },
                { label: 'Submissions', html: (a) => num(a.submissions_count) }, { label: 'Status', html: (a) => badge(a.status) },
            ],
            create: { label: '+ New assignment', onClick: (reload) => openForm({ title: 'New assignment', fields: fields(false), values: { status: 'draft', total_marks: 100 }, submitLabel: 'Create assignment', onSubmit: async (p) => { await api('/api/trainer/assignments', { method: 'POST', body: json(p) }); toast('Assignment created.'); reload(); } }) },
            actions: (a) => [{ key: 'subs', label: 'Submissions' }, { key: 'edit', label: 'Edit' }, ...(a.status !== 'archived' ? [{ key: 'archive', label: 'Archive', danger: true }] : [])],
            async onAction(key, a, reload) {
                if (key === 'subs') await submissions(a, reload);
                else if (key === 'edit') await openForm({ title: 'Edit assignment', fields: fields(true), values: { ...a, due_at: toLocalInput(a.due_at) }, onSubmit: async (p) => { await api(`/api/trainer/assignments/${a.id}`, { method: 'PUT', body: json(p) }); toast('Assignment updated.'); reload(); } });
                else if (await confirmDialog(`Archive “${a.title}”? Students will no longer see it.`, { confirmLabel: 'Archive' })) { await api(`/api/trainer/assignments/${a.id}`, { method: 'DELETE' }); toast('Assignment archived.'); reload(); }
            },
        });
    },

    'trainer-quizzes'({ main }) {
        const fields = (editing) => [
            ...(editing ? [] : [{ name: 'batch_id', label: 'Batch', type: 'select', required: true, numeric: true, optionsLoader: batchOpts }]),
            { name: 'title', label: 'Title', required: true }, { name: 'instructions', label: 'Instructions', type: 'textarea', rows: 3 },
            { name: 'starts_at', label: 'Opens', type: 'datetime-local', required: true, full: false }, { name: 'ends_at', label: 'Closes (optional)', type: 'datetime-local', full: false },
            { name: 'duration_minutes', label: 'Time limit (minutes)', type: 'number', min: 1, full: false }, { name: 'attempt_limit', label: 'Attempts allowed', type: 'number', min: 1, required: true, full: false },
            { name: 'release_results_at', label: 'Release scores at (optional)', type: 'datetime-local', full: false, help: 'Leave empty to show scores immediately.' },
            { name: 'status', label: 'Status', type: 'select', required: true, options: statuses(['draft', 'published', 'closed', 'archived']), full: false, help: 'Add questions before publishing.' },
        ];
        const questionForm = (quiz, question, after) => {
            const modal = openModal({ title: question ? 'Edit question' : 'Add question', size: 'max-w-2xl', body: `<form class="space-y-4" novalidate>
                <div><label class="label" for="q-text">Question</label><textarea class="input" id="q-text" rows="2" required></textarea></div>
                <div class="grid gap-4 sm:grid-cols-2"><div><label class="label" for="q-type">Type</label><select class="input" id="q-type"><option value="single_choice">Single answer</option><option value="multiple_choice">Multiple answers</option></select></div><div><label class="label" for="q-marks">Marks</label><input class="input" id="q-marks" type="number" min="0.5" step="0.5" value="1" required></div></div>
                <div><p class="label">Options <span class="font-normal text-chocolate/60">— tick the correct answer(s)</span></p><div class="space-y-2" data-opts></div><button type="button" class="btn-ghost btn-sm mt-2" data-add>+ Add option</button></div>
                <p class="hidden rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800" data-err role="alert"></p>
                <div class="flex justify-end gap-2 border-t border-chocolate/10 pt-4"><button type="button" class="btn-ghost" data-cancel>Cancel</button><button class="btn-primary" type="submit">Save question</button></div></form>` });
            const opts = qs('[data-opts]', modal.el);
            const addOpt = (o = {}) => opts.insertAdjacentHTML('beforeend', `<div class="flex items-center gap-2" data-opt><input type="checkbox" class="h-4 w-4 accent-chocolate" ${o.is_correct ? 'checked' : ''} aria-label="Correct answer"><input class="input" maxlength="1000" placeholder="Option text" value="${esc(o.option_text ?? '')}" aria-label="Option text"><button type="button" class="btn-danger btn-sm" data-rm aria-label="Remove option">✕</button></div>`);
            qs('#q-text', modal.el).value = question?.question_text ?? '';
            qs('#q-type', modal.el).value = question?.question_type ?? 'single_choice';
            qs('#q-marks', modal.el).value = question?.marks ?? 1;
            (question?.options ?? [{}, {}, {}, {}]).forEach(addOpt);
            qs('[data-add]', modal.el).addEventListener('click', () => addOpt());
            on(modal.el, 'click', '[data-rm]', (e, b) => b.closest('[data-opt]').remove());
            qs('[data-cancel]', modal.el).addEventListener('click', modal.close);
            qs('form', modal.el).addEventListener('submit', async (e) => {
                e.preventDefault();
                const err = qs('[data-err]', modal.el); err.classList.add('hidden');
                const payload = { question_text: qs('#q-text', modal.el).value.trim(), question_type: qs('#q-type', modal.el).value, marks: Number(qs('#q-marks', modal.el).value),
                    options: qsa('[data-opt]', modal.el).map((o) => ({ option_text: qs('input[type=text],input:not([type])', o).value.trim(), is_correct: qs('input[type=checkbox]', o).checked })).filter((o) => o.option_text) };
                if (!payload.question_text) { err.textContent = 'Enter the question text.'; err.classList.remove('hidden'); return; }
                const btn = qs('[type=submit]', e.target); btn.disabled = true;
                try {
                    await api(question ? `/api/trainer/questions/${question.id}` : `/api/trainer/quizzes/${quiz.id}/questions`, { method: question ? 'PUT' : 'POST', body: json(payload) });
                    toast('Question saved.'); modal.close(); after();
                } catch (ex) { err.textContent = ex.message; err.classList.remove('hidden'); btn.disabled = false; }
            });
        };
        const questions = async (quiz, reload) => {
            const modal = openModal({ title: `Questions — ${quiz.title}`, size: 'max-w-3xl', body: skeleton(4) });
            const draw = async () => {
                const { data } = await api(`/api/trainer/quizzes/${quiz.id}`);
                const locked = data.attempts_count > 0;
                modal.body.innerHTML = `<div class="mb-4 flex items-center justify-between gap-3"><p class="text-sm text-chocolate/70">${data.questions.length} question${data.questions.length === 1 ? '' : 's'} · ${data.questions.reduce((t, q) => t + Number(q.marks), 0)} marks${locked ? ' · locked (students have attempted)' : ''}</p>${locked ? '' : '<button class="btn-primary btn-sm" data-new>+ Add question</button>'}</div>
                ${data.questions.length ? `<ol class="space-y-3">${data.questions.map((q, i) => `<li class="rounded-lg border border-chocolate/10 p-4"><div class="flex items-start justify-between gap-3"><p class="font-medium">${i + 1}. ${esc(q.question_text)} <span class="text-xs font-normal text-chocolate/60">(${q.marks} mark${Number(q.marks) === 1 ? '' : 's'} · ${q.question_type === 'single_choice' ? 'single' : 'multiple'})</span></p>${locked ? '' : `<div class="flex shrink-0 gap-1"><button class="btn-ghost btn-sm" data-edit="${q.id}">Edit</button><button class="btn-danger btn-sm" data-del="${q.id}">Delete</button></div>`}</div><ul class="mt-2 space-y-1 text-sm">${q.options.map((o) => `<li class="${o.is_correct ? 'font-semibold text-emerald-700' : 'text-chocolate/80'}">${o.is_correct ? '✓' : '○'} ${esc(o.option_text)}</li>`).join('')}</ul></li>`).join('')}</ol>` : emptyState('No questions yet', 'Add questions, then publish the quiz.')}`;
                modal.data = data;
            };
            on(modal.el, 'click', '[data-new]', () => questionForm(quiz, null, draw));
            on(modal.el, 'click', '[data-edit]', (e, b) => questionForm(quiz, modal.data.questions.find((q) => q.id === Number(b.dataset.edit)), draw));
            on(modal.el, 'click', '[data-del]', async (e, b) => { if (await confirmDialog('Delete this question?', { confirmLabel: 'Delete' })) { try { await api(`/api/trainer/questions/${b.dataset.del}`, { method: 'DELETE' }); await draw(); } catch (err) { toast(err.message, 'error'); } } });
            const origClose = modal.close;
            modal.el.querySelector('[data-close]').addEventListener('click', reload);
            try { await draw(); } catch (err) { modal.body.innerHTML = errorState(err.message); }
            return origClose;
        };
        const results = async (quiz) => {
            const modal = openModal({ title: `Results — ${quiz.title}`, size: 'max-w-2xl', body: skeleton(3) });
            try {
                const { data } = await api(`/api/trainer/quizzes/${quiz.id}/results`);
                modal.body.innerHTML = data.attempts.length ? renderTable([{ label: 'Student', html: (a) => esc(a.student?.name ?? '—') }, { label: 'Score', html: (a) => `${a.score} / ${a.total}` }, { label: '%', html: (a) => pct(a.percentage) }, { label: 'Submitted', html: (a) => fmtDateTime(a.submitted_at) }], data.attempts) : emptyState('No attempts yet');
            } catch (err) { modal.body.innerHTML = errorState(err.message); }
        };
        listPage(main, {
            title: 'Quizzes', subtitle: 'Build auto-graded quizzes and review results.', endpoint: '/api/trainer/quizzes',
            empty: ['No quizzes yet', 'Create a quiz, add questions, then publish it.'],
            columns: [
                { label: 'Quiz', html: (q) => `<p class="font-medium">${esc(q.title)}</p><p class="text-xs text-chocolate/60">${esc(q.batch?.name ?? '')}</p>` },
                { label: 'Window', html: (q) => `${fmtDateTime(q.starts_at)}${q.ends_at ? ` → ${fmtDateTime(q.ends_at)}` : ''}` }, { label: 'Questions', html: (q) => num(q.questions_count) },
                { label: 'Attempts', html: (q) => num(q.attempts_count) }, { label: 'Status', html: (q) => badge(q.status) },
            ],
            create: { label: '+ New quiz', onClick: (reload) => openForm({ title: 'New quiz', fields: fields(false), values: { status: 'draft', attempt_limit: 1 }, submitLabel: 'Create quiz', onSubmit: async (p) => { await api('/api/trainer/quizzes', { method: 'POST', body: json(p) }); toast('Quiz created. Add questions next.'); reload(); } }) },
            actions: (q) => [{ key: 'questions', label: 'Questions' }, { key: 'results', label: 'Results' }, { key: 'edit', label: 'Edit' }, ...(q.status !== 'archived' ? [{ key: 'archive', label: 'Archive', danger: true }] : [])],
            async onAction(key, q, reload) {
                if (key === 'questions') await questions(q, reload);
                else if (key === 'results') await results(q);
                else if (key === 'edit') await openForm({ title: 'Edit quiz', fields: fields(true), values: { ...q, starts_at: toLocalInput(q.starts_at), ends_at: toLocalInput(q.ends_at), release_results_at: toLocalInput(q.release_results_at) }, onSubmit: async (p) => { await api(`/api/trainer/quizzes/${q.id}`, { method: 'PUT', body: json(p) }); toast('Quiz updated.'); reload(); } });
                else if (await confirmDialog(`Archive “${q.title}”?`, { confirmLabel: 'Archive' })) { await api(`/api/trainer/quizzes/${q.id}`, { method: 'DELETE' }); toast('Quiz archived.'); reload(); }
            },
        });
    },

    'trainer-resources'({ main }) {
        const fields = (editing) => [
            ...(editing ? [] : [{ name: 'batch_id', label: 'Batch', type: 'select', required: true, numeric: true, optionsLoader: batchOpts }]),
            { name: 'title', label: 'Title', required: true }, { name: 'description', label: 'Description', type: 'textarea', rows: 3 },
            { name: 'resource_type', label: 'Type', type: 'select', required: true, options: statuses(['video', 'document', 'presentation', 'link', 'other']), full: false },
            { name: 'visibility', label: 'Visibility', type: 'select', required: true, options: [{ value: 'batch', label: 'This batch only' }, { value: 'course', label: 'Whole course' }], full: false },
            { name: 'drive_url', label: 'Google Drive / resource link', type: 'url', required: true, placeholder: 'https://drive.google.com/…', help: 'Videos and files are hosted on Drive — only the link is stored here.' },
            { name: 'publication_status', label: 'Status', type: 'select', required: true, options: statuses(['draft', 'published', 'archived']), full: false },
        ];
        listPage(main, {
            title: 'Learning materials', subtitle: 'Share videos, documents and links with your batches.', endpoint: '/api/trainer/resources',
            empty: ['No materials yet', 'Add a Drive link to share with students.'],
            columns: [
                { label: 'Material', html: (r) => `<p class="font-medium">${esc(r.title)}</p><p class="text-xs text-chocolate/60">${esc(r.batch?.name ?? '')}</p>` }, { label: 'Type', html: (r) => esc(r.resource_type) },
                { label: 'Link', html: (r) => (safeUrl(r.drive_url) ? `<a class="underline" target="_blank" rel="noopener noreferrer" href="${esc(safeUrl(r.drive_url))}">Open</a>` : '—') }, { label: 'Status', html: (r) => badge(r.publication_status) },
            ],
            create: { label: '+ Add material', onClick: (reload) => openForm({ title: 'Add learning material', fields: fields(false), values: { resource_type: 'document', visibility: 'batch', publication_status: 'published' }, submitLabel: 'Add material', onSubmit: async (p) => { await api('/api/trainer/resources', { method: 'POST', body: json(p) }); toast('Material added.'); reload(); } }) },
            actions: (r) => [{ key: 'edit', label: 'Edit' }, ...(r.publication_status !== 'archived' ? [{ key: 'archive', label: 'Archive', danger: true }] : [])],
            async onAction(key, r, reload) {
                if (key === 'edit') await openForm({ title: 'Edit material', fields: fields(true), values: r, onSubmit: async (p) => { await api(`/api/trainer/resources/${r.id}`, { method: 'PUT', body: json(p) }); toast('Material updated.'); reload(); } });
                else if (await confirmDialog(`Archive “${r.title}”? Students will no longer see it.`, { confirmLabel: 'Archive' })) { await api(`/api/trainer/resources/${r.id}`, { method: 'DELETE' }); toast('Material archived.'); reload(); }
            },
        });
    },

    'trainer-announcements'({ main }) {
        listPage(main, {
            title: 'Announcements', subtitle: 'Message the students of your batches.', endpoint: '/api/trainer/announcements',
            empty: ['No announcements yet', 'Post an update for one of your batches.'],
            columns: [{ label: 'Announcement', html: (a) => `<p class="font-medium">${esc(a.title)}</p><p class="line-clamp-2 text-xs text-chocolate/60">${esc(a.body)}</p>` }, { label: 'Published', html: (a) => fmtDateTime(a.published_at) }],
            create: { label: '+ New announcement', onClick: (reload) => openForm({ title: 'New announcement', submitLabel: 'Publish', fields: [{ name: 'batch_id', label: 'Batch', type: 'select', required: true, numeric: true, optionsLoader: batchOpts }, { name: 'title', label: 'Title', required: true }, { name: 'body', label: 'Message', type: 'textarea', rows: 5, required: true }],
                onSubmit: async (p) => { await api('/api/trainer/announcements', { method: 'POST', body: json(p) }); toast('Announcement published.'); reload(); } }) },
        });
    },
};
