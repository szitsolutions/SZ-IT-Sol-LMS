import { api, badge, confirmDialog, days, emptyState, errorState, esc, fetchAll, fmtDate, fmtDateTime, json, listPage, money, num, on, openForm, openModal, pageHeader, pct, qs, renderTable, skeleton, statCard, toDateInput, toast } from './core.js';
import { barList, columnChart, donut } from './charts.js';

const opt = (rows, value, label) => rows.map((r) => ({ value: value(r), label: label(r) }));
const studentOpts = async () => opt(await fetchAll('/api/admin/manage/students', { status: 'active' }), (s) => s.id, (s) => `${s.name} (${s.identifier || s.email})`);
const trainerOpts = async () => opt(await fetchAll('/api/admin/manage/trainers', { status: 'active' }), (t) => t.id, (t) => t.name);
const courseOpts = async () => opt(await fetchAll('/api/admin/manage/courses', { status: 'active' }), (c) => c.id, (c) => c.title);
const batchOpts = async () => opt(await fetchAll('/api/admin/manage/batches', { status: 'active' }), (b) => b.id, (b) => `${b.name} — ${b.course?.title ?? ''}`);
const categoryOpts = async () => opt((await api('/api/admin/manage/categories')).data, (c) => c.id, (c) => c.name);
const statuses = (list) => list.map((s) => ({ value: s, label: s[0].toUpperCase() + s.slice(1) }));
const passwordHelp = 'At least 12 characters with upper & lower case letters and a number.';

export const adminPages = {
    async 'admin-dashboard'({ main }) {
        main.innerHTML = pageHeader('Dashboard', 'A live overview of your academy.') + skeleton(6);
        try {
            const [{ data: d }, { data: r }] = await Promise.all([api('/api/admin/dashboard'), api('/api/admin/reports/overview')]);
            main.innerHTML = pageHeader('Dashboard', 'A live overview of your academy.', '<a class="btn-ghost" href="/admin/reports.html">View reports</a>') + `
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                ${statCard('Students', num(d.students), `${num(d.active_students)} active`)}
                ${statCard('Trainers', num(d.trainers), `${num(d.active_trainers)} active`)}
                ${statCard('Courses', num(d.courses), `${num(d.active_courses)} active`)}
                ${statCard('Batches', num(d.batches), `${num(d.active_batches)} running`)}
                ${statCard('Enrollments', num(d.enrollments), `${pct(r.completion_rate)} completed`)}
                ${statCard('Open assignments', num(d.pending_assignments), 'Draft or published')}
                ${statCard('Attendance sessions', num(d.attendance_sessions), 'Recorded to date')}
                ${statCard('Outstanding fees', money(d.fee_summary.outstanding), `${money(d.fee_summary.paid)} collected of ${money(d.fee_summary.assigned)}`)}
            </div>
            <div class="mt-6 grid gap-6 lg:grid-cols-2">
                <section class="card p-5"><h2 class="mb-4 font-semibold">Enrollments by course</h2>${barList(r.enrollments_by_course.map((c) => ({ label: c.title, value: Number(c.total) })), { empty: 'No enrollments yet.' })}</section>
                <section class="card p-5"><h2 class="mb-4 font-semibold">Enrollments per month</h2>${columnChart(r.enrollments_by_month.map((m) => ({ label: m.month.slice(2), value: m.total })), { empty: 'No enrollments yet.' })}</section>
            </div>`;
        } catch (e) { main.innerHTML = pageHeader('Dashboard') + errorState(e.message); }
    },

    'admin-students'({ main }) {
        const fields = (editing) => [
            { name: 'name', label: 'Full name', required: true, full: false },
            { name: 'identifier', label: 'Student ID', required: true, full: false, help: 'Unique, e.g. STU-2026-001' },
            { name: 'email', label: 'Email', type: 'email', required: true, full: false, autocomplete: 'off' },
            { name: 'password', label: editing ? 'New password (optional)' : 'Password', type: 'password', required: !editing, omitIfEmpty: true, full: false, help: passwordHelp, autocomplete: 'new-password' },
            { name: 'phone', label: 'Phone', full: false }, { name: 'date_of_birth', label: 'Date of birth', type: 'date', full: false },
            { name: 'guardian_name', label: 'Guardian name', full: false }, { name: 'guardian_phone', label: 'Guardian phone', full: false },
            { name: 'address', label: 'Address', type: 'textarea', rows: 2 },
            { name: 'status', label: 'Status', type: 'select', required: true, options: statuses(['active', 'inactive']), full: false },
        ];
        listPage(main, {
            title: 'Students', subtitle: 'Create, update and manage student accounts.', endpoint: '/api/admin/manage/students',
            search: 'Search name, email or ID…', filters: [{ name: 'status', label: 'All statuses', options: statuses(['active', 'inactive']) }],
            empty: ['No students found', 'Add your first student to get started.'],
            columns: [
                { label: 'Student', html: (s) => `<p class="font-medium">${esc(s.name)}</p><p class="text-xs text-chocolate/60">${esc(s.email)}</p>` },
                { label: 'Student ID', key: 'identifier' }, { label: 'Phone', html: (s) => esc(s.student_profile?.phone ?? '—') },
                { label: 'Status', html: (s) => badge(s.status) }, { label: 'Joined', html: (s) => fmtDate(s.created_at) },
            ],
            create: { label: '+ New student', onClick: (reload) => openForm({ title: 'New student', fields: fields(false), values: { status: 'active' }, submitLabel: 'Create student', onSubmit: async (p) => { await api('/api/admin/manage/students', { method: 'POST', body: json(p) }); toast('Student created.'); reload(); } }) },
            actions: (s) => [{ key: 'edit', label: 'Edit' }, { key: 'password', label: 'Reset password' }, ...(s.status === 'active' ? [{ key: 'deactivate', label: 'Deactivate', danger: true }] : [])],
            async onAction(key, s, reload) {
                if (key === 'edit') {
                    await openForm({ title: `Edit ${s.name}`, fields: fields(true), values: { ...s, ...(s.student_profile || {}), date_of_birth: toDateInput(s.student_profile?.date_of_birth) }, onSubmit: async (p) => { await api(`/api/admin/manage/students/${s.id}`, { method: 'PUT', body: json(p) }); toast('Student updated.'); reload(); } });
                } else if (key === 'password') {
                    await openForm({ title: `Reset password — ${s.name}`, size: 'max-w-md', fields: [{ name: 'password', label: 'New password', type: 'password', required: true, help: passwordHelp, autocomplete: 'new-password' }], submitLabel: 'Reset password', onSubmit: async (p) => { await api(`/api/admin/manage/students/${s.id}/reset-password`, { method: 'POST', body: json(p) }); toast('Password reset.'); } });
                } else if (key === 'deactivate' && await confirmDialog(`Deactivate ${s.name}? They will no longer be able to sign in.`, { confirmLabel: 'Deactivate' })) {
                    await api(`/api/admin/manage/students/${s.id}`, { method: 'DELETE' }); toast('Student deactivated.'); reload();
                }
            },
        });
    },

    'admin-trainers'({ main }) {
        const fields = (editing) => [
            { name: 'name', label: 'Full name', required: true, full: false }, { name: 'identifier', label: 'Employee number', required: true, full: false },
            { name: 'email', label: 'Email', type: 'email', required: true, full: false },
            { name: 'password', label: editing ? 'New password (optional)' : 'Password', type: 'password', required: !editing, omitIfEmpty: true, full: false, help: passwordHelp, autocomplete: 'new-password' },
            { name: 'phone', label: 'Phone', full: false }, { name: 'specialization', label: 'Specialization', full: false },
            { name: 'bio', label: 'Short bio', type: 'textarea', rows: 3 },
            { name: 'status', label: 'Status', type: 'select', required: true, options: statuses(['active', 'inactive']), full: false },
        ];
        listPage(main, {
            title: 'Trainers', subtitle: 'Manage instructors and their accounts.', endpoint: '/api/admin/manage/trainers',
            search: 'Search name, email or employee no…', filters: [{ name: 'status', label: 'All statuses', options: statuses(['active', 'inactive']) }],
            empty: ['No trainers yet', 'Add a trainer so batches can be assigned.'],
            columns: [
                { label: 'Trainer', html: (t) => `<p class="font-medium">${esc(t.name)}</p><p class="text-xs text-chocolate/60">${esc(t.email)}</p>` },
                { label: 'Employee no.', key: 'identifier' }, { label: 'Specialization', html: (t) => esc(t.trainer_profile?.specialization ?? '—') },
                { label: 'Batches', html: (t) => num(t.teaching_batches_count) }, { label: 'Status', html: (t) => badge(t.status) },
            ],
            create: { label: '+ New trainer', onClick: (reload) => openForm({ title: 'New trainer', fields: fields(false), values: { status: 'active' }, submitLabel: 'Create trainer', onSubmit: async (p) => { await api('/api/admin/manage/trainers', { method: 'POST', body: json(p) }); toast('Trainer created.'); reload(); } }) },
            actions: (t) => [{ key: 'edit', label: 'Edit' }, { key: 'password', label: 'Reset password' }, ...(t.status === 'active' ? [{ key: 'deactivate', label: 'Deactivate', danger: true }] : [])],
            async onAction(key, t, reload) {
                if (key === 'edit') {
                    await openForm({ title: `Edit ${t.name}`, fields: fields(true), values: { ...t, ...(t.trainer_profile || {}) }, onSubmit: async (p) => { await api(`/api/admin/manage/trainers/${t.id}`, { method: 'PUT', body: json(p) }); toast('Trainer updated.'); reload(); } });
                } else if (key === 'password') {
                    await openForm({ title: `Reset password — ${t.name}`, size: 'max-w-md', fields: [{ name: 'password', label: 'New password', type: 'password', required: true, help: passwordHelp, autocomplete: 'new-password' }], submitLabel: 'Reset password', onSubmit: async (p) => { await api(`/api/admin/manage/trainers/${t.id}/reset-password`, { method: 'POST', body: json(p) }); toast('Password reset.'); } });
                } else if (key === 'deactivate' && await confirmDialog(`Deactivate ${t.name}? Their batches stay assigned until you change them.`, { confirmLabel: 'Deactivate' })) {
                    await api(`/api/admin/manage/trainers/${t.id}`, { method: 'DELETE' }); toast('Trainer deactivated.'); reload();
                }
            },
        });
    },

    'admin-courses'({ main }) {
        const fields = () => [
            { name: 'title', label: 'Course title', required: true }, { name: 'code', label: 'Course code', full: false, help: 'Unique, e.g. WEB-101' },
            { name: 'category_id', label: 'Category', type: 'select', numeric: true, optionsLoader: categoryOpts, full: false },
            { name: 'level', label: 'Level', type: 'select', options: statuses(['beginner', 'intermediate', 'advanced']).map((o) => ({ value: o.label, label: o.label })), full: false },
            { name: 'duration_hours', label: 'Duration (hours)', type: 'number', min: 1, full: false },
            { name: 'description', label: 'Description', type: 'textarea', rows: 3 }, { name: 'learning_outcomes', label: 'Course objectives / outcomes', type: 'textarea', rows: 3 },
            { name: 'status', label: 'Status', type: 'select', required: true, options: statuses(['draft', 'active', 'archived']), full: false },
        ];
        const manageCategories = async () => {
            const modal = openModal({ title: 'Course categories', size: 'max-w-md', body: '<div data-cats></div>' });
            const draw = async () => {
                const { data } = await api('/api/admin/manage/categories');
                qs('[data-cats]', modal.el).innerHTML = `<form class="mb-4 flex gap-2" data-add><input class="input" name="name" placeholder="New category name" required maxlength="120" aria-label="Category name"><button class="btn-primary" type="submit">Add</button></form>
                ${data.length ? `<ul class="divide-y divide-chocolate/10">${data.map((c) => `<li class="flex items-center justify-between py-2 text-sm"><span>${esc(c.name)}</span><button class="btn-danger btn-sm" data-del="${c.id}">Remove</button></li>`).join('')}</ul>` : emptyState('No categories yet')}`;
            };
            on(modal.el, 'submit', '[data-add]', async (e, form) => { e.preventDefault(); try { await api('/api/admin/manage/categories', { method: 'POST', body: json({ name: form.elements.name.value.trim() }) }); await draw(); } catch (err) { toast(err.message, 'error'); } });
            on(modal.el, 'click', '[data-del]', async (e, b) => { if (await confirmDialog('Remove this category? Courses keep working without it.')) { try { await api(`/api/admin/manage/categories/${b.dataset.del}`, { method: 'DELETE' }); await draw(); } catch (err) { toast(err.message, 'error'); } } });
            draw();
        };
        const lp = listPage(main, {
            title: 'Courses', subtitle: 'Define what you teach.', endpoint: '/api/admin/manage/courses', search: 'Search title or code…',
            filters: [{ name: 'status', label: 'All statuses', options: statuses(['draft', 'active', 'archived']) }],
            empty: ['No courses yet', 'Create a course, then open batches for it.'],
            columns: [
                { label: 'Course', html: (c) => `<p class="font-medium">${esc(c.title)}</p><p class="text-xs text-chocolate/60">${esc(c.code ?? '')}</p>` },
                { label: 'Category', html: (c) => esc(c.category?.name ?? '—') }, { label: 'Level', html: (c) => esc(c.level ?? '—') },
                { label: 'Duration', html: (c) => (c.duration_hours ? `${c.duration_hours} h` : '—') }, { label: 'Status', html: (c) => badge(c.status) },
            ],
            create: { label: '+ New course', onClick: (reload) => openForm({ title: 'New course', fields: fields(), values: { status: 'draft' }, submitLabel: 'Create course', onSubmit: async (p) => { await api('/api/admin/manage/courses', { method: 'POST', body: json(p) }); toast('Course created.'); reload(); } }) },
            actions: (c) => [{ key: 'edit', label: 'Edit' }, ...(c.status !== 'archived' ? [{ key: 'archive', label: 'Archive', danger: true }] : [])],
            async onAction(key, c, reload) {
                if (key === 'edit') await openForm({ title: 'Edit course', fields: fields(), values: c, onSubmit: async (p) => { await api(`/api/admin/manage/courses/${c.id}`, { method: 'PUT', body: json(p) }); toast('Course updated.'); reload(); } });
                else if (await confirmDialog(`Archive “${c.title}”? Existing batches and records are kept.`, { confirmLabel: 'Archive' })) { await api(`/api/admin/manage/courses/${c.id}`, { method: 'DELETE' }); toast('Course archived.'); reload(); }
            },
        });
        const btn = document.createElement('button');
        btn.className = 'btn-ghost'; btn.textContent = 'Categories'; btn.addEventListener('click', manageCategories);
        qs('[data-header-actions]', main).prepend(btn);
        return lp;
    },

    'admin-batches'({ main }) {
        const fields = () => [
            { name: 'name', label: 'Batch name', required: true, full: false },
            { name: 'course_id', label: 'Course', type: 'select', required: true, numeric: true, optionsLoader: courseOpts, full: false },
            { name: 'trainer_id', label: 'Trainer', type: 'select', numeric: true, optionsLoader: trainerOpts, full: false },
            { name: 'capacity', label: 'Capacity', type: 'number', min: 1, full: false },
            { name: 'starts_at', label: 'Start date', type: 'date', full: false }, { name: 'ends_at', label: 'End date', type: 'date', full: false },
            { name: 'status', label: 'Status', type: 'select', required: true, options: statuses(['draft', 'active', 'archived']), full: false },
            { name: 'schedules', label: 'Weekly schedule', type: 'schedules' },
        ];
        listPage(main, {
            title: 'Batches', subtitle: 'Cohorts, trainers and class schedules.', endpoint: '/api/admin/manage/batches',
            filters: [{ name: 'status', label: 'All statuses', options: statuses(['draft', 'active', 'archived']) }],
            empty: ['No batches yet', 'Create a batch to start enrolling students.'],
            columns: [
                { label: 'Batch', html: (b) => `<p class="font-medium">${esc(b.name)}</p><p class="text-xs text-chocolate/60">${esc(b.course?.title ?? '')}</p>` },
                { label: 'Trainer', html: (b) => esc(b.trainer?.name ?? 'Unassigned') },
                { label: 'Schedule', html: (b) => (b.schedules?.length ? b.schedules.map((s) => `${days[s.day_of_week].slice(0, 3)} ${String(s.starts_at).slice(0, 5)}`).join(', ') : '—') },
                { label: 'Dates', html: (b) => `${fmtDate(b.starts_at)} → ${fmtDate(b.ends_at)}` },
                { label: 'Enrolled', html: (b) => `${num(b.enrollments_count)}${b.capacity ? ` / ${num(b.capacity)}` : ''}` }, { label: 'Status', html: (b) => badge(b.status) },
            ],
            create: { label: '+ New batch', onClick: (reload) => openForm({ title: 'New batch', fields: fields(), values: { status: 'draft' }, submitLabel: 'Create batch', onSubmit: async (p) => { await api('/api/admin/manage/batches', { method: 'POST', body: json(p) }); toast('Batch created.'); reload(); } }) },
            actions: (b) => [{ key: 'edit', label: 'Edit' }, ...(b.status !== 'archived' ? [{ key: 'archive', label: 'Archive', danger: true }] : [])],
            async onAction(key, b, reload) {
                if (key === 'edit') await openForm({ title: 'Edit batch', fields: fields(), values: { ...b, starts_at: toDateInput(b.starts_at), ends_at: toDateInput(b.ends_at) }, onSubmit: async (p) => { await api(`/api/admin/manage/batches/${b.id}`, { method: 'PUT', body: json(p) }); toast('Batch updated.'); reload(); } });
                else if (await confirmDialog(`Archive “${b.name}”? Enrollments and history are preserved.`, { confirmLabel: 'Archive' })) { await api(`/api/admin/manage/batches/${b.id}`, { method: 'DELETE' }); toast('Batch archived.'); reload(); }
            },
        });
    },

    'admin-enrollments'({ main }) {
        const setStatus = async (e, status, reload) => { await api(`/api/admin/manage/enrollments/${e.id}`, { method: 'PUT', body: json({ batch_id: e.batch_id, student_id: e.student_id, status }) }); toast('Enrollment updated.'); reload(); };
        listPage(main, {
            title: 'Enrollments', subtitle: 'Place students into batches and track their status.', endpoint: '/api/admin/manage/enrollments',
            filters: [{ name: 'status', label: 'All statuses', options: statuses(['active', 'completed', 'withdrawn']) }],
            empty: ['No enrollments yet', 'Enroll a student into a batch.'],
            columns: [
                { label: 'Student', html: (e) => `<p class="font-medium">${esc(e.student?.name ?? '—')}</p><p class="text-xs text-chocolate/60">${esc(e.student?.identifier ?? '')}</p>` },
                { label: 'Course', html: (e) => esc(e.batch?.course?.title ?? '—') }, { label: 'Batch', html: (e) => esc(e.batch?.name ?? '—') },
                { label: 'Enrolled', html: (e) => fmtDate(e.enrolled_at ?? e.created_at) }, { label: 'Status', html: (e) => badge(e.status) },
            ],
            create: { label: '+ Enroll student', onClick: (reload) => openForm({ title: 'Enroll a student', size: 'max-w-lg', submitLabel: 'Enroll', fields: [
                { name: 'student_id', label: 'Student', type: 'select', required: true, numeric: true, optionsLoader: studentOpts }, { name: 'batch_id', label: 'Batch', type: 'select', required: true, numeric: true, optionsLoader: batchOpts }],
            onSubmit: async (p) => { await api('/api/admin/manage/enrollments', { method: 'POST', body: json(p) }); toast('Student enrolled.'); reload(); } }) },
            actions: (e) => (e.status === 'active' ? [{ key: 'completed', label: 'Mark completed' }, { key: 'withdrawn', label: 'Withdraw', danger: true }] : [{ key: 'active', label: 'Reactivate' }]),
            async onAction(key, e, reload) {
                if (key === 'withdrawn' && !await confirmDialog(`Withdraw ${e.student?.name} from this batch?`, { confirmLabel: 'Withdraw' })) return;
                await setStatus(e, key, reload);
            },
        });
    },

    'admin-fees'({ main }) {
        const history = (fee) => {
            const rows = fee.payments || [];
            openModal({ title: `Payments — ${fee.student?.name ?? ''}`, size: 'max-w-xl', body: rows.length ? renderTable([{ label: 'Date', html: (p) => fmtDate(p.paid_at) }, { label: 'Amount', html: (p) => money(p.amount) }, { label: 'Receipt', html: (p) => esc(p.receipt_reference ?? '—') }, { label: 'Notes', html: (p) => esc(p.notes ?? '—') }], rows) : emptyState('No payments recorded') });
        };
        listPage(main, {
            title: 'Fees & payments', subtitle: 'Assign fees and record instalments.', endpoint: '/api/admin/manage/fees',
            empty: ['No fee records yet', 'Assign a fee to a student in a batch.'],
            columns: [
                { label: 'Student', html: (f) => esc(f.student?.name ?? '—') }, { label: 'Batch', html: (f) => esc(f.batch?.name ?? '—') },
                { label: 'Assigned', html: (f) => money(f.assigned_amount) }, { label: 'Paid', html: (f) => money(f.paid_amount) },
                { label: 'Outstanding', html: (f) => money(Math.max(0, f.assigned_amount - f.paid_amount)) }, { label: 'Status', html: (f) => badge(f.status) },
            ],
            create: { label: '+ Assign fee', onClick: (reload) => openForm({ title: 'Assign fee', size: 'max-w-lg', submitLabel: 'Save fee', fields: [
                { name: 'student_id', label: 'Student', type: 'select', required: true, numeric: true, optionsLoader: studentOpts }, { name: 'batch_id', label: 'Batch', type: 'select', required: true, numeric: true, optionsLoader: batchOpts },
                { name: 'assigned_amount', label: 'Total fee', type: 'number', min: 0, step: '0.01', required: true }, { name: 'notes', label: 'Notes', type: 'textarea', rows: 2 }],
            onSubmit: async (p) => { await api('/api/admin/manage/fees', { method: 'POST', body: json(p) }); toast('Fee saved.'); reload(); } }) },
            actions: (f) => [{ key: 'pay', label: 'Record payment' }, { key: 'history', label: 'History' }, { key: 'edit', label: 'Edit' }, ...(f.status !== 'waived' ? [{ key: 'waive', label: 'Waive', danger: true }] : [])],
            async onAction(key, f, reload) {
                if (key === 'history') history(f);
                else if (key === 'pay') await openForm({ title: `Record payment — ${f.student?.name}`, size: 'max-w-lg', submitLabel: 'Save payment', fields: [
                    { name: 'amount', label: 'Amount', type: 'number', min: 0.01, step: '0.01', required: true, full: false }, { name: 'paid_at', label: 'Payment date', type: 'date', required: true, full: false },
                    { name: 'receipt_reference', label: 'Receipt / reference' }, { name: 'notes', label: 'Notes', type: 'textarea', rows: 2 }], values: { paid_at: new Date().toISOString().slice(0, 10) },
                onSubmit: async (p) => { await api(`/api/admin/manage/fees/${f.id}/payments`, { method: 'POST', body: json(p) }); toast('Payment recorded.'); reload(); } });
                else if (key === 'edit') await openForm({ title: 'Edit fee', size: 'max-w-lg', fields: [{ name: 'assigned_amount', label: 'Total fee', type: 'number', min: 0, step: '0.01', required: true }, { name: 'notes', label: 'Notes', type: 'textarea', rows: 2 }], values: f,
                    onSubmit: async (p) => { await api(`/api/admin/manage/fees/${f.id}`, { method: 'PUT', body: json(p) }); toast('Fee updated.'); reload(); } });
                else if (await confirmDialog('Waive the remaining fee for this student?', { confirmLabel: 'Waive' })) { await api(`/api/admin/manage/fees/${f.id}`, { method: 'DELETE' }); toast('Fee waived.'); reload(); }
            },
        });
    },

    'admin-certificates'({ main }) {
        listPage(main, {
            title: 'Certificates', subtitle: 'Review, revoke or reinstate certificates issued after result approval.', endpoint: '/api/admin/manage/certificates',
            empty: ['No certificates issued', 'Certificates appear here after a passing final result is approved.'],
            columns: [
                { label: 'Certificate ID', html: (c) => `<a class="font-mono text-xs underline" target="_blank" rel="noopener" href="/certificate.html?id=${encodeURIComponent(c.identifier)}">${esc(c.identifier)}</a>` },
                { label: 'Student', html: (c) => esc(c.student?.name ?? '—') }, { label: 'Course', html: (c) => esc(c.batch?.course?.title ?? '—') },
                { label: 'Issued', html: (c) => fmtDate(c.issued_at) }, { label: 'Status', html: (c) => badge(c.status) },
            ],
            actions: (c) => (c.status === 'issued' ? [{ key: 'revoke', label: 'Revoke', danger: true }] : [{ key: 'reinstate', label: 'Reinstate' }]),
            async onAction(key, c, reload) {
                if (key === 'revoke' && !await confirmDialog('Revoke this certificate? It will no longer verify.', { confirmLabel: 'Revoke' })) return;
                await api(`/api/admin/manage/certificates/${c.id}`, { method: 'PUT', body: json({ status: key === 'revoke' ? 'revoked' : 'issued' }) }); toast('Certificate updated.'); reload();
            },
        });
    },

    async 'admin-approvals'({ main }) {
        main.innerHTML = pageHeader('Result approvals', 'Review final results submitted by trainers.') + skeleton(4);
        try {
            const batches = await fetchAll('/api/admin/manage/batches');
            listPage(main, {
                title: 'Result approvals', subtitle: 'Approve or return final results before certificates are issued.',
                endpoint: '/api/admin/final-results',
                filters: [
                    { name: 'batch_id', label: 'All batches', options: batches.map((b) => ({ value: b.id, label: `${b.name} — ${b.course?.title ?? ''}` })) },
                    { name: 'status', label: 'All statuses', options: statuses(['pending', 'approved', 'rejected']) },
                ],
                empty: ['No final results found', 'Trainer submissions will appear here for review.'],
                columns: [
                    { label: 'Student', html: (r) => `<p class="font-medium">${esc(r.student?.name ?? '—')}</p><p class="text-xs text-chocolate/60">${esc(r.student?.identifier ?? '')}</p>` },
                    { label: 'Batch / course', html: (r) => `<p>${esc(r.batch?.name ?? '—')}</p><p class="text-xs text-chocolate/60">${esc(r.batch?.course?.title ?? '')}</p>` },
                    { label: 'Trainer', html: (r) => esc(r.trainer?.name ?? '—') },
                    { label: 'Outcome', html: (r) => `${esc(r.outcome)}${r.grade ? ` · ${esc(r.grade)}` : ''}${r.percentage !== null ? ` · ${esc(r.percentage)}%` : ''}` },
                    { label: 'Status', html: (r) => badge(r.status) },
                    { label: 'Submitted', html: (r) => fmtDateTime(r.submitted_at) },
                ],
                actions: (r) => (r.status === 'pending' ? [{ key: 'approve', label: 'Approve' }, { key: 'reject', label: 'Reject', danger: true }] : []),
                async onAction(key, r, reload) {
                    if (key === 'approve') {
                        if (!await confirmDialog(`Approve ${r.student?.name ?? 'this student'}'s ${r.outcome} result?`, { confirmLabel: 'Approve', danger: false })) return;
                        await api(`/api/admin/final-results/${r.id}/approve`, { method: 'POST', body: json({}) });
                        toast('Final result approved.'); reload();
                    } else {
                        await openForm({
                            title: `Reject result — ${r.student?.name ?? 'Student'}`,
                            size: 'max-w-lg',
                            submitLabel: 'Reject result',
                            fields: [{ name: 'review_note', label: 'Reason for rejection', type: 'textarea', rows: 4, required: true, help: 'This note is sent to the trainer.' }],
                            onSubmit: async (p) => {
                                await api(`/api/admin/final-results/${r.id}/reject`, { method: 'POST', body: json(p) });
                                toast('Result returned to the trainer.'); reload();
                            },
                        });
                    }
                },
            });
        } catch (e) {
            main.innerHTML = pageHeader('Result approvals') + errorState(e.message);
        }
    },

    'admin-announcements'({ main }) {
        const fields = () => [
            { name: 'title', label: 'Title', required: true },
            { name: 'scope', label: 'Audience', type: 'select', required: true, options: [{ value: 'global', label: 'Everyone' }, { value: 'course', label: 'A course' }, { value: 'batch', label: 'A batch' }], full: false },
            { name: 'course_id', label: 'Course (if audience is a course)', type: 'select', numeric: true, optionsLoader: courseOpts, full: false },
            { name: 'batch_id', label: 'Batch (if audience is a batch)', type: 'select', numeric: true, optionsLoader: batchOpts, full: false },
            { name: 'body', label: 'Message', type: 'textarea', rows: 5, required: true },
        ];
        listPage(main, {
            title: 'Announcements', subtitle: 'Broadcast news to everyone, a course or a batch.', endpoint: '/api/admin/manage/announcements',
            empty: ['No announcements yet', 'Publish your first announcement.'],
            columns: [
                { label: 'Announcement', html: (a) => `<p class="font-medium">${esc(a.title)}</p><p class="line-clamp-1 text-xs text-chocolate/60">${esc(a.body)}</p>` },
                { label: 'Audience', html: (a) => esc(a.scope === 'global' ? 'Everyone' : a.scope === 'course' ? `Course: ${a.course?.title ?? '—'}` : `Batch: ${a.batch?.name ?? '—'}`) },
                { label: 'Published', html: (a) => fmtDateTime(a.published_at) },
            ],
            create: { label: '+ New announcement', onClick: (reload) => openForm({ title: 'New announcement', fields: fields(), values: { scope: 'global' }, submitLabel: 'Publish', onSubmit: async (p) => { await api('/api/admin/manage/announcements', { method: 'POST', body: json(p) }); toast('Announcement published.'); reload(); } }) },
            actions: () => [{ key: 'edit', label: 'Edit' }, { key: 'delete', label: 'Delete', danger: true }],
            async onAction(key, a, reload) {
                if (key === 'edit') await openForm({ title: 'Edit announcement', fields: fields(), values: a, onSubmit: async (p) => { await api(`/api/admin/manage/announcements/${a.id}`, { method: 'PUT', body: json(p) }); toast('Announcement updated.'); reload(); } });
                else if (await confirmDialog('Delete this announcement permanently?', { confirmLabel: 'Delete' })) { await api(`/api/admin/manage/announcements/${a.id}`, { method: 'DELETE' }); toast('Announcement deleted.'); reload(); }
            },
        });
    },

    async 'admin-reports'({ main }) {
        const exports = ['students', 'enrollments', 'fees', 'attendance'].map((t) => `<a class="btn-ghost btn-sm" href="/api/admin/reports/export/${t}">Export ${t} (CSV)</a>`).join('');
        main.innerHTML = pageHeader('Reports & analytics', 'Enrollment, attendance, performance and finance at a glance.') + skeleton(6);
        try {
            const { data: r } = await api('/api/admin/reports/overview');
            main.innerHTML = pageHeader('Reports & analytics', 'Enrollment, attendance, performance and finance at a glance.', exports) + `
            <div class="grid gap-4 sm:grid-cols-3">
                <section class="card p-5">${donut(r.completion_rate, 'Enrollment completion rate')}</section>
                <section class="card p-5">${donut(r.assignment_performance.average_percentage ?? 0, `Average assignment score (${r.assignment_performance.graded_submissions} graded)`)}</section>
                <section class="card p-5"><p class="text-xs font-semibold uppercase tracking-wide text-chocolate/60">Fee collection</p><p class="mt-2 text-2xl font-semibold">${money(r.fees.paid)}</p><p class="text-xs text-chocolate/60">of ${money(r.fees.assigned)} assigned · ${money(r.fees.outstanding)} outstanding</p></section>
            </div>
            <div class="mt-6 grid gap-6 lg:grid-cols-2">
                <section class="card p-5"><h2 class="mb-4 font-semibold">Enrollments by course</h2>${barList(r.enrollments_by_course.map((c) => ({ label: c.title, value: Number(c.total), text: `${c.total} (${c.completed} completed)` })))}</section>
                <section class="card p-5"><h2 class="mb-4 font-semibold">Attendance by batch</h2>${barList(r.attendance_by_batch.map((b) => ({ label: b.name, value: b.percentage, max: 100, text: pct(b.percentage) })), { empty: 'No attendance recorded yet.' })}</section>
                <section class="card p-5 lg:col-span-2"><h2 class="mb-4 font-semibold">Enrollments per month</h2>${columnChart(r.enrollments_by_month.map((m) => ({ label: m.month, value: m.total })))}</section>
            </div>`;
        } catch (e) { main.innerHTML = pageHeader('Reports & analytics') + errorState(e.message); }
    },

    async 'admin-settings'({ main }) {
        main.innerHTML = pageHeader('Settings & audit log', 'Organization details, policies and a record of sensitive actions.') + `<div class="grid gap-6 xl:grid-cols-[26rem_1fr]"><section class="card p-5" data-settings>${skeleton(5)}</section><section class="card overflow-hidden"><div class="border-b border-chocolate/10 px-5 py-4"><h2 class="font-semibold">Audit log</h2></div><div data-audit></div></section></div>`;
        try {
            const { data: s } = await api('/api/admin/settings');
            const box = qs('[data-settings]', main);
            box.innerHTML = `<h2 class="mb-4 font-semibold">Organization & policies</h2><form class="space-y-4" novalidate>
                <div><label class="label" for="s-name">Organization name</label><input class="input" id="s-name" name="organization_name" required value="${esc(s.organization_name)}"></div>
                <div><label class="label" for="s-mail">Contact email</label><input class="input" id="s-mail" type="email" name="contact_email" value="${esc(s.contact_email ?? '')}"></div>
                <div><label class="label" for="s-phone">Contact phone</label><input class="input" id="s-phone" name="contact_phone" value="${esc(s.contact_phone ?? '')}"></div>
                <div><label class="label" for="s-addr">Address</label><textarea class="input" id="s-addr" name="address" rows="2">${esc(s.address ?? '')}</textarea></div>
                <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="leave_counts_as_present" class="mt-0.5 h-4 w-4 accent-chocolate" ${s.leave_counts_as_present ? 'checked' : ''}><span>Approved leave counts as attended in attendance percentages</span></label>
                <div><label class="label" for="s-att">Minimum attendance for certificates (%)</label><input class="input" id="s-att" type="number" min="0" max="100" name="certificate_min_attendance" value="${esc(s.certificate_min_attendance)}"><p class="mt-1 text-xs text-chocolate/60">0 disables the check.</p></div>
                <p class="hidden rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800" data-err role="alert"></p>
                <button class="btn-primary" type="submit">Save settings</button></form>`;
            qs('form', box).addEventListener('submit', async (e) => {
                e.preventDefault();
                const f = e.target.elements; const btn = qs('[type=submit]', e.target); const err = qs('[data-err]', e.target);
                err.classList.add('hidden'); btn.disabled = true;
                try {
                    await api('/api/admin/settings', { method: 'PUT', body: json({ organization_name: f.organization_name.value.trim(), contact_email: f.contact_email.value.trim() || null, contact_phone: f.contact_phone.value.trim() || null, address: f.address.value.trim() || null, leave_counts_as_present: f.leave_counts_as_present.checked, certificate_min_attendance: Number(f.certificate_min_attendance.value || 0) }) });
                    toast('Settings saved.');
                } catch (ex) { err.textContent = ex.message; err.classList.remove('hidden'); } finally { btn.disabled = false; }
            });
        } catch (e) { qs('[data-settings]', main).innerHTML = errorState(e.message); }
        listPage(qs('[data-audit]', main), { embedded: true, endpoint: '/api/admin/audit-logs', search: 'Filter by action, e.g. student.created', empty: ['No audit entries yet'],
            columns: [{ label: 'When', html: (l) => fmtDateTime(l.created_at) }, { label: 'Actor', html: (l) => esc(l.actor ?? 'System') }, { label: 'Action', html: (l) => `<code class="text-xs">${esc(l.action)}</code>` }, { label: 'IP', html: (l) => esc(l.ip_address ?? '—') }] });
    },
};
