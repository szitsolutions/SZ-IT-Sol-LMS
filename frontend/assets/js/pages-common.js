import { api, errorState, esc, json, openForm, pageHeader, qs, skeleton, toast, toDateInput } from './core.js';

const passwordHelp = 'At least 12 characters with upper & lower case letters and a number.';

export async function profilePage({ main, role }) {
    main.innerHTML = pageHeader('My profile', 'Update your details and keep your account secure.') + `<div data-body>${skeleton(5)}</div>`;
    try {
        const { data } = await api('/api/profile');
        const p = data.profile || {};
        const extra = role === 'student'
            ? `<div><label class="label" for="p-dob">Date of birth</label><input class="input" id="p-dob" type="date" name="date_of_birth" value="${esc(toDateInput(p.date_of_birth))}"></div>
               <div><label class="label" for="p-gn">Guardian name</label><input class="input" id="p-gn" name="guardian_name" value="${esc(p.guardian_name ?? '')}"></div>
               <div><label class="label" for="p-gp">Guardian phone</label><input class="input" id="p-gp" name="guardian_phone" value="${esc(p.guardian_phone ?? '')}"></div>
               <div class="sm:col-span-2"><label class="label" for="p-ad">Address</label><textarea class="input" id="p-ad" name="address" rows="2">${esc(p.address ?? '')}</textarea></div>`
            : role === 'trainer'
                ? `<div><label class="label" for="p-sp">Specialization</label><input class="input" id="p-sp" name="specialization" value="${esc(p.specialization ?? '')}"></div>
                   <div class="sm:col-span-2"><label class="label" for="p-bio">Bio</label><textarea class="input" id="p-bio" name="bio" rows="3">${esc(p.bio ?? '')}</textarea></div>` : '';
        qs('[data-body]', main).innerHTML = `<div class="grid gap-6 lg:grid-cols-2">
        <section class="card p-5"><h2 class="mb-4 font-semibold">Personal details</h2><form class="grid gap-4 sm:grid-cols-2" data-profile novalidate>
            <div class="sm:col-span-2"><label class="label" for="p-name">Full name</label><input class="input" id="p-name" name="name" required maxlength="120" value="${esc(data.name)}"></div>
            <div><label class="label" for="p-mail">Email</label><input class="input bg-cream/50" id="p-mail" value="${esc(data.email)}" disabled><p class="mt-1 text-xs text-chocolate/60">Ask an administrator to change your email.</p></div>
            ${data.identifier ? `<div><label class="label" for="p-id">${role === 'student' ? 'Student ID' : 'Employee no.'}</label><input class="input bg-cream/50" id="p-id" value="${esc(data.identifier)}" disabled></div>` : ''}
            ${role === 'admin' ? '' : `<div><label class="label" for="p-ph">Phone</label><input class="input" id="p-ph" name="phone" maxlength="30" value="${esc(p.phone ?? '')}"></div>`}${extra}
            <p class="hidden rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800 sm:col-span-2" data-err role="alert"></p>
            <div class="sm:col-span-2"><button class="btn-primary" type="submit">Save changes</button></div></form></section>
        <section class="card p-5"><h2 class="mb-4 font-semibold">Change password</h2><form class="space-y-4" data-password novalidate>
            <div><label class="label" for="pw-cur">Current password</label><input class="input" id="pw-cur" name="current_password" type="password" autocomplete="current-password" required></div>
            <div><label class="label" for="pw-new">New password</label><input class="input" id="pw-new" name="password" type="password" autocomplete="new-password" required><p class="mt-1 text-xs text-chocolate/60">${passwordHelp}</p></div>
            <div><label class="label" for="pw-conf">Confirm new password</label><input class="input" id="pw-conf" name="password_confirmation" type="password" autocomplete="new-password" required></div>
            <p class="hidden rounded border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800" data-err role="alert"></p>
            <button class="btn-primary" type="submit">Update password</button></form></section></div>`;
        const bind = (selector, run) => qs(selector, main).addEventListener('submit', async (e) => {
            e.preventDefault();
            const form = e.target; const err = qs('[data-err]', form); const btn = qs('[type=submit]', form);
            err.classList.add('hidden'); btn.disabled = true;
            try { await run(Object.fromEntries(new FormData(form).entries()), form); } catch (ex) { err.textContent = ex.message; err.classList.remove('hidden'); } finally { btn.disabled = false; }
        });
        bind('[data-profile]', async (values) => {
            const payload = Object.fromEntries(Object.entries(values).map(([k, v]) => [k, String(v).trim() === '' ? null : String(v).trim()]));
            if (!payload.name) throw new Error('Name is required.');
            await api('/api/profile', { method: 'PUT', body: json(payload) });
            toast('Profile updated.');
        });
        bind('[data-password]', async (values, form) => {
            if (values.password !== values.password_confirmation) throw new Error('The password confirmation does not match.');
            await api('/api/profile/password', { method: 'PUT', body: json(values) });
            form.reset(); toast('Password updated.');
        });
    } catch (e) { qs('[data-body]', main).innerHTML = errorState(e.message); }
}
