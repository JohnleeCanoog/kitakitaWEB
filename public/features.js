/* =============================================================
   KitaKita - added features (loaded after script.js, uses its helpers):
   messages, weekly availability, announcements, account standing
   (warnings, strikes, appeals), and the admin tools for them plus the activity log.
   Every value that comes from a person or the server goes through esc() before it is shown.
   ============================================================= */

Object.assign(VIEW_TARGETS, {
  'messages': ['#conversationList'], 'availability': ['#availabilityRows'], 'announcements': ['#announcementList'],
  'standing': ['#standingList'], 'admin-discipline': ['#appealList', '#flagList', '#strikeTable'],
  'admin-announcements': ['#adminAnnouncementList'], 'admin-activity': ['#activityTable']
});

const fmtWhen = iso => iso ? new Date(iso).toLocaleString('en-PH', { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }) : '';
const emptyCard = text => `<div class="card p-4 text-center text-muted">${text}</div>`;
const KIND_LABEL = { warning: 'Warning', strike: 'Strike' };

/* ---------------- one reusable "write a reason" pop-up ---------------- */
let reasonSubmit = null;
function askReason({ title, help = '', label = 'Reason', button = 'Save', withKind = false, min = 5, onSubmit }) {
  $('#reasonTitle').textContent = title;
  $('#reasonHelp').textContent = help;
  $('#reasonLabel').textContent = label;
  $('#reasonSubmit').textContent = button;
  $('#reasonKindWrap').classList.toggle('d-none', !withKind);
  $('#reasonKind').value = 'warning';
  $('#reasonText').value = '';
  $('#reasonText').minLength = min;
  hideError('reasonError');
  reasonSubmit = onSubmit;
  modal('reasonModal').show();
}
$('#reasonForm').addEventListener('submit', async e => {
  e.preventDefault();
  const text = $('#reasonText').value.trim();
  if (text.length < $('#reasonText').minLength) {
    return showError('reasonError', `Please write at least ${$('#reasonText').minLength} characters.`);
  }
  hideError('reasonError');
  await busy($('#reasonSubmit'), async () => {
    try {
      await reasonSubmit(text, $('#reasonKind').value);
      modal('reasonModal').hide();
      refresh();
    } catch (err) {
      if (!err.handled) showError('reasonError', errorText(err));
    }
  });
});

/* ---------------- messages ---------------- */
let chatApplication = null;

async function updateMessageBadge() {
  if (!session || session.role === 'admin' || session.account_status === 'suspended') return;
  try {
    const { unread } = await api('GET', '/conversations');
    $$('[data-msg-badge]').forEach(b => { b.textContent = unread; b.classList.toggle('d-none', !unread); });
  } catch (e) { /* the badge is optional */ }
}

renderers['messages'] = async function (t) {
  const data = await api('GET', '/conversations');
  if (t !== renderToken) return;
  $$('[data-msg-badge]').forEach(b => { b.textContent = data.unread; b.classList.toggle('d-none', !data.unread); });
  $('#conversationList').innerHTML = data.items.length ? data.items.map(c => `
    <button type="button" class="row-card conv-item" data-action="open-chat" data-id="${c.application_id}">
      <i class="bi bi-chat-dots fs-4 text-brand"></i>
      <span class="conv-text">
        <span class="fw-bold d-block">${esc(c.with)} ${c.unread ? `<span class="badge rounded-pill text-bg-danger">${c.unread} new</span>` : ''}</span>
        <span class="small text-muted d-block">About: ${esc(c.job_title)}</span>
        <span class="small d-block conv-last">${c.last_message ? esc(c.last_message) : '<span class="text-muted">No messages yet. Say hello.</span>'}</span>
      </span>
      <span class="small text-muted text-nowrap">${fmtWhen(c.last_at)}</span>
    </button>`).join('')
    : emptyCard(session.role === 'student'
      ? 'No conversations yet. Apply for a job and you can message the employer here.'
      : 'No conversations yet. When someone applies to your job, you can message them here.');
};

function drawChat(data) {
  $('#chatTitle').textContent = data.with;
  $('#chatSub').textContent = 'About: ' + data.job_title;
  $('#chatBody').innerHTML = data.items.length ? data.items.map(m => `
    <div class="chat-msg ${m.mine ? 'mine' : ''}">${esc(m.body)}<small>${fmtWhen(m.sent_at)}</small></div>`).join('')
    : '<div class="text-center text-muted small my-auto">No messages yet.</div>';
  $('#chatForm').classList.toggle('d-none', !data.can_send);
  $('#chatBody').scrollTop = $('#chatBody').scrollHeight;
}

async function openChat(applicationId) {
  chatApplication = Number(applicationId);
  hideError('chatError');
  $('#chatInput').value = '';
  $('#chatBody').innerHTML = loadingHtml;
  modal('chatModal').show();
  try {
    drawChat(await api('GET', `/applications/${chatApplication}/messages`));
    updateMessageBadge();
  } catch (e) {
    if (!e.handled) $('#chatBody').innerHTML = errorBox(errorText(e));
  }
}
$('#chatForm').addEventListener('submit', async e => {
  e.preventDefault();
  const body = $('#chatInput').value.trim();
  if (!body) return;
  hideError('chatError');
  await busy($('#chatForm button[type=submit]'), async () => {
    try {
      await api('POST', `/applications/${chatApplication}/messages`, { body: { body } });
      $('#chatInput').value = '';
      drawChat(await api('GET', `/applications/${chatApplication}/messages`));
    } catch (err) {
      if (!err.handled) showError('chatError', errorText(err));
    }
  });
});
$('#chatModal').addEventListener('shown.bs.modal', () => { $('#chatBody').scrollTop = $('#chatBody').scrollHeight; $('#chatInput').focus(); });
$('#chatModal').addEventListener('hidden.bs.modal', () => { chatApplication = null; if (currentView === 'messages') refresh(); });

/* ---------------- weekly availability (job seeker) ---------------- */
const WEEK = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

renderers['availability'] = async function (t) {
  const data = await api('GET', '/me/availability');
  if (t !== renderToken) return;
  const byDay = {};
  data.items.forEach(i => { if (!byDay[i.day]) byDay[i.day] = i; });
  $('#availabilityRows').innerHTML = WEEK.map(day => {
    const slot = byDay[day];
    return `
      <div class="avail-row" data-day="${day}">
        <div class="form-check">
          <input class="form-check-input" type="checkbox" id="av${day}" ${slot ? 'checked' : ''}>
          <label class="form-check-label fw-semibold" for="av${day}">${day}</label>
        </div>
        <div><label class="visually-hidden" for="avS${day}">${day} start time</label>
          <input type="time" class="form-control" id="avS${day}" value="${slot ? esc(slot.start) : '08:00'}"></div>
        <div><label class="visually-hidden" for="avE${day}">${day} end time</label>
          <input type="time" class="form-control" id="avE${day}" value="${slot ? esc(slot.end) : '17:00'}"></div>
      </div>`;
  }).join('');
  hideError('availabilityError');
};
$('#availabilityForm').addEventListener('submit', async e => {
  e.preventDefault();
  hideError('availabilityError');
  const items = WEEK.filter(day => $('#av' + day).checked)
    .map(day => ({ day, start: $('#avS' + day).value, end: $('#avE' + day).value }));
  await busy($('#availabilityForm button[type=submit]'), async () => {
    try {
      await api('PUT', '/me/availability', { body: { items } });
      toast('Availability saved.');
    } catch (err) {
      if (!err.handled) showError('availabilityError', (err.fields && err.fields.items) || errorText(err));
    }
  });
});

/** Used on the job seeker profile that employers and admins open. */
function availabilityHtml(items) {
  if (!items || !items.length) return '<span class="text-muted small">Not set</span>';
  return items.map(i => `<span class="badge badge-soft me-1 mb-1">${esc(i.day.slice(0, 3))} ${esc(i.start)}-${esc(i.end)}</span>`).join('');
}

/* ---------------- announcements ---------------- */
const announcementCard = (a, extra = '') => `
  <div class="row-card">
    <div class="d-flex flex-wrap justify-content-between gap-2">
      <h2 class="h6 fw-bold mb-1"><i class="bi bi-megaphone text-brand"></i> ${esc(a.title)}</h2>
      <span class="small text-muted">${fmtWhen(a.sent_at)}</span>
    </div>
    <p class="mb-0" style="white-space: pre-wrap">${esc(a.body)}</p>${extra}
  </div>`;

renderers['announcements'] = async function (t) {
  const { items } = await api('GET', '/announcements');
  if (t !== renderToken) return;
  $('#announcementList').innerHTML = items.length ? items.map(a => announcementCard(a)).join('') : emptyCard('No announcements yet.');
};

const AUDIENCE_LABEL = { all: 'Everyone', students: 'Job seekers', employers: 'Employers' };
renderers['admin-announcements'] = async function (t) {
  const { items } = await api('GET', '/admin/announcements');
  if (t !== renderToken) return;
  $('#adminAnnouncementList').innerHTML = items.length
    ? items.map(a => announcementCard(a, `<div class="small text-muted mt-2">Sent to ${esc(AUDIENCE_LABEL[a.audience] || a.audience)} (${a.recipients} people)${a.sent_by ? ' by ' + esc(a.sent_by) : ''}</div>`)).join('')
    : emptyCard('No announcements sent yet.');
};
$('#announcementForm').addEventListener('submit', async e => {
  e.preventDefault();
  const form = e.currentTarget;
  hideError('announcementError');
  if (!validate(form)) return;
  const body = { title: $('#annTitle').value.trim(), body: $('#annBody').value.trim(), audience: $('#annAudience').value };
  confirmAction(`Send this announcement to ${AUDIENCE_LABEL[body.audience].toLowerCase()}?`, async () => {
    try {
      const sent = await api('POST', '/admin/announcements', { body });
      resetForm(form);
      toast(`Announcement sent to ${sent.recipients} people.`);
      return refresh();
    } catch (err) {
      if (!err.handled) showError('announcementError', errorText(err));
    }
  }, { label: 'Send', tone: 'brand', icon: 'megaphone' });
});

/* ---------------- account standing (job seeker / employer) ---------------- */
const strikeMeter = (active, limit) =>
  `<span class="strike-meter" aria-hidden="true">${Array.from({ length: limit }, (_, i) => `<span class="${i < active ? 'on' : ''}"></span>`).join('')}</span>`;

renderers['standing'] = async function (t) {
  const data = await api('GET', '/me/strikes');
  if (t !== renderToken) return;
  $('#standingIntro').textContent =
    `A warning is only a notice. ${data.limit} active strikes suspend an account. You can appeal each one once, within ${data.appeal_days} days.`;
  const sus = data.suspension;
  $('#suspensionBox').innerHTML = sus ? `
    <div class="card border-danger p-3 mb-3">
      <h2 class="h5 fw-bold text-danger mb-1"><i class="bi bi-slash-circle"></i> Your account is suspended</h2>
      <p class="mb-1">${esc(sus.reason || 'Suspended by the admin.')}</p>
      <div class="small text-muted">Since ${fmtWhen(sus.suspended_at)}. While suspended you can only read this page and send an appeal.</div>
      ${sus.appeal ? `<div class="small mt-2"><strong>Your appeal:</strong> ${statusBadge(sus.appeal.status)}
          ${sus.appeal.decision_reason ? `<div class="text-muted">Admin: ${esc(sus.appeal.decision_reason)}</div>` : ''}</div>`
        : sus.can_appeal ? `<div><button class="btn btn-brand btn-sm mt-2" data-action="appeal-suspension">Appeal this suspension</button></div>`
        : '<div class="small text-muted mt-2">The 7-day period to appeal has ended.</div>'}
    </div>` : '';
  $('#standingSummary').innerHTML = `
    <div class="card p-3 mb-3">
      <div class="d-flex flex-wrap align-items-center gap-3">
        <div class="fw-bold">Active strikes: ${data.active_strikes} of ${data.limit}</div>
        ${strikeMeter(data.active_strikes, data.limit)}
        ${data.active_strikes === 0 ? '<span class="badge bg-success-subtle text-success-emphasis">Good standing</span>' : ''}
      </div>
    </div>`;
  $('#standingList').innerHTML = data.items.length ? data.items.map(s => {
    let appeal = '';
    if (s.appeal) {
      appeal = `<div class="small mt-2"><strong>Your appeal:</strong> ${statusBadge(s.appeal.status)}
        ${s.appeal.decision_reason ? `<div class="text-muted">Admin: ${esc(s.appeal.decision_reason)}</div>` : ''}</div>`;
    } else if (s.can_appeal) {
      appeal = `<button class="btn btn-sm btn-outline-brand mt-2" data-action="appeal-strike" data-id="${s.strike_id}">Appeal this</button>`;
    }
    return `
      <div class="row-card">
        <div class="d-flex flex-wrap justify-content-between gap-2">
          <div>
            <span class="badge ${s.kind === 'strike' ? 'bg-danger-subtle text-danger-emphasis' : 'bg-warning-subtle text-warning-emphasis'}">${KIND_LABEL[s.kind]}</span>
            ${s.status === 'revoked' ? '<span class="badge bg-secondary-subtle text-secondary-emphasis">Removed</span>' : ''}
            <span class="small text-muted ms-1">${fmtWhen(s.issued_at)}</span>
          </div>
        </div>
        <p class="mb-0 mt-2">${esc(s.reason)}</p>
        ${s.status === 'revoked' && s.revoke_reason ? `<div class="small text-muted mt-1">Removed: ${esc(s.revoke_reason)}</div>` : ''}
        ${appeal}
      </div>`;
  }).join('') : emptyCard('You have no warnings or strikes.');
};

/* ---------------- admin: warnings, strikes, appeals ---------------- */
renderers['admin-discipline'] = async function (t) {
  const [appeals, strikes] = await Promise.all([api('GET', '/admin/appeals'), api('GET', '/admin/strikes')]);
  if (t !== renderToken) return;
  const pending = appeals.items.filter(a => a.status === 'pending').length;
  $('#appealBadge').textContent = pending;
  $('#appealBadge').classList.toggle('d-none', !pending);
  // Sync drawer badge
  const dab = $('[data-drawer-badge-appeal]');
  if (dab) { dab.textContent = pending; dab.classList.toggle('d-none', !pending); }
  $('#appealList').innerHTML = appeals.items.length ? appeals.items.map(a => `
    <div class="row-card">
      <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
        <div>
          <h3 class="h6 fw-bold mb-1"><button class="clickable-name" data-action="view-user" data-id="${a.user.user_id}">${esc(a.user.full_name)}</button>
            <span class="small text-muted fw-normal">appealed ${a.target === 'suspension' ? 'their <strong>suspension</strong>' : 'a ' + esc(a.strike.kind)} &middot; ${fmtWhen(a.submitted_at)}</span></h3>
          <div class="small text-muted">${a.target === 'suspension' ? 'Suspended for: ' + esc(a.suspension.reason || '') : 'Given for: ' + esc(a.strike.reason)}</div>
          <p class="mb-0 mt-2" style="white-space: pre-wrap">${esc(a.message)}</p>
          ${a.decision_reason ? `<div class="small text-muted mt-1">Decision: ${esc(a.decision_reason)}</div>` : ''}
        </div>
        <div class="d-flex align-items-center gap-2">
          ${a.status === 'pending' ? `
            <button class="btn btn-sm btn-brand" data-action="appeal-approve" data-id="${a.appeal_id}">Approve</button>
            <button class="btn btn-sm btn-outline-secondary" data-action="appeal-reject" data-id="${a.appeal_id}">Reject</button>`
            : statusBadge(a.status)}
        </div>
      </div>
    </div>`).join('') : emptyCard('No appeals.');
  const flags = await api('GET', '/admin/flags');
  if (t !== renderToken) return;
  $('#flagList').innerHTML = flags.items.length ? flags.items.map(f => `
    <div class="row-card">
      <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
        <div>
          <h3 class="h6 fw-bold mb-1"><button class="clickable-name" data-action="view-user" data-id="${f.user.user_id}">${esc(f.user.full_name)}</button>
            <span class="small text-muted fw-normal">${esc(ROLE_LABEL[f.user.role] || f.user.role)} &middot; ${fmtWhen(f.created_at)}</span></h3>
          <div class="small"><i class="bi bi-star-half text-warning"></i> ${esc(f.reason)}</div>
          ${f.recent.length ? `<ul class="small text-muted mb-0 mt-1 ps-3">${f.recent.map(r => `<li>${r.score}/5${r.comment ? ' &ldquo;' + esc(r.comment) + '&rdquo;' : ''}</li>`).join('')}</ul>` : ''}
        </div>
        <div class="d-flex gap-2">
          <button class="btn btn-sm btn-outline-secondary" data-action="flag-dismiss" data-id="${f.flag_id}">Dismiss</button>
          <button class="btn btn-sm btn-brand" data-action="flag-act" data-id="${f.flag_id}" data-name="${esc(f.user.full_name)}">Warn / strike</button>
        </div>
      </div>
    </div>`).join('') : emptyCard('No low-rating flags to review.');
  $('#strikeTable').innerHTML = strikes.items.length ? strikes.items.map(s => `
    <tr>
      <td><button class="clickable-name" data-action="view-user" data-id="${s.user.user_id}">${esc(s.user.full_name)}</button>
        <div class="small text-muted">${esc(ROLE_LABEL[s.user.role] || s.user.role)}</div></td>
      <td>${KIND_LABEL[s.kind]}</td>
      <td class="small">${esc(s.reason)}${s.revoke_reason ? `<div class="text-muted">Removed: ${esc(s.revoke_reason)}</div>` : ''}</td>
      <td class="small text-muted text-nowrap">${fmtWhen(s.issued_at)}</td>
      <td>${s.status === 'active' ? statusBadge('active') : '<span class="badge bg-secondary-subtle text-secondary-emphasis">Removed</span>'}</td>
      <td class="text-end">${s.status === 'active' ? `<button class="btn btn-sm btn-outline-secondary" data-action="revoke-strike" data-id="${s.strike_id}">Remove</button>` : ''}</td>
    </tr>`).join('') : '<tr><td colspan="6" class="text-center text-muted py-4">No warnings or strikes given.</td></tr>';
};

/* ---------------- admin: activity log ---------------- */
renderers['admin-activity'] = async function (t) {
  const list = await api('GET', '/admin/activity', { query: { q: $('#activitySearch').value.trim(), limit: 150 } });
  if (t !== renderToken) return;
  $('#activityTable').innerHTML = list.items.length ? list.items.map(l => `
    <tr>
      <td class="small text-muted text-nowrap">${fmtWhen(l.at)}</td>
      <td>${esc(l.actor)}${l.actor_role ? `<div class="small text-muted">${esc(ROLE_LABEL[l.actor_role] || l.actor_role)}</div>` : ''}</td>
      <td><code>${esc(l.action)}</code></td>
      <td class="small">${esc(l.details || '')}</td>
      <td class="small text-muted">${esc(l.ip_address || '')}</td>
    </tr>`).join('') + (list.total > list.items.length ? `<tr><td colspan="5" class="text-center small text-muted">Showing the latest ${list.items.length} of ${list.total}.</td></tr>` : '')
    : '<tr><td colspan="5" class="text-center text-muted py-4">Nothing logged yet.</td></tr>';
};
let activityTimer = null;
$('#activitySearch').addEventListener('input', () => { clearTimeout(activityTimer); activityTimer = setTimeout(() => refresh(), 350); });

/* ---------------- change password (job seeker, employer, admin) ----------------
   The server only changes a password after a 6-digit code that it e-mailed to the owner:
   1. "Send verification code"   POST /me/password/code
   2. code + new password        POST /me/password                                        */
let pwExpiresAt = null, pwResendAt = 0, pwTicker = null;

function pwTick() {
  const now = Date.now();
  const left = pwExpiresAt ? Math.ceil((pwExpiresAt - now) / 1000) : 0;
  $('#pwTimer').textContent = pwExpiresAt === null ? 'No active code. Tap "Resend code".'
    : left > 0 ? `Code expires in ${mmss(left)}` : 'This code has expired. Tap "Resend code".';
  const wait = Math.ceil((pwResendAt - now) / 1000);
  const btn = $('#pwResendBtn');
  if (!btn.dataset.sending) {
    btn.disabled = wait > 0;
    btn.textContent = wait > 0 ? `Resend code in ${wait}s` : 'Resend code';
  }
}
function pwStop() { clearInterval(pwTicker); pwTicker = null; }
function pwShowCodeStep(data) {
  $('#pwStepSend').classList.add('d-none');
  $('#pwForm').classList.remove('d-none');
  $('#pwInfo').textContent = data.message;
  const v = data.verification;
  pwExpiresAt = v.expires_in != null ? Date.now() + v.expires_in * 1000 : null;
  pwResendAt = Date.now() + (v.resend_in || 0) * 1000;
  pwTick();
  if (!pwTicker) pwTicker = setInterval(pwTick, 1000);
}
function openPasswordModal() {
  $('#pwStepSend').classList.remove('d-none');
  $('#pwForm').classList.add('d-none');
  hideError('pwSendError');
  hideError('pwError');
  ['pwCode', 'pwNew', 'pwConfirm'].forEach(id => { $('#' + id).value = ''; });
  $('#pwWhere').textContent = session && session.code_email ? session.code_email : 'the e-mail of your account';
  modal('passwordModal').show();
}
$('#pwSendBtn').addEventListener('click', async e => {
  hideError('pwSendError');
  await busy(e.currentTarget, async () => {
    try {
      pwShowCodeStep(await api('POST', '/me/password/code'));
      $('#pwCode').focus();
    } catch (err) {
      if (!err.handled) showError('pwSendError', fieldError(err));
    }
  });
});
$('#pwResendBtn').addEventListener('click', async e => {
  const btn = e.currentTarget;
  if (btn.disabled) return;
  btn.dataset.sending = '1';
  btn.disabled = true;
  btn.textContent = 'Sending...';
  hideError('pwError');
  try {
    pwShowCodeStep(await api('POST', '/me/password/code'));
  } catch (err) {
    if (!err.handled) showError('pwError', fieldError(err));
  } finally {
    delete btn.dataset.sending;
    pwTick();
  }
});
$('#pwCode').addEventListener('input', e => { e.target.value = e.target.value.replace(/\D/g, '').slice(0, 6); });
$('#pwForm').addEventListener('submit', async e => {
  e.preventDefault();
  hideError('pwError');
  const code = $('#pwCode').value;
  const pass = $('#pwNew').value;
  if (!/^\d{6}$/.test(code)) return showError('pwError', 'Enter the 6-digit code we sent to your e-mail.');
  if (pass.length < 8 || !/[A-Za-z]/.test(pass) || !/\d/.test(pass)) return showError('pwError', 'Use at least 8 characters, with a letter and a number.');
  if (pass !== $('#pwConfirm').value) return showError('pwError', 'The passwords do not match.');
  await busy(e.target.querySelector('[type="submit"]'), async () => {
    try {
      const data = await api('POST', '/me/password', { body: { otp: code, new_password: pass } });
      modal('passwordModal').hide();
      toast(data.message);
    } catch (err) {
      if (err.handled) return;
      if (err instanceof ApiError && err.fields && err.fields.otp) $('#pwCode').value = '';
      showError('pwError', fieldError(err, 'otp', 'new_password'));
    }
  });
});
$('#passwordModal').addEventListener('hidden.bs.modal', () => {
  pwStop();
  ['pwCode', 'pwNew', 'pwConfirm'].forEach(id => { $('#' + id).value = ''; });
});

/* ---------------- profile picture ---------------- */
async function uploadAvatar(input) {
  const file = input.files[0];
  input.value = '';
  if (!file) return;
  if (!['image/jpeg', 'image/png'].includes(file.type)) return toast('Please choose a JPG or PNG picture.', 'warning');
  if (file.size > 5 * 1024 * 1024) return toast('That picture is larger than 5 MB. Please choose a smaller one.', 'warning');
  const form = new FormData();
  form.append('file', file);
  try {
    const res = await fetch(API_BASE + '/me/avatar', {
      method: 'POST', credentials: 'same-origin', body: form,
      headers: { Accept: 'application/json', 'X-KitaKita-Upload': '1', 'X-CSRF-Token': await getCsrfToken() }
    });
    const json = await res.json().catch(() => null);
    if (!json || !json.ok) throw new ApiError(res.status, (json && json.error && json.error.message) || 'Upload failed. Please try again.');
    session.avatar_url = json.data.user.avatar_url;
    drawMyAvatar();
    toast('Profile picture updated.');
  } catch (e) {
    handleError(e);
  }
}
document.addEventListener('change', e => { if (e.target.classList.contains('avatar-input')) uploadAvatar(e.target); });

/* ---------------- admin: My account ---------------- */
VIEW_TARGETS['account'] = ['#accountInfo'];
renderers['account'] = async function (t) {
  const { user } = await api('GET', '/auth/me');
  if (t !== renderToken) return;
  session = user;
  $('#accountTitle').textContent = user.display_name || user.full_name;
  drawMyAvatar();
  $('#accountInfo').innerHTML = `
    <dt>Name</dt><dd>${esc(user.full_name)}</dd>
    <dt>Log-in e-mail</dt><dd>${esc(user.email)}</dd>
    <dt>Role</dt><dd>${esc(ROLE_LABEL[user.role] || user.role)}</dd>
    <dt>Password codes go to</dt><dd>${user.code_email ? esc(user.code_email) : '<span class="text-danger">Not set. Add KK_ADMIN_RECOVERY_EMAIL to .env.</span>'}</dd>`;
};

/* ---------------- restricted mode (suspended account) ---------------- */
async function startRestricted(user) {
  session = user;
  setArea('app');
  setNavUser();
  $$('[data-role-nav]').forEach(n => n.classList.toggle('d-none', n.dataset.roleNav !== user.role));
  navigate('standing');
  loadNotifications();
  clearInterval(notifTimer);
  notifTimer = setInterval(loadNotifications, 60000);
  window.scrollTo({ top: 0, behavior: 'instant' });
}

/* ---------------- buttons ---------------- */
Object.assign(actions, {
  'change-password': () => openPasswordModal(),
  'remove-avatar': () => confirmAction('Remove your profile picture?', async () => {
    const data = await api('DELETE', '/me/avatar');
    session.avatar_url = data.user.avatar_url;
    drawMyAvatar();
    toast('Profile picture removed.', 'info');
  }, { label: 'Remove', icon: 'trash' }),
  'open-chat': id => openChat(id),
  'appeal-suspension': () => askReason({
    title: 'Appeal your suspension', label: 'Why should your account be reactivated?', button: 'Send appeal', min: 10,
    help: 'Explain what happened. An admin will read it and decide. You can appeal once.',
    onSubmit: async text => { await api('POST', '/me/appeals', { body: { target: 'suspension', message: text } }); toast('Appeal sent.'); }
  }),
  'report-person': (id, el) => {
    setReportMode('person', el.dataset.name);
    $('#reportUserId').value = id;
    modal('reportModal').show();
  },
  'report-strike': (id, el) => askReason({
    title: `Warning or strike for ${el.dataset.name || 'this person'}`, withKind: true, button: 'Give and close report',
    help: 'The report is closed. The person is notified with your reason and can appeal within 7 days.',
    onSubmit: async (text, kind) => {
      const r = await api('POST', `/admin/reports/${id}/${kind === 'warning' ? 'warn' : 'strike'}`, { body: { reason: text } });
      toast(kind === 'warning' ? 'Warning given and report closed.' : 'Strike given and report closed.');
      return r;
    }
  }),
  'flag-dismiss': id => askReason({
    title: 'Dismiss this flag', help: 'Nothing happens to the account. Write why (for the activity log).', button: 'Dismiss',
    onSubmit: async text => { await api('POST', `/admin/flags/${id}/dismiss`, { body: { reason: text } }); toast('Flag dismissed.', 'info'); }
  }),
  'flag-act': (id, el) => askReason({
    title: `Warning or strike for ${el.dataset.name || 'this person'}`, withKind: true, button: 'Give',
    help: 'The person is notified with your reason and can appeal within 7 days.',
    onSubmit: async (text, kind) => {
      const r = await api('POST', `/admin/flags/${id}/action`, { body: { kind, reason: text } });
      toast(r.suspended ? 'Third strike: the account was suspended.' : kind === 'warning' ? 'Warning given.' : `Strike given (${r.active_strikes} of ${r.limit}).`, r.suspended ? 'warning' : 'success');
    }
  }),
  'appeal-strike': id => askReason({
    title: 'Appeal', label: 'Why should this be removed?', button: 'Send appeal', min: 10,
    help: 'Explain what happened. An admin will read it and decide. You can appeal each record once.',
    onSubmit: async text => { await api('POST', '/me/appeals', { body: { strike_id: Number(id), message: text } }); toast('Appeal sent.'); }
  }),
  'strike-user': (id, el) => askReason({
    title: `Warning or strike for ${el.dataset.name || 'this person'}`, withKind: true, button: 'Give',
    help: 'The person is notified with your reason and can appeal within 7 days.',
    onSubmit: async (text, kind) => {
      const r = await api('POST', `/admin/users/${id}/strikes`, { body: { kind, reason: text } });
      toast(r.suspended ? 'Third strike: the account was suspended.' : kind === 'warning' ? 'Warning given.' : `Strike given (${r.active_strikes} of ${r.limit}).`, r.suspended ? 'warning' : 'success');
    }
  }),
  'revoke-strike': id => askReason({
    title: 'Remove this record', help: 'The person is told that it was removed and why.', button: 'Remove',
    onSubmit: async text => { await api('POST', `/admin/strikes/${id}/revoke`, { body: { reason: text } }); toast('Removed.'); }
  }),
  'appeal-approve': id => askReason({
    title: 'Approve appeal', help: 'Approving removes the warning or strike.', button: 'Approve',
    onSubmit: async text => { await api('POST', `/admin/appeals/${id}/approve`, { body: { reason: text } }); toast('Appeal approved.'); }
  }),
  'appeal-reject': id => askReason({
    title: 'Reject appeal', help: 'The warning or strike stays. The person sees your reason.', button: 'Reject',
    onSubmit: async text => { await api('POST', `/admin/appeals/${id}/reject`, { body: { reason: text } }); toast('Appeal rejected.', 'info'); }
  })
});

/* Small phones: tables become stacked cards. Each cell gets its column name
   from the table header so the label can show beside the value. */
(function labelTableCells() {
  const apply = root => {
    root.querySelectorAll('.table-responsive table').forEach(t => {
      const heads = [...t.querySelectorAll('thead th')].map(th => th.textContent.trim());
      if (!heads.length) return;
      t.classList.add('table-stack');
      t.querySelectorAll('tbody tr').forEach(tr => {
        [...tr.cells].forEach((td, i) => {
          if (td.colSpan > 1) { td.removeAttribute('data-label'); return; }
          if (heads[i] && td.getAttribute('data-label') !== heads[i]) td.setAttribute('data-label', heads[i]);
        });
      });
    });
  };
  apply(document);
  new MutationObserver(() => apply(document)).observe(document.body, { childList: true, subtree: true });
})();
