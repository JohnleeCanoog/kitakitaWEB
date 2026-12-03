"use strict";

/* =============================================================
   KitaKita - frontend (talks to the PHP API in ./api)

   Every screen now loads and saves its data through fetch() calls
   to the API (see api/src/routes.php). Nothing is kept in the page
   any more, so a refresh keeps you logged in (session cookie) and
   all data lives in the database.

   Sections:
   1. Settings
   2. API helper
   3. Small helpers
   4. Login / register / session
   5. Navigation
   6. Student screens
   7. Employer screens (accept, reject, MARK COMPLETED)
   8. Ratings (one modal used by students AND employers)
   9. Admin screens
   10. Click handling + startup
   ============================================================= */


/* =============================================================
   1. SETTINGS
   ============================================================= */
const API_BASE = 'api';       // the api folder, relative to index.html
const JOBS_PAGE = 24;         // jobs per "Load more" click (the API allows up to 100)
const LIST_PAGE = 25;         // rows per "Load more" click in the admin tables (the API allows up to 200)

// Admins have no separate log in page: they type their e-mail and password into either form.

const ROLE_LABEL = { student: 'Job Seeker', employer: 'Employer', admin: 'Admin' };

const PAY_LABEL = { hour: '/hr', day: '/day', fixed: ' one-time' };
const WORK_LABEL = { on_site: 'On-site', remote: 'Remote', off_site: 'Off-site' };
const WORK_VALUE = { 'On-site': 'on_site', 'Remote': 'remote', 'Off-site': 'off_site' };   // <select> text -> API value
const EMPLOYER_TYPE_LABEL = { small_business: 'Small business', household: 'Household', organization: 'Organization', other: 'Other' };
const RATING_WORDS = ['Poor', 'Fair', 'Good', 'Very good', 'Excellent'];

// Browser tab titles: every screen and page gets its own "<page> - KitaKita" title.
const SITE_NAME = 'KitaKita';
const SCREEN_TITLE = {
  welcome: 'KitaKita - Part-time jobs for students', choose: 'Get started', login: 'Log in',
  register: 'Create an account', otp: 'Verify your account', forgot: 'Reset your password'
};
const VIEW_TITLE = {
  'student-jobs': 'Browse jobs', 'student-applications': 'My applications', 'student-shifts': 'My shifts', profile: 'My profile',
  'employer-dashboard': 'Dashboard', 'employer-post': 'Post a job', 'employer-jobs': 'My postings',
  'employer-applicants': 'Applicants', 'admin-dashboard': 'Admin dashboard', 'admin-verifications': 'Verifications',
  'admin-reports': 'Reports', 'admin-users': 'Users', 'admin-applications': 'Applications', 'admin-jobs': 'Job posts',
  account: 'My account', messages: 'Messages', availability: 'My availability', announcements: 'Announcements',
  standing: 'Account standing', 'admin-discipline': 'Warnings and appeals', 'admin-announcements': 'Announcements',
  'admin-activity': 'Activity log'
};
const setTitle = page => { document.title = page.startsWith(SITE_NAME) ? page : `${page} - ${SITE_NAME}`; };

const FIELD_LABEL = {
  title: 'Job title', category_id: 'Category', description: 'Description', pay_amount: 'Pay', pay_basis: 'Pay type',
  work_type: 'Work type', location_text: 'Location', schedule_text: 'Schedule', slots: 'Slots', confirm_safe: 'Confirmation',
  email: 'Email', password: 'Password', full_name: 'Full name', school: 'School', course: 'Course', employer_name: 'Business name',
  contact_number: 'Contact number', mobile_number: 'Mobile number', otp: 'Code', bio: 'Description',
  birth_date: 'Birth date', experience: 'Experience', address: 'Address', contact_person: 'Contact person',
  new_password: 'New password', note: 'Reason', file: 'File', doc_type: 'Document', profile: 'Profile', skills: 'Skills', score: 'Rating', comment: 'Comment', reason: 'Reason', details: 'Details'
};


/* =============================================================
   2. API HELPER
   ============================================================= */
class ApiError extends Error {
  constructor(status, message, fields = {}) {
    super(message);
    this.status = status;       // HTTP status (0 = could not reach the server)
    this.fields = fields;       // { field: "problem" } for validation errors
    this.handled = false;       // true when the user was already told (e.g. logged out)
  }
}

/**
 * api('GET', '/jobs', { query: { q: 'cafe' } })
 * api('POST', '/jobs/5/apply')
 * Resolves with the "data" part of { ok: true, data }, throws ApiError otherwise.
 */
/* CSRF token: every request that changes data must send it back in the X-CSRF-Token header. */
let csrfToken = (document.querySelector('meta[name="csrf-token"]') || {}).content || null;
async function getCsrfToken() {
  if (!csrfToken) {
    const res = await fetch(API_BASE + '/auth/csrf', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
    const json = await res.json();
    csrfToken = json.data.csrf_token;
  }
  return csrfToken;
}
// Laravel issues a new token whenever the session is regenerated (log in, log out, password steps),
// so after any /auth/ action the page asks for the current one again.

async function api(method, path, { query, body, signal } = {}, retried = false) {
  let url = API_BASE + path;
  if (query) {
    const qs = new URLSearchParams();
    Object.entries(query).forEach(([k, v]) => { if (v !== undefined && v !== null && v !== '') qs.set(k, v); });
    if ([...qs].length) url += '?' + qs.toString();
  }
  const opts = { method, credentials: 'same-origin', headers: { Accept: 'application/json' }, signal };
  if (method !== 'GET') {
    // The API only accepts JSON for anything that changes data (even when the body is empty).
    opts.headers['Content-Type'] = 'application/json';
    opts.body = JSON.stringify(body ?? {});
    try { opts.headers['X-CSRF-Token'] = await getCsrfToken(); }
    catch (e) { throw new ApiError(0, 'Cannot reach the server. Check your connection and try again.'); }
  }

  let res;
  try {
    res = await fetch(url, opts);
  } catch (e) {
    if (e && e.name === 'AbortError') throw e;      // we cancelled it ourselves (a newer search replaced it)
    throw new ApiError(0, 'Cannot reach the server. Check your connection and try again.');
  }

  let json = null;
  try { json = JSON.parse(await res.text()); } catch (e) { /* not JSON */ }
  // Logging in, logging out and changing the password give the browser a new session: ask for a fresh token next time.
  if (method !== 'GET' && (path.startsWith('/auth/') || path === '/me/password')) csrfToken = null;
  if (res.status === 419 && !retried) {          // token out of date (the request was NOT processed): get a new one, try once more
    csrfToken = null;
    return api(method, path, { query, body, signal }, true);
  }
  if (json && json.ok === true) return json.data;

  const err = json && json.error
    ? new ApiError(res.status, json.error.message || 'Something went wrong.', json.error.fields || {})
    : new ApiError(res.status, 'The server sent an unexpected response (' + res.status + ').');

  // A logged-in person whose session ended, or whose account was just suspended, goes back to the login page.
  if (session && path !== '/auth/logout') {
    if (res.status === 401) {
      forceLogout('Your session ended. Please log in again.');
      err.handled = true;
    } else if (res.status === 403 && err.fields && err.fields.account === 'suspended' && typeof startRestricted === 'function') {
      // Suspended while logged in: switch to the restricted view (reason + appeal only).
      err.handled = true;
      api('GET', '/auth/me').then(d => startRestricted(d.user)).catch(() => forceLogout(err.message));
    } else if (res.status === 403 && /suspended/i.test(err.message)) {
      forceLogout(err.message);
      err.handled = true;
    }
  }
  // Logged in but the mobile number is not verified (e.g. an older session): go to the OTP page.
  if (res.status === 403 && err.fields && err.fields.verification === 'mobile_unverified') {
    err.handled = true;
    if (session) resetToPublic();
    openOtpFromServer(err.message);
  }
  throw err;
}

/** Human-readable text for an error, including the per-field problems from the API. */
function errorText(e) {
  if (!(e instanceof ApiError)) {
    console.error(e);
    return 'Something went wrong. Please try again.';
  }
  const details = Object.entries(e.fields || {})
    .filter(([k, v]) => !['verification', 'profile'].includes(k) && v !== e.message)
    .map(([k, v]) => `${FIELD_LABEL[k] || k}: ${v}`);
  return details.length ? `${e.message} ${details.join(' ')}` : e.message;
}

function handleError(e) {
  if (e instanceof ApiError && e.handled) return;
  toast(errorText(e), e instanceof ApiError && [403, 409].includes(e.status) ? 'warning' : 'danger');
}


/* =============================================================
   3. SMALL HELPERS
   ============================================================= */
const $  = sel => document.querySelector(sel);
const $$ = sel => Array.from(document.querySelectorAll(sel));

const esc = s => String(s ?? '').replace(/[&<>"']/g, c =>
  ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

const peso = n => '₱' + Number(n).toLocaleString('en-PH');
const payHtml = j => `<strong class="pay">${peso(j.pay_amount)}<small>${PAY_LABEL[j.pay_basis]}</small></strong>`;
const fmtDate = iso => iso ? new Date(iso).toLocaleDateString('en-PH', { month: 'short', day: 'numeric' }) : '';
const cap = s => s.charAt(0).toUpperCase() + s.slice(1);

const STATUS_TONE = {
  pending: 'warning', accepted: 'success', rejected: 'danger', withdrawn: 'secondary', completed: 'primary',
  open: 'success', closed: 'secondary', filled: 'info', removed: 'danger',
  active: 'success', suspended: 'danger', verified: 'success',
  dismissed: 'secondary', resolved: 'success'
};
const statusBadge = (status, label) => {
  const tone = STATUS_TONE[status] || 'secondary';
  return `<span class="badge bg-${tone}-subtle text-${tone}-emphasis">${esc(label || cap(status))}</span>`;
};
const appBadge = a => statusBadge(a.status, a.status === 'rejected' ? 'Not selected' : undefined);

const verifiedMark = emp => emp && emp.verified
  ? '<i class="bi bi-patch-check-fill text-brand" title="Verified employer"></i>' : '';
const ratingHtml = emp => emp && emp.rating_count
  ? `<span class="rating" title="${emp.rating_count} rating(s)"><i class="bi bi-star-fill"></i> ${Number(emp.avg_score).toFixed(1)}</span>`
  : '<span class="rating text-muted">New</span>';
const myRatingHtml = score => `<span class="rating"><i class="bi bi-star-fill"></i> You rated ${score}/5</span>`;

const emptyState = (icon, text, extra = '') =>
  `<div class="empty-state"><i class="bi bi-${icon}"></i><p class="mb-2">${text}</p>${extra}</div>`;

const loadingHtml = '<div class="text-center text-muted py-5"><div class="spinner-border spinner-border-sm me-2" role="status"></div>Loading...</div>';
const errorBox = msg => `
  <div class="alert alert-danger d-flex flex-wrap justify-content-between align-items-center gap-2" role="alert">
    <span><i class="bi bi-exclamation-octagon me-1"></i>${esc(msg)}</span>
    <button class="btn btn-sm btn-danger" data-action="retry">Try again</button>
  </div>`;

const statCard = (icon, value, label, tone = '', col = 'col-6 col-xl-3') => `
  <div class="${col}">
    <div class="card stat-card"><div class="card-body">
      <div class="stat-icon ${tone}"><i class="bi bi-${icon}"></i></div>
      <div><div class="stat-value">${value}</div><div class="stat-label">${label}</div></div>
    </div></div>
  </div>`;

/** A "Load more" button that shows how many of the total are on screen. */
const loadMoreBtn = (action, shown, total) => shown < total
  ? `<button class="btn btn-outline-brand btn-sm" data-action="${action}">Load more (${shown} of ${total})</button>` : '';

function toast(message, type = 'success') {
  const el = document.createElement('div');
  el.className = `toast align-items-center text-bg-${type} border-0`;
  el.setAttribute('role', 'alert');
  el.innerHTML = `<div class="d-flex"><div class="toast-body">${esc(message)}</div>
    <button type="button" class="btn-close ${['success', 'danger'].includes(type) ? 'btn-close-white' : ''} me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button></div>`;
  $('#toastArea').appendChild(el);
  el.addEventListener('hidden.bs.toast', () => el.remove());
  new bootstrap.Toast(el, { delay: 4500 }).show();
}

const modal = id => bootstrap.Modal.getOrCreateInstance($('#' + id));

/** True when the person's device asks for less animation. */
const reduceMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

/**
 * Shows the public pages or the logged-in app (never both). The <main> of the hidden
 * area also gets the "hidden" attribute, so there is only ever one visible <main>.
 */
function setArea(name) {
  [['public', '#publicArea', '#publicMain'], ['app', '#appArea', '#appMain']].forEach(([key, area, main]) => {
    $(area).classList.toggle('d-none', key !== name);
    $(main).hidden = key !== name;
  });
  $('#skipLink').setAttribute('href', name === 'app' ? '#appMain' : '#publicMain');
}

/**
 * After a screen or page change, moves keyboard focus to its heading, so keyboard and
 * screen reader users start reading at the new content (instead of staying on the old button).
 */
function focusHeading(container) {
  const heading = container && container.querySelector('h1');
  if (!heading) return;
  heading.setAttribute('tabindex', '-1');
  heading.focus({ preventScroll: true });
}

let confirmCallback = null;
/** Opens the yes/no dialog. `callback` may be async; errors it throws are shown as toasts. */
function confirmAction(text, callback, { label = 'Confirm', tone = 'danger', icon = 'exclamation-triangle' } = {}) {
  $('#confirmText').textContent = text;
  const yes = $('#confirmYes');
  yes.textContent = label;
  yes.className = tone === 'brand' ? 'btn btn-brand' : 'btn btn-danger';
  $('#confirmModal .bi').className = `bi bi-${icon} fs-1 ` + (tone === 'brand' ? 'text-brand' : 'text-warning');
  confirmCallback = callback;
  modal('confirmModal').show();
}

function showError(id, message) {
  const box = $('#' + id);
  box.textContent = message;
  box.classList.remove('d-none');
}
function hideError(id) { $('#' + id).classList.add('d-none'); }

/** Returns true when the form is valid; otherwise shows Bootstrap validation messages. */
function validate(form) {
  if (!form.checkValidity()) {
    form.classList.add('was-validated');
    return false;
  }
  return true;
}
function resetForm(form) {
  form.reset();
  form.classList.remove('was-validated');
}

/** Disables a button while `fn` runs so a double click cannot send the request twice. */
async function busy(button, fn) {
  if (button) button.disabled = true;
  try { return await fn(); }
  finally { if (button) button.disabled = false; }
}

/** Calls `fn` after the person stops typing for `ms`. */
function debounce(fn, ms = 300) {
  let timer;
  return (...args) => { clearTimeout(timer); timer = setTimeout(() => fn(...args), ms); };
}


/* =============================================================
   3b. ADDRESS PICKER + MAPS
   Philippines > Region > Province > City/Municipality > Barangay > Purok/Street,
   like a shopping app, plus a map with a pin that can be dragged to the exact spot.
   Lists: assets/ph-address (official PSGC data). Map: Leaflet + OpenStreetMap.
   ============================================================= */
const PH = { data: null, brgy: {} };
const PH_CENTER = [12.8797, 121.774];
const TILE_URL = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
const TILE_ATTR = '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a> contributors';
const mapsReady = () => typeof L !== 'undefined';

async function phLocations() {
  if (!PH.data) PH.data = await (await fetch('assets/ph-address/locations.json')).json();
  return PH.data.regions;
}
async function phBarangays(cityCode) {
  if (!PH.brgy[cityCode]) PH.brgy[cityCode] = await (await fetch(`assets/ph-address/barangays/${cityCode}.json`)).json();
  return PH.brgy[cityCode];
}

/** "City of Cebu" -> "Cebu City" (what map search understands best). */
const cityForSearch = name => { const m = /^City of (.+)$/.exec(name || ''); return m ? m[1] + ' City' : name; };

/** Finds coordinates for the most specific part of an address that the map search knows. */
async function geocode(parts) {
  for (let i = 0; i < parts.length; i++) {
    const q = parts.slice(i).filter(Boolean).join(', ') + ', Philippines';
    try {
      const res = await fetch('https://nominatim.openstreetmap.org/search?format=json&limit=1&countrycodes=ph&q=' + encodeURIComponent(q));
      const found = await res.json();
      if (found[0]) return { lat: Number(found[0].lat), lng: Number(found[0].lon), exact: i === 0 };
    } catch (e) {
      return null;                       // offline: the person can still drop the pin by hand
    }
  }
  return null;
}

function createAddressPicker(root, prefix) {
  const id = name => prefix + name;
  const opt = (value, label) => `<option value="${esc(value)}">${esc(label)}</option>`;
  root.innerHTML = `
    <div class="row g-2">
      <div class="col-md-4"><label class="form-label small mb-1" for="${id('Country')}">Country</label>
        <select class="form-select" id="${id('Country')}" disabled><option>Philippines</option></select></div>
      <div class="col-md-4"><label class="form-label small mb-1" for="${id('Region')}">Region<span class="req" aria-hidden="true">*</span></label>
        <select class="form-select" id="${id('Region')}" aria-required="true"><option value="">Select region</option></select></div>
      <div class="col-md-4"><label class="form-label small mb-1" for="${id('Province')}">Province<span class="req" aria-hidden="true">*</span></label>
        <select class="form-select" id="${id('Province')}" aria-required="true" disabled><option value="">Select province</option></select></div>
      <div class="col-md-4"><label class="form-label small mb-1" for="${id('City')}">City / Municipality<span class="req" aria-hidden="true">*</span></label>
        <select class="form-select" id="${id('City')}" aria-required="true" disabled><option value="">Select city / municipality</option></select></div>
      <div class="col-md-4"><label class="form-label small mb-1" for="${id('Barangay')}">Barangay<span class="req" aria-hidden="true">*</span></label>
        <select class="form-select" id="${id('Barangay')}" aria-required="true" disabled><option value="">Select barangay</option></select></div>
      <div class="col-md-4"><label class="form-label small mb-1" for="${id('Street')}">Purok / Street / Building<span class="req" aria-hidden="true">*</span></label>
        <input type="text" class="form-control" id="${id('Street')}" maxlength="150" placeholder="e.g. Purok 3, Rizal St." aria-required="true" disabled></div>
    </div>
    <div class="text-danger small mt-2 d-none" id="${id('Error')}" role="alert"></div>
    <div class="mt-3 ${mapsReady() ? '' : 'd-none'}">
      <div class="addr-map" id="${id('Map')}" role="application" aria-label="Map: drag the pin to the exact location"></div>
      <div class="addr-hint mt-1"><i class="bi bi-hand-index"></i> Drag the pin or tap the map to mark the exact spot. <span id="${id('Coords')}"></span></div>
    </div>`;

  const el = name => root.querySelector('#' + id(name));
  const sel = { region: el('Region'), province: el('Province'), city: el('City'), barangay: el('Barangay') };
  const street = el('Street');
  let regions = [], region = null, province = null, city = null, pin = null, map = null, marker = null;

  const fill = (select, placeholder, items) => {
    select.innerHTML = opt('', placeholder) + items.map(i => opt(i, i)).join('');
    select.disabled = !items.length;
  };
  const clearFrom = level => {
    const order = ['province', 'city', 'barangay'];
    order.slice(order.indexOf(level)).forEach(k => { sel[k].innerHTML = opt('', 'Select ' + (k === 'city' ? 'city / municipality' : k)); sel[k].disabled = true; });
    if (level === 'province') province = null;
    if (level !== 'barangay') city = null;
    street.disabled = true;
  };

  function showPin(lat, lng, zoom) {
    pin = { lat: Number(lat.toFixed(6)), lng: Number(lng.toFixed(6)) };
    el('Coords').textContent = `(${pin.lat}, ${pin.lng})`;
    if (!map) return;
    marker.setLatLng([pin.lat, pin.lng]);
    if (zoom) map.setView([pin.lat, pin.lng], zoom);
  }
  async function locate(zoom) {
    const parts = [sel.barangay.value, cityForSearch(city && city.n), province && province.n];
    const where = sel.barangay.value ? parts : parts.slice(1);
    const found = await geocode(where.filter(Boolean));
    if (found) showPin(found.lat, found.lng, found.exact ? zoom : zoom - 2);
  }
  function ensureMap() {
    if (map || !mapsReady() || !el('Map').offsetParent) return;
    map = L.map(el('Map'), { scrollWheelZoom: false }).setView(pin ? [pin.lat, pin.lng] : PH_CENTER, pin ? 16 : 5);
    L.tileLayer(TILE_URL, { maxZoom: 19, attribution: TILE_ATTR }).addTo(map);
    marker = L.marker(pin ? [pin.lat, pin.lng] : PH_CENTER, { draggable: true }).addTo(map);
    marker.on('dragend', () => { const p = marker.getLatLng(); showPin(p.lat, p.lng); });
    map.on('click', e => { marker.setLatLng(e.latlng); showPin(e.latlng.lat, e.latlng.lng); });
  }

  sel.region.addEventListener('change', () => {
    region = regions.find(r => r.n === sel.region.value) || null;
    clearFrom('province');
    if (region) fill(sel.province, 'Select province', region.p.map(p => p.n));
  });
  sel.province.addEventListener('change', () => {
    province = region && region.p.find(p => p.n === sel.province.value) || null;
    clearFrom('city');
    if (province) { fill(sel.city, 'Select city / municipality', province.c.map(c => c.n)); locate(10); }
  });
  sel.city.addEventListener('change', async () => {
    city = province && province.c.find(c => c.n === sel.city.value) || null;
    clearFrom('barangay');
    if (city) { fill(sel.barangay, 'Select barangay', await phBarangays(city.k)); locate(13); }
  });
  sel.barangay.addEventListener('change', () => {
    street.disabled = !sel.barangay.value;
    if (sel.barangay.value) locate(16);
  });

  const ready = phLocations().then(list => {
    regions = list;
    fill(sel.region, 'Select region', regions.map(r => r.n));
  }).catch(() => showError(id('Error'), 'Could not load the address list. Please refresh the page.'));

  return {
    /** Everything the API needs for an address. */
    value() {
      return {
        region: sel.region.value, province: sel.province.value, city: sel.city.value, city_code: city ? city.k : '',
        barangay: sel.barangay.value, street: street.value.trim(),
        latitude: pin ? pin.lat : null, longitude: pin ? pin.lng : null
      };
    },
    /** '' when complete, otherwise what is missing. */
    check() {
      const v = this.value();
      const msg = !v.region ? 'Please choose a region.' : !v.province ? 'Please choose a province.'
        : !v.city ? 'Please choose a city or municipality.' : !v.barangay ? 'Please choose a barangay.'
        : v.street.length < 2 ? 'Please type the purok, street or building.' : '';
      msg ? showError(id('Error'), msg) : hideError(id('Error'));
      return msg;
    },
    showError(msg) { showError(id('Error'), msg); },
    /** Fills the dropdowns from a saved address object (from the API). */
    async set(a) {
      await ready;
      hideError(id('Error'));
      if (!a) { sel.region.value = ''; sel.region.dispatchEvent(new Event('change')); street.value = ''; pin = null; el('Coords').textContent = ''; return; }
      sel.region.value = a.region; region = regions.find(r => r.n === a.region) || null;
      clearFrom('province');
      if (!region) return;
      fill(sel.province, 'Select province', region.p.map(p => p.n));
      sel.province.value = a.province; province = region.p.find(p => p.n === a.province) || null;
      if (!province) return;
      fill(sel.city, 'Select city / municipality', province.c.map(c => c.n));
      sel.city.value = a.city; city = province.c.find(c => c.k === a.city_code) || null;
      if (!city) return;
      fill(sel.barangay, 'Select barangay', await phBarangays(city.k));
      sel.barangay.value = a.barangay;
      street.disabled = false;
      street.value = a.street || '';
      if (a.latitude != null) showPin(a.latitude, a.longitude, 16); else locate(16);
    },
    /** Call after the picker becomes visible (Leaflet needs a size). */
    refreshMap() {
      ensureMap();
      if (map) { map.invalidateSize(); if (pin) map.setView([pin.lat, pin.lng], Math.max(map.getZoom(), 15)); }
    }
  };
}

/** A small read-only map with one pin (job details, profiles). Returns the map so it can be removed later. */
function showMiniMap(container, lat, lng, label) {
  if (!mapsReady() || lat == null) return null;
  const map = L.map(container, { scrollWheelZoom: false }).setView([lat, lng], 16);
  L.tileLayer(TILE_URL, { maxZoom: 19, attribution: TILE_ATTR }).addTo(map);
  L.marker([lat, lng]).addTo(map).bindPopup(esc(label || '')).openPopup();
  return map;
}
const directionsUrl = (lat, lng) => `https://www.google.com/maps/dir/?api=1&destination=${lat},${lng}`;


/* =============================================================
   4. LOGIN / REGISTER / SESSION
   ============================================================= */
let session = null;        // the logged-in user, exactly as /auth/me returns it
let categories = [];       // [{ category_id, category_name }]
let loginRole = 'student';
let regRole = 'student';

function showScreen(name) {
  $$('#publicArea .screen').forEach(s => s.classList.add('d-none'));
  const screen = $('#screen-' + name);
  screen.classList.remove('d-none');
  // the top menu and the footer belong to the features page only
  $('#publicNav').classList.toggle('d-none', name !== 'welcome');
  $('#publicFooter').classList.toggle('d-none', name !== 'welcome');
  setTitle(SCREEN_TITLE[name] || SITE_NAME);
  window.scrollTo({ top: 0, behavior: 'instant' });
  if (name !== 'welcome') focusHeading(screen);
}

function setLoginRole(role) {
  loginRole = role === 'employer' ? 'employer' : 'student';
  const copy = {
    student:  ['Job seeker log in', 'Welcome back! Log in to browse jobs.', 'Create a job seeker account'],
    employer: ['Employer log in',   'Log in to post jobs and manage applicants.', 'Create an employer account']
  }[loginRole];
  $('#loginTitle').textContent = copy[0];
  $('#loginSubtitle').textContent = copy[1];
  $('#loginCreateLink').textContent = copy[2];
  hideError('loginError');
  hideError('loginInfo');
}

function setRegRole(role) {
  regRole = role === 'employer' ? 'employer' : 'student';
  const isStudent = regRole === 'student';
  $('#regStudentFields').disabled = !isStudent;
  $('#regStudentFields').classList.toggle('d-none', !isStudent);
  $('#regEmployerFields').disabled = isStudent;
  $('#regEmployerFields').classList.toggle('d-none', isStudent);
  $('#registerNote').classList.toggle('d-none', isStudent);
  $('#registerTitle').textContent = isStudent ? 'Create a job seeker account' : 'Create an employer account';
  $('#registerSubtitle').textContent = isStudent ? 'For students who want part-time work.' : 'For businesses, households and organizations that need help.';
  hideError('registerError');
}

$('#loginForm').addEventListener('submit', async e => {
  e.preventDefault();
  hideError('loginError');
  hideError('loginInfo');
  if (!validate(e.target)) return;

  await busy(e.target.querySelector('[type="submit"]'), async () => {
    try {
      const data = await api('POST', '/auth/login', {
        body: { email: $('#loginEmail').value.trim(), password: $('#loginPassword').value, role: loginRole }
      });
      resetForm(e.target);
      if (data.verification_required) {        // right password, but the mobile number is not verified yet
        showOtp(data.verification, data.message, 'info');
        return;
      }
      await startSession(data.user);
    } catch (err) {
      showError('loginError', errorText(err));
    }
  });
});

// Re-check "Confirm password" while typing, so a fixed mismatch clears right away.
function syncConfirm(passId, confirmId) {
  const check = () => {
    const c = $('#' + confirmId);
    c.setCustomValidity(c.value === $('#' + passId).value ? '' : 'Passwords do not match');
  };
  $('#' + passId).addEventListener('input', check);
  $('#' + confirmId).addEventListener('input', check);
}
syncConfirm('regPassword', 'regConfirm');

$('#registerForm').addEventListener('submit', async e => {
  e.preventDefault();
  hideError('registerError');

  const confirmInput = $('#regConfirm');
  confirmInput.setCustomValidity(confirmInput.value === $('#regPassword').value ? '' : 'Passwords do not match');
  // Wait for the e-mail and mobile checks (format, domain, duplicates) before deciding.
  await Promise.all([checkRegEmail(true), checkRegMobile(true)]);
  if (!validate(e.target)) return;

  const email = $('#regEmail').value.trim();
  const mobile_number = $('#regMobile').value.trim();
  const body = regRole === 'student'
    ? { role: 'student', full_name: $('#regName').value.trim(), school: $('#regSchool').value.trim(),
        course: $('#regCourse').value.trim(), email, mobile_number, password: $('#regPassword').value }
    : { role: 'employer', employer_name: $('#regBizName').value.trim(), mobile_number,
        bio: $('#regBio').value.trim(), email, password: $('#regPassword').value };

  await busy(e.target.querySelector('[type="submit"]'), async () => {
    try {
      const data = await api('POST', '/auth/register', { body });
      resetForm(e.target);
      clearLiveState();
      if (data.verification_required === false) {       // verification codes are off: straight into the app
        toast(data.message);
        await startSession(data.user);
        return;
      }
      showOtp(data.verification, data.message, data.sms_sent ? 'success' : 'danger');
    } catch (err) {
      // The server repeats every check; put its answers next to the right field.
      const f = (err && err.fields) || {};
      if (f.email) setLiveState('email', email, false, f.email);
      if (f.mobile_number) setLiveState('mobile', mobile_number, false, f.mobile_number);
      const onlyInline = Object.keys(f).length && Object.keys(f).every(k => k === 'email' || k === 'mobile_number');
      showError('registerError', onlyInline ? err.message : errorText(err));
    }
  });
});


/* ---------- live e-mail / mobile checks on the sign-up form ----------
   Format is checked in the browser right away; the domain (MX records),
   throw-away providers and duplicates are checked by the API. The API
   repeats all of it when the form is submitted. */
const EMAIL_FORMAT = /^[^\s@]+@(?:[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?\.)+[A-Za-z]{2,63}$/;
const MSG_EMAIL_INVALID = 'Please enter a valid email address.';
const MSG_MOBILE_INVALID = 'Please enter a valid Philippine mobile number (e.g. 0917 123 4567).';

/** "0917 123 4567", "+63 917..." etc. -> "+639171234567", or null. */
function normalizeMobile(raw) {
  raw = String(raw || '').trim();
  if (!/^[0-9 +().\-]{10,20}$/.test(raw)) return null;
  const d = raw.replace(/\D/g, '');
  if (/^639\d{9}$/.test(d)) return '+' + d;
  if (/^09\d{9}$/.test(d)) return '+63' + d.slice(1);
  if (/^9\d{9}$/.test(d)) return '+63' + d;
  return null;
}

const LIVE = {
  email:  { input: '#regEmail',  feedback: '#regEmailFeedback',  cache: {}, seq: 0 },
  mobile: { input: '#regMobile', feedback: '#regMobileFeedback', cache: {}, seq: 0 }
};

/** ok: true = green, false = red with message, null = neutral. */
function setFieldState(input, feedback, ok, message) {
  input.classList.toggle('is-invalid', ok === false);
  input.classList.toggle('is-valid', ok === true);
  input.setCustomValidity(ok === false ? (message || 'Invalid') : '');
  if (ok === false && message) feedback.textContent = message;
}

function setLiveState(kind, value, ok, message) {
  const l = LIVE[kind];
  if (ok !== null) l.cache[value] = { ok, message };
  setFieldState($(l.input), $(l.feedback), ok, message);
}

function clearLiveState() {
  Object.values(LIVE).forEach(l => { l.cache = {}; l.seq++; setFieldState($(l.input), $(l.feedback), null); });
}

/** Shared check runner. Returns false only when the value is definitely not allowed. */
async function runLiveCheck(kind, value, localProblem, apiPath, query, final) {
  const l = LIVE[kind];
  const seq = ++l.seq;
  if (!value) {
    setLiveState(kind, value, final ? false : null, final ? localProblem : '');
    return !final;
  }
  if (localProblem) {
    setLiveState(kind, value, false, localProblem);
    return false;
  }
  if (l.cache[value]) {
    setLiveState(kind, value, l.cache[value].ok, l.cache[value].message);
    return l.cache[value].ok;
  }
  try {
    const r = await api('GET', apiPath, { query });
    if (seq !== l.seq) return r.valid;                 // the person kept typing: a newer check wins
    setLiveState(kind, value, r.valid, r.message);
    return r.valid;
  } catch (e) {
    // Could not check right now (offline, rate limit): don't block; the server checks again on submit.
    if (seq === l.seq) setLiveState(kind, value, null);
    return true;
  }
}

function checkRegEmail(final = false) {
  const value = $('#regEmail').value.trim().toLowerCase();
  const bad = !value ? MSG_EMAIL_INVALID : (value.length > 150 || !EMAIL_FORMAT.test(value) ? MSG_EMAIL_INVALID : null);
  return runLiveCheck('email', value, bad, '/auth/check-email', { email: value }, final);
}

function checkRegMobile(final = false) {
  const raw = $('#regMobile').value.trim();
  const normalized = normalizeMobile(raw);
  const bad = !raw ? 'Please enter your mobile number.' : (normalized ? null : MSG_MOBILE_INVALID);
  return runLiveCheck('mobile', normalized || raw, bad, '/auth/check-mobile', { mobile: normalized }, final);
}

const liveEmail = debounce(() => checkRegEmail(), 600);
const liveMobile = debounce(() => checkRegMobile(), 600);
$('#regEmail').addEventListener('input', () => { setFieldState($('#regEmail'), $('#regEmailFeedback'), null); liveEmail(); });
$('#regEmail').addEventListener('blur', () => { if ($('#regEmail').value.trim()) checkRegEmail(); });
$('#regMobile').addEventListener('input', () => { setFieldState($('#regMobile'), $('#regMobileFeedback'), null); liveMobile(); });
$('#regMobile').addEventListener('blur', () => { if ($('#regMobile').value.trim()) checkRegMobile(); });


/* ---------- SMS OTP verification screen ---------- */
let otpInfo = null;          // last status from the API (never contains the code)
let otpExpiresAt = null;     // ms timestamp, or null when there is no usable code
let otpResendAt = 0;         // ms timestamp when "Resend OTP" becomes available
let otpTicker = null;

function otpMessage(text, tone = 'success') {
  hideError('otpError');
  $('#otpInfo').classList.add('d-none');
  if (!text) return;
  if (tone === 'danger' || tone === 'warning') showError('otpError', text);
  else { $('#otpInfo').textContent = text; $('#otpInfo').classList.remove('d-none'); }
}

function applyOtpStatus(v) {
  otpInfo = v;
  const byEmail = v.channel === 'email';
  $('#otpTitle').textContent = byEmail ? 'Verify your account' : 'Verify your mobile number';
  $('#otpVia').textContent = byEmail ? 'by email' : 'by SMS';
  $('#otpSpamHint').classList.toggle('d-none', !byEmail);
  $('#otpWrongText').textContent = byEmail ? 'Wrong email?' : 'Wrong number?';
  $('#otpChangeLink').textContent = byEmail ? 'Change email' : 'Change mobile number';
  $('#otpNewLabel').textContent = byEmail ? 'Correct email address' : 'Correct mobile number';
  $('#otpNewIcon').className = byEmail ? 'bi bi-envelope' : 'bi bi-phone';
  $('#otpNewHelp').textContent = byEmail ? 'Any code sent to the old email will stop working.' : 'Any code sent to the old number will stop working.';
  const input = $('#otpNewMobile');
  input.type = byEmail ? 'email' : 'tel';
  input.inputMode = byEmail ? 'email' : 'tel';
  input.autocomplete = byEmail ? 'email' : 'tel';
  input.placeholder = byEmail ? 'you@gmail.com' : '09XX XXX XXXX';
  input.maxLength = byEmail ? 150 : 20;
  otpExpiresAt = v.expires_in != null ? Date.now() + v.expires_in * 1000 : null;
  otpResendAt = Date.now() + (v.resend_in || 0) * 1000;
  $('#otpHasMobile').classList.toggle('d-none', !v.has_mobile);
  $('#otpNoMobile').classList.toggle('d-none', v.has_mobile);
  $('#otpChangeCancel').classList.toggle('d-none', !v.has_mobile);
  if (!v.has_mobile) $('#otpChangeForm').classList.remove('d-none');
  $('#otpMasked').textContent = v.mobile_masked || '';
  const left = v.attempts_left;
  $('#otpAttempts').textContent = left != null && left < 5 ? `${left} attempt${left === 1 ? '' : 's'} left` : '';
  otpTick();
  if (!otpTicker) otpTicker = setInterval(otpTick, 1000);
}

const mmss = s => `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;

function otpTick() {
  const now = Date.now();
  const timer = $('#otpTimer');
  if (otpExpiresAt === null) {
    timer.textContent = 'No active code. Tap "Resend OTP" to get one.';
    timer.className = 'text-danger';
  } else {
    const left = Math.ceil((otpExpiresAt - now) / 1000);
    timer.textContent = left > 0 ? `Code expires in ${mmss(left)}` : 'This code has expired. Tap "Resend OTP".';
    timer.className = left > 0 ? (left <= 60 ? 'text-warning-emphasis' : 'text-muted') : 'text-danger';
  }
  const btn = $('#otpResendBtn');
  const wait = Math.ceil((otpResendAt - now) / 1000);
  if (!btn.dataset.sending) {
    btn.disabled = wait > 0;
    btn.textContent = wait > 0 ? `Resend OTP in ${wait}s` : 'Resend OTP';
  }
}

function stopOtp() {
  clearInterval(otpTicker);
  otpTicker = null;
  otpInfo = null;
}

function showOtp(v, message, tone = 'success') {
  $('#otpCode').value = '';
  $('#otpCode').classList.remove('is-invalid');
  $('#otpChangeForm').classList.add('d-none');
  hideError('otpChangeError');
  applyOtpStatus(v);
  otpMessage(message, tone);
  showScreen('otp');
  if (v.has_mobile) $('#otpCode').focus(); else $('#otpNewMobile').focus();
}

/** Re-reads the status (e.g. after a wrong code). Goes back to log in when the OTP session is gone. */
async function refreshOtpStatus() {
  try {
    applyOtpStatus(await api('GET', '/auth/otp/status'));
  } catch (e) {
    if (e instanceof ApiError && e.status === 401) otpSessionEnded(e.message);
  }
}

function otpSessionEnded(message) {
  stopOtp();
  setLoginRole(loginRole === 'admin' ? 'student' : loginRole);
  showScreen('login');
  toast(message || 'Your verification session has ended. Please log in again.', 'warning');
}

/** Used at startup and when the API says the number is not verified. */
async function openOtpFromServer(message) {
  try {
    const v = await api('GET', '/auth/otp/status');
    setArea('public');
    showOtp(v, message || 'Enter the code we sent you to finish verifying your account.', 'info');
    return true;
  } catch (e) {
    return false;
  }
}

$('#otpCode').addEventListener('input', e => {
  e.target.value = e.target.value.replace(/\D/g, '').slice(0, 6);
  e.target.classList.remove('is-invalid');
});

$('#otpForm').addEventListener('submit', async e => {
  e.preventDefault();
  const input = $('#otpCode');
  const code = input.value.replace(/\D/g, '');
  if (!/^\d{6}$/.test(code)) {
    $('#otpFeedback').textContent = 'Enter all 6 digits.';
    input.classList.add('is-invalid');
    input.focus();
    return;
  }
  await busy($('#otpVerifyBtn'), async () => {
    try {
      const data = await api('POST', '/auth/otp/verify', { body: { otp: code } });
      stopOtp();
      toast(data.message);
      await startSession(data.user);
    } catch (err) {
      if (err instanceof ApiError && err.status === 401) return otpSessionEnded(err.message);
      input.value = '';
      otpMessage(err instanceof ApiError ? err.message : errorText(err), 'danger');
      input.focus();
      await refreshOtpStatus();
    }
  });
});

$('#otpResendBtn').addEventListener('click', async e => {
  const btn = e.currentTarget;
  if (btn.disabled) return;
  btn.dataset.sending = '1';
  btn.disabled = true;
  btn.textContent = 'Sending...';
  try {
    const data = await api('POST', '/auth/otp/resend');
    $('#otpCode').value = '';
    applyOtpStatus(data.verification);
    otpMessage(data.message, 'success');
    $('#otpCode').focus();
  } catch (err) {
    if (err instanceof ApiError && err.status === 401) return otpSessionEnded(err.message);
    otpMessage(err instanceof ApiError ? err.message : errorText(err), 'danger');
    await refreshOtpStatus();
  } finally {
    delete btn.dataset.sending;
    otpTick();
  }
});

$('#otpNewMobile').addEventListener('input', e => {
  e.target.classList.remove('is-invalid');
  e.target.setCustomValidity('');
});

$('#otpChangeForm').addEventListener('submit', async e => {
  e.preventDefault();
  hideError('otpChangeError');
  const input = $('#otpNewMobile');
  const byEmail = otpInfo && otpInfo.channel === 'email';
  const value = input.value.trim();
  if (byEmail ? !EMAIL_FORMAT.test(value) : !normalizeMobile(value)) {
    setFieldState(input, $('#otpNewMobileFeedback'), false,
      byEmail ? MSG_EMAIL_INVALID : (value ? MSG_MOBILE_INVALID : 'Please enter your mobile number.'));
    return;
  }
  await busy(e.target.querySelector('[type="submit"]'), async () => {
    try {
      const data = byEmail
        ? await api('POST', '/auth/otp/change-email', { body: { email: value } })
        : await api('POST', '/auth/otp/change-mobile', { body: { mobile_number: value } });
      input.value = '';
      setFieldState(input, $('#otpNewMobileFeedback'), null);
      $('#otpChangeForm').classList.add('d-none');
      $('#otpCode').value = '';
      applyOtpStatus(data.verification);
      otpMessage(data.message, data.sms_sent ? 'success' : 'danger');
      if (data.verification.has_mobile) $('#otpCode').focus();
    } catch (err) {
      if (err instanceof ApiError && err.status === 401) return otpSessionEnded(err.message);
      const fieldError = err && err.fields && (err.fields.mobile_number || err.fields.email);
      if (fieldError) {
        setFieldState(input, $('#otpNewMobileFeedback'), false, fieldError);
      } else {
        showError('otpChangeError', errorText(err));
      }
    }
  });
});

/* ---------- forgot password: 1. e-mail  2. verification code (sent to that e-mail)  3. new password ---------- */
let resetExpiresAt = null, resetResendAt = 0, resetTicker = null;

function forgotStep(n) {
  $('#forgotForm').classList.toggle('d-none', n !== 1);
  $('#resetCodeForm').classList.toggle('d-none', n !== 2);
  $('#resetForm').classList.toggle('d-none', n !== 3);
  $('#forgotTitle').textContent = ['Forgot password', 'Enter verification code', 'Set a new password'][n - 1];
  $$('#forgotSteps li').forEach(li => {
    const step = Number(li.dataset.step);
    li.classList.toggle('done', step < n);
    li.classList.toggle('now', step === n);
    if (step === n) li.setAttribute('aria-current', 'step'); else li.removeAttribute('aria-current');
  });
  if (n !== 2 && resetTicker) { clearInterval(resetTicker); resetTicker = null; }
}
function resetTick() {
  const now = Date.now();
  const left = resetExpiresAt ? Math.ceil((resetExpiresAt - now) / 1000) : 0;
  $('#resetTimer').textContent = resetExpiresAt === null ? 'No active code. Tap "Resend code".'
    : left > 0 ? `Code expires in ${mmss(left)}` : 'This code has expired. Tap "Resend code".';
  const wait = Math.ceil((resetResendAt - now) / 1000);
  const btn = $('#resetResendBtn');
  if (!btn.dataset.sending) {
    btn.disabled = wait > 0;
    btn.textContent = wait > 0 ? `Resend code in ${wait}s` : 'Resend code';
  }
}
function applyResetStatus(v) {
  resetExpiresAt = v.expires_in != null ? Date.now() + v.expires_in * 1000 : null;
  resetResendAt = Date.now() + (v.resend_in || 0) * 1000;
  $('#resetMasked').textContent = v.mobile_masked || 'your e-mail';
  resetTick();
  if (!resetTicker) resetTicker = setInterval(resetTick, 1000);
}
/** The message for one failed request: the note on the field when there is one, else the general message. */
const fieldError = (err, ...names) => {
  if (!(err instanceof ApiError)) return errorText(err);
  for (const n of names) if (err.fields && typeof err.fields[n] === 'string') return err.fields[n];
  return err.message;
};
function openForgot() {
  forgotStep(1);
  hideError('forgotError');
  hideError('loginInfo');
  $('#forgotEmail').value = $('#loginEmail').value.trim();
  showScreen('forgot');
  $('#forgotEmail').focus();
}
// step 1: the e-mail of the account -> a code is sent to it
$('#forgotForm').addEventListener('submit', async e => {
  e.preventDefault();
  hideError('forgotError');
  const email = $('#forgotEmail').value.trim();
  if (!EMAIL_FORMAT.test(email)) return showError('forgotError', MSG_EMAIL_INVALID);
  await busy(e.target.querySelector('[type="submit"]'), async () => {
    try {
      const data = await api('POST', '/auth/password/forgot', { body: { email } });
      forgotStep(2);
      $('#resetCode').value = '';
      hideError('resetCodeError');
      // The line above the box already says where the code went; the green note is for anything else
      // (for example "please wait 40 seconds" when a code was requested a moment ago).
      $('#resetInfo').textContent = data.message;
      $('#resetInfo').classList.toggle('d-none', /^We sent a 6-digit code/.test(data.message));
      applyResetStatus(data.verification);
      $('#resetCode').focus();
    } catch (err) {
      showError('forgotError', fieldError(err));
    }
  });
});
// step 2: the verification code
$('#resetCode').addEventListener('input', e => { e.target.value = e.target.value.replace(/\D/g, '').slice(0, 6); });
$('#resetCodeForm').addEventListener('submit', async e => {
  e.preventDefault();
  hideError('resetCodeError');
  const code = $('#resetCode').value;
  if (!/^\d{6}$/.test(code)) return showError('resetCodeError', 'Enter the 6-digit code we sent to your e-mail.');
  await busy(e.target.querySelector('[type="submit"]'), async () => {
    try {
      await api('POST', '/auth/password/verify', { body: { otp: code } });
      forgotStep(3);
      ['resetPassword', 'resetConfirm'].forEach(id => { $('#' + id).value = ''; });
      hideError('resetError');
      $('#resetPassword').focus();
    } catch (err) {
      if (err instanceof ApiError && err.status === 401) { toast(err.message, 'warning'); return openForgot(); }
      $('#resetCode').value = '';
      $('#resetInfo').classList.add('d-none');
      showError('resetCodeError', fieldError(err, 'otp'));
    }
  });
});
// step 3: the new password, then back to the log in page
$('#resetForm').addEventListener('submit', async e => {
  e.preventDefault();
  hideError('resetError');
  const pass = $('#resetPassword').value;
  if (pass.length < 8 || !/[A-Za-z]/.test(pass) || !/\d/.test(pass)) return showError('resetError', 'Use at least 8 characters, with a letter and a number.');
  if (pass !== $('#resetConfirm').value) return showError('resetError', 'The passwords do not match.');
  await busy(e.target.querySelector('[type="submit"]'), async () => {
    try {
      const data = await api('POST', '/auth/password/reset', { body: { new_password: pass } });
      ['resetPassword', 'resetConfirm'].forEach(id => { $('#' + id).value = ''; });
      showScreen('login');
      hideError('loginError');
      showError('loginInfo', data.message);
      $('#loginEmail').value = data.email;
      $('#loginPassword').value = '';
      $('#loginPassword').focus();
    } catch (err) {
      if (err instanceof ApiError && err.status === 401) { toast(err.message, 'warning'); return openForgot(); }
      showError('resetError', fieldError(err, 'new_password', 'otp'));
    }
  });
});
$('#resetResendBtn').addEventListener('click', async e => {
  const btn = e.currentTarget;
  if (btn.disabled) return;
  btn.dataset.sending = '1';
  btn.disabled = true;
  btn.textContent = 'Sending...';
  try {
    const data = await api('POST', '/auth/password/resend');
    applyResetStatus(data.verification);
    hideError('resetCodeError');
    $('#resetInfo').textContent = data.message;
    $('#resetInfo').classList.remove('d-none');
  } catch (err) {
    if (err instanceof ApiError && err.status === 401) { toast(err.message, 'warning'); return openForgot(); }
    showError('resetCodeError', fieldError(err));
  } finally {
    delete btn.dataset.sending;
    resetTick();
  }
});

const HOME_VIEW = { student: 'student-jobs', employer: 'employer-dashboard', admin: 'admin-dashboard' };

async function loadCategories() {
  if (!categories.length) {
    try {
      categories = (await api('GET', '/categories')).items;
    } catch (e) {
      handleError(e);
      return;
    }
  }
  const opts = categories.map(c => `<option value="${c.category_id}">${esc(c.category_name)}</option>`).join('');
  const keep = $('#fCategory').value;
  $('#fCategory').innerHTML = '<option value="all">All categories</option>' + opts;
  if (keep && $('#fCategory option[value="' + keep + '"]')) $('#fCategory').value = keep;
  $('#pjCategory').innerHTML = opts;
}

/** A round profile picture, or the person's initials when they have none. size: sm (40px), md (48px), lg (96px). */
function avatarHtml(url, name, size = 'md') {
  if (url) return `<img class="avatar avatar-${size}" src="${API_BASE}/${esc(url)}" alt="">`;
  const initials = String(name || '?').trim().split(/\s+/).slice(0, 2).map(w => w[0]).join('').toUpperCase();
  return `<span class="avatar avatar-${size} avatar-initials" aria-hidden="true">${esc(initials)}</span>`;
}
/** Draws the logged-in person's own picture everywhere it appears (top bar, profile page). */
function drawMyAvatar() {
  $$('[data-my-avatar]').forEach(el => { el.innerHTML = avatarHtml(session.avatar_url, session.display_name, el.dataset.myAvatar); });
  $$('[data-avatar-remove]').forEach(el => el.classList.toggle('d-none', !session.avatar_url));
}

function setNavUser() {
  drawMyAvatar();
  $('#navUserName').textContent = session.display_name;
  $('#navUserRole').textContent = ROLE_LABEL[session.role] || cap(session.role);
  // Sync the offcanvas drawer header
  $$('[data-drawer-name]').forEach(el => el.textContent = session.display_name);
  $$('[data-drawer-role]').forEach(el => el.textContent = ROLE_LABEL[session.role] || cap(session.role));
  // Until the profile is complete, only the profile page can be opened.
  const suspended = session.account_status === 'suspended';
  const locked = needsProfile();
  $$('.side-link, .drawer-link').forEach(b => {
    const isLocked = suspended ? b.dataset.id !== 'standing' : locked && b.dataset.id !== 'profile';
    b.classList.toggle('locked', isLocked);
    if (isLocked) b.setAttribute('aria-disabled', 'true'); else b.removeAttribute('aria-disabled');
  });
}

/** True for a job seeker / employer who still has to fill in their profile and documents. */
const needsProfile = () => !!session && session.role !== 'admin' && !session.profile_complete;

async function startSession(user) {
  if (user.account_status === 'suspended' && typeof startRestricted === 'function') return startRestricted(user);
  session = user;
  setArea('app');
  setNavUser();
  $$('[data-role-nav]').forEach(n => n.classList.toggle('d-none', n.dataset.roleNav !== user.role));
  $$('[data-drawer-nav]').forEach(n => n.classList.toggle('d-none', n.dataset.drawerNav !== user.role));
  await loadCategories();
  navigate(needsProfile() ? 'profile' : HOME_VIEW[user.role]);
  loadNotifications();
  clearInterval(notifTimer);
  notifTimer = setInterval(loadNotifications, 60000);
  window.scrollTo({ top: 0, behavior: 'instant' });
}


/* ---------- notifications (the bell) ---------- */
let notifTimer = null;

async function loadNotifications() {
  if (!session) return;
  let data;
  try { data = await api('GET', '/me/notifications'); } catch (e) { return; }
  const count = $('#bellCount');
  count.textContent = data.unread > 9 ? '9+' : data.unread;
  count.classList.toggle('d-none', !data.unread);
  $('#bellBtn').setAttribute('aria-label', data.unread ? `Notifications, ${data.unread} unread` : 'Notifications');
  $('#notifList').innerHTML = data.items.length ? data.items.map(n => `
    <button type="button" class="notif-item ${n.read ? '' : 'unread'}" data-action="open-notification" data-id="${esc(n.link_view || '')}">
      <div class="notif-title">${n.read ? '' : '<span class="visually-hidden">Unread: </span>'}${esc(n.title)}</div>
      ${n.body ? `<div class="notif-body">${esc(n.body)}</div>` : ''}
      <small class="text-muted">${fmtDate(n.created_at)}</small>
    </button>`).join('')
    : '<p class="text-muted small text-center py-4 mb-0">No notifications yet.</p>';
}

// Opening the bell marks everything as read.
$('#bellBtn').addEventListener('shown.bs.dropdown', async () => {
  if ($('#bellCount').classList.contains('d-none')) return;
  try { await api('POST', '/me/notifications/read'); } catch (e) { return; }
  $('#bellCount').classList.add('d-none');
  $('#bellBtn').setAttribute('aria-label', 'Notifications');
});

/** Puts the page back to the welcome screen (no API call). */
function resetToPublic(message, type = 'info') {
  session = null;
  clearInterval(notifTimer);
  $('#toastArea').innerHTML = '';            // don't show the last person's messages to the next one
  currentView = null;
  renderToken++;                       // forget any request still in flight
  Object.values(pages).forEach(p => { p.items = []; p.total = 0; });
  ['fSearch', 'uSearch'].forEach(id => { $('#' + id).value = ''; });
  $('#fCategory').value = 'all';
  $('#fSort').value = 'newest';
  $('#uRole').value = 'all';
  $$('.modal.show').forEach(m => bootstrap.Modal.getOrCreateInstance(m).hide());
  setArea('public');
  showScreen('welcome');
  if (message) toast(message, type);
}

function forceLogout(message) {
  if (session) resetToPublic(message, 'warning');
}

async function logout() {
  try { await api('POST', '/auth/logout'); } catch (e) { /* leaving anyway */ }
  resetToPublic();
}


/* =============================================================
   5. NAVIGATION
   Each view has a render function that fetches its data, then draws it.
   ============================================================= */
const renderers = {};        // filled in below: one async render function per view
let currentView = null;
let renderToken = 0;         // bumped on every draw so a slow, outdated response never overwrites a newer one
let pendingJobFilter = null; // "view applicants" on My postings jumps here with a job selected

// Which element(s) show a spinner / error while a view loads.
const VIEW_TARGETS = {
  'student-jobs': ['#jobList'], 'student-applications': ['#applicationList'], 'student-shifts': ['#shiftList'], 'profile': ['#docList'],
  'employer-dashboard': ['#empStats', '#empRecent'], 'employer-post': [], 'employer-jobs': ['#empJobList'],
  'employer-applicants': ['#applicantList'],
  'admin-dashboard': ['#adminStats', '#adminPendingPreview', '#adminReportPreview'],
  'admin-verifications': ['#verifyStudentList', '#verifyList'], 'admin-reports': ['#reportList'],
  'admin-users': ['#userTable'], 'admin-jobs': ['#adminJobTable'], 'admin-applications': ['#adminAppTable']
};

/** Puts html inside a target; table bodies get it wrapped in a full-width row. */
function fillTarget(el, html) {
  el.innerHTML = el.tagName === 'TBODY' ? `<tr><td colspan="6" class="p-3">${html}</td></tr>` : html;
}

function navigate(view) {
  if (session && session.account_status === 'suspended') view = 'standing';
  else if (needsProfile() && view !== 'profile') {
    toast('Please complete your profile first.', 'warning');
    view = 'profile';
  }
  currentView = view;
  $$('#appArea .view').forEach(v => v.classList.add('d-none'));
  $('#view-' + view).classList.remove('d-none');
  $$('.side-link, .drawer-link').forEach(b => {
    b.classList.toggle('active', b.dataset.id === view);
    if (b.dataset.id === view) b.setAttribute('aria-current', 'page'); else b.removeAttribute('aria-current');
  });
  // Close the mobile drawer when a link is tapped
  const drawerEl = document.getElementById('sidebarDrawer');
  if (drawerEl) { const inst = bootstrap.Offcanvas.getInstance(drawerEl); if (inst) inst.hide(); }
  setTitle(view === 'profile' && session && session.role === 'employer' ? 'Business profile' : (VIEW_TITLE[view] || SITE_NAME));
  focusHeading($('#view-' + view));
  (VIEW_TARGETS[view] || []).forEach(sel => fillTarget($(sel), loadingHtml));
  return refresh();
}

/** Re-fetches and re-draws the current view (and the admin count badges). */
async function refresh() {
  const view = currentView;
  if (!view || !session) return;
  const token = ++renderToken;
  try {
    await renderers[view](token);
    if (token === renderToken && session.role === 'admin' && view !== 'admin-dashboard') updateAdminBadges();
    if (token === renderToken) loadNotifications();
    if (token === renderToken && typeof updateMessageBadge === 'function') updateMessageBadge();
  } catch (e) {
    if (token !== renderToken || e.handled) return;
    const targets = VIEW_TARGETS[view] || [];
    if (!targets.length) return handleError(e);
    targets.forEach((sel, i) => fillTarget($(sel), i === 0 ? errorBox(errorText(e)) : ''));
  }
}

function setBadge(sel, n) {
  const el = $(sel);
  el.textContent = n;
  el.classList.toggle('d-none', !n);
}
function setAdminBadges(stats) {
  setBadge('#navBadgeVerify', stats.awaiting_verification);
  setBadge('#navBadgeReports', stats.open_reports);
  // Sync drawer badges too
  setBadge('[data-drawer-badge-verify]', stats.awaiting_verification);
  setBadge('[data-drawer-badge-reports]', stats.open_reports);
}
async function updateAdminBadges() {
  try { setAdminBadges(await api('GET', '/admin/stats')); } catch (e) { /* badges are optional */ }
}

// Lists that can grow: what is on screen now, plus how many exist in total.
const pages = { jobs: { items: [], total: 0 }, users: { items: [], total: 0 }, adminJobs: { items: [], total: 0 } };

/** How many rows to ask for on a refresh, so already-loaded "pages" are not lost. */
const refreshLimit = (state, pageSize, max) => Math.min(max, Math.max(pageSize, state.items.length));


/* =============================================================
   6. STUDENT SCREENS
   ============================================================= */
const appCache = {};     // application_id -> application, so buttons can find the job / employer name

let nearOrigin = null;    // { lat, lng } from the browser, only when the person chose "Nearest to me" and allowed it

function jobFilters() {
  const cat = $('#fCategory').value;
  const sort = $('#fSort').value;
  return { q: $('#fSearch').value.trim(), category_id: cat === 'all' ? '' : cat, sort, province: $('#fProvince').value,
           ...(sort === 'nearest' && nearOrigin ? nearOrigin : {}) };
}

const STUDENT_BANNERS = {
  expired: '<div class="alert alert-danger"><i class="bi bi-calendar-x me-1"></i> <strong>Your verification for this semester has ended.</strong> Upload your new COR in <button type="button" class="link-btn" data-action="go" data-id="profile">My profile</button> to renew it. You can browse jobs but not apply until an admin approves it.</div>',
  renew: until => `<div class="alert alert-warning"><i class="bi bi-calendar-event me-1"></i> <strong>Your verification ends on ${esc(until)}.</strong> Upload your COR for the new semester in <button type="button" class="link-btn" data-action="go" data-id="profile">My profile</button> to renew it.</div>`,
  pending: '<div class="alert alert-info"><i class="bi bi-hourglass-split me-1"></i> <strong>Your COR and school ID are being reviewed.</strong> You can browse jobs now and apply once an admin verifies you.</div>',
  rejected: note => `<div class="alert alert-danger"><i class="bi bi-x-octagon me-1"></i> <strong>Your documents were not approved.</strong> ${esc(note || '')} <button type="button" class="link-btn" data-action="go" data-id="profile">Upload new copies</button>.</div>`
};

renderers['student-jobs'] = async function (t) {
  const [list, mine, places] = await Promise.all([
    api('GET', '/jobs', { query: { ...jobFilters(), limit: refreshLimit(pages.jobs, JOBS_PAGE, 100) } }),
    api('GET', '/me/applications'),
    api('GET', '/jobs/provinces')
  ]);
  if (t !== renderToken) return;
  const keep = $('#fProvince').value;
  $('#fProvince').innerHTML = '<option value="">All locations</option>'
    + places.items.map(p => `<option value="${esc(p.province)}">${esc(p.province)} (${p.count})</option>`).join('')
    + (places.remote ? `<option value="remote">Remote / work from home (${places.remote})</option>` : '');
  $('#fProvince').value = [...$('#fProvince').options].some(o => o.value === keep) ? keep : '';
  const st = session.student || {};
  $('#studentBanner').innerHTML = st.verification_status === 'expired' ? STUDENT_BANNERS.expired
    : st.verification_status === 'verified' && st.renew_open ? STUDENT_BANNERS.renew(new Date(st.verification_expires_at).toLocaleDateString('en-PH', { month: 'long', day: 'numeric', year: 'numeric' }))
    : st.verification_status === 'pending' ? STUDENT_BANNERS.pending
    : st.verification_status === 'rejected' ? STUDENT_BANNERS.rejected(st.verification_note) : '';
  pages.jobs.items = list.items;
  pages.jobs.total = list.total;

  const chip = $('#pendingCounter');
  chip.textContent = `${mine.pending_count} of ${mine.max_pending} pending applications`;
  chip.classList.toggle('full', mine.pending_count >= mine.max_pending);
  drawJobList();
};

function drawJobList() {
  const { items, total } = pages.jobs;
  $('#jobCount').textContent = total ? `Showing ${items.length} of ${total} job${total === 1 ? '' : 's'}` : '';
  $('#jobList').innerHTML = items.length
    ? items.map(jobCard).join('') + (items.length < total
        ? `<div class="col-12 text-center">${loadMoreBtn('more-jobs', items.length, total)}</div>` : '')
    : `<div class="col-12">${emptyState('search', 'No jobs match your search.')}</div>`;
}

async function loadMoreJobs() {
  const more = await api('GET', '/jobs', { query: { ...jobFilters(), limit: JOBS_PAGE, offset: pages.jobs.items.length } });
  pages.jobs.items = pages.jobs.items.concat(more.items);
  pages.jobs.total = more.total;
  drawJobList();
}

function jobCard(job) {
  const emp = job.employer;
  const applied = job.my_application;
  return `
    <div class="col-md-6 col-xl-4">
      <article class="card job-card h-100">
        <div class="card-body d-flex flex-column">
          <div class="d-flex justify-content-between align-items-start mb-2">
            <span class="badge badge-soft">${esc(job.category_name)}</span>
            <small class="text-muted">${fmtDate(job.posted_at)}</small>
          </div>
          <h2 class="h5 mb-1">${esc(job.title)}</h2>
          <p class="employer-line mb-3">${esc(emp.employer_name)} ${verifiedMark(emp)} ${ratingHtml(emp)}</p>
          <ul class="job-meta list-unstyled small mb-3">
            <li><i class="bi bi-geo-alt"></i>${esc(job.address ? `${job.address.barangay}, ${job.address.city}` : job.location_text)}</li>
            <li><i class="bi bi-clock"></i>${esc(job.schedule_text || 'Schedule not set')}</li>
            <li><i class="bi bi-people"></i>${job.slots_left} of ${job.slots} slot(s) left</li>
            ${job.distance_km != null ? `<li><i class="bi bi-signpost-2"></i>${job.distance_km < 1 ? 'Less than 1 km away' : `About ${job.distance_km} km away`}</li>` : ''}
          </ul>
          <div class="mt-auto d-flex justify-content-between align-items-center">
            ${payHtml(job)}
            <div class="d-flex align-items-center gap-2">
              ${applied ? appBadge(applied) : ''}
              <button class="btn btn-sm btn-brand" data-action="open-job" data-id="${job.job_id}">View details</button>
            </div>
          </div>
        </div>
      </article>
    </div>`;
}

async function openJobModal(id) {
  const job = await api('GET', '/jobs/' + id);     // the full job: requirements + employer bio
  const emp = job.employer;
  const applied = job.my_application;
  const canApply = job.job_status === 'open' && job.slots_left > 0;

  $('#jobModalTitle').textContent = job.title;
  $('#jobModalBody').innerHTML = `
    <span class="badge badge-soft mb-3">${esc(job.category_name)}</span>
    <p>${esc(job.description).replace(/\n/g, '<br>')}</p>
    ${job.requirements ? `<p class="small"><strong>Requirements:</strong><br>${esc(job.requirements).replace(/\n/g, '<br>')}</p>` : ''}
    <div class="detail-grid mb-4">
      <div class="detail-item"><small>Pay</small>${payHtml(job)}</div>
      <div class="detail-item"><small>Schedule</small><strong>${esc(job.schedule_text || 'Not set')}</strong></div>
      <div class="detail-item"><small>Location</small><strong>${esc(job.location_text)}</strong></div>
      <div class="detail-item"><small>Work type</small><strong>${esc(WORK_LABEL[job.work_type] || job.work_type)}</strong></div>
      <div class="detail-item"><small>Slots left</small><strong>${job.slots_left} of ${job.slots}</strong></div>
      <div class="detail-item"><small>Posted</small><strong>${fmtDate(job.posted_at)}</strong></div>
    </div>
    ${job.address && job.address.latitude != null ? `
      <div class="mb-4">
        <div id="jobMap" class="job-map"></div>
        <div class="d-flex justify-content-between small mt-1">
          <span class="text-muted"><i class="bi bi-geo-alt"></i> ${esc(job.address.text)}</span>
          <a href="${directionsUrl(job.address.latitude, job.address.longitude)}" target="_blank" rel="noopener" class="link-brand fw-semibold">Directions<span class="visually-hidden"> (opens in a new tab)</span></a>
        </div>
      </div>` : ''}
    ${session.role === 'student' && job.address && job.address.latitude != null ? `
      <div class="route-box mb-4" id="routeBox">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
          <div><strong><i class="bi bi-signpost-split"></i> Getting there</strong>
            <div class="small text-muted">Real road distance and travel time from your location.</div></div>
          <button type="button" class="btn btn-sm btn-outline-brand" id="routeBtn" data-action="load-route" data-id="${job.job_id}">Show distance &amp; time</button>
        </div>
        <div id="routeResult" class="mt-2" aria-live="polite"></div>
      </div>` : ''}
    <div class="row-card mb-3">
      <div class="fw-bold">${esc(emp.employer_name)} ${verifiedMark(emp)} ${ratingHtml(emp)}</div>
      ${emp.city ? `<div class="small text-muted"><i class="bi bi-shop"></i> ${esc(emp.city)}</div>` : ''}
      <p class="small text-muted mb-0 mt-1">${esc(emp.bio || '')}</p>
    </div>
    <div class="alert alert-warning small mb-0">
      <i class="bi bi-shield-exclamation"></i> Never pay money to get a job. If something feels unsafe or suspicious, use the Report button.
    </div>`;
  $('#jobModalFooter').innerHTML = `
    <button class="btn btn-link text-danger text-decoration-none p-0" data-action="report-job" data-id="${job.job_id}">
      <i class="bi bi-flag"></i> Report this job
    </button>
    ${applied
      ? `<span>Your application: ${appBadge(applied)}</span>`
      : canApply
        ? `<button class="btn btn-brand" data-action="apply" data-id="${job.job_id}">Apply now</button>`
        : '<span class="text-muted">This job is no longer open.</span>'}`;
  if (session.role !== 'student') $('#jobModalFooter').querySelector('[data-action="report-job"]').remove();
  if (session.role !== 'student' && !applied) $('#jobModalFooter').lastElementChild.remove();
  if (job.address && job.address.latitude != null) {
    $('#jobModal').addEventListener('shown.bs.modal', () => {
      jobMap = showMiniMap($('#jobMap'), job.address.latitude, job.address.longitude, job.title);
    }, { once: true });
  }
  modal('jobModal').show();
}
let jobMap = null;
let routeLayer = null;

/** Asks our server (which asks the OSRM routing API) how far and how long it is to this job, and draws the road on the map. */
async function loadRoute(jobId) {
  const btn = $('#routeBtn'), out = $('#routeResult');
  if (!btn) return;
  btn.disabled = true;
  out.innerHTML = '<span class="text-muted small"><span class="spinner-border spinner-border-sm me-1"></span> Finding the best road...</span>';
  try {
    let from = nearOrigin;             // the browser's location, if the person already allowed it
    if (!from && navigator.geolocation) {
      from = await new Promise(resolve => navigator.geolocation.getCurrentPosition(
        pos => resolve({ from_lat: pos.coords.latitude.toFixed(5), from_lng: pos.coords.longitude.toFixed(5) }),
        () => resolve(null), { timeout: 8000, maximumAge: 600000 }));
    } else if (from) {
      from = { from_lat: from.lat, from_lng: from.lng };
    }
    const r = await api('GET', `/jobs/${jobId}/route`, { query: from || {} });
    if (!$('#routeResult')) return;               // the pop-up was closed meanwhile
    const time = r.duration_min >= 60 ? `${Math.floor(r.duration_min / 60)} h ${r.duration_min % 60} min` : `${r.duration_min} min`;
    out.innerHTML = `
      <div class="route-stats">
        <span><i class="bi bi-signpost-2"></i> <strong>${r.distance_km} km</strong></span>
        <span><i class="bi bi-clock-history"></i> <strong>about ${time}</strong></span>
      </div>
      <div class="small text-muted mt-1">${r.source === 'osrm'
        ? 'By road, by car or motorbike. Jeepney and tricycle trips can take longer. Route from OpenStreetMap data (OSRM).'
        : 'Estimate only (the route service is not answering right now): straight-line distance plus 30%.'}</div>`;
    if (jobMap && r.path.length > 1) {
      if (routeLayer) routeLayer.remove();
      routeLayer = L.layerGroup([
        L.polyline(r.path, { color: '#05606f', weight: 5, opacity: 0.85, dashArray: r.source === 'osrm' ? null : '8 8' }),
        L.circleMarker([r.from.latitude, r.from.longitude], { radius: 7, color: '#fff', weight: 2, fillColor: '#f2a900', fillOpacity: 1 }).bindTooltip('You')
      ]).addTo(jobMap);
      jobMap.closePopup();
      jobMap.fitBounds(L.latLngBounds(r.path), { padding: [30, 30] });
    }
    btn.textContent = 'Refresh';
  } catch (e) {
    if (e.handled) return;
    out.innerHTML = `<div class="small text-danger">${esc(e instanceof ApiError ? e.message : 'Could not get the route. Please try again.')}</div>`;
  } finally {
    btn.disabled = false;
  }
}
$('#jobModal').addEventListener('hidden.bs.modal', () => { routeLayer = null; if (jobMap) { jobMap.remove(); jobMap = null; } });

async function applyToJob(id) {
  try {
    await api('POST', `/jobs/${id}/apply`);
  } catch (e) {
    handleError(e);
    modal('jobModal').hide();
    return refresh();                    // the job may have just filled up or closed
  }
  modal('jobModal').hide();
  toast('Application sent! The employer will review it.');
  return refresh();
}

renderers['student-applications'] = async function (t) {
  const data = await api('GET', '/me/applications');
  if (t !== renderToken) return;
  $('#view-student-applications p.text-muted').textContent =
    `You can have up to ${data.max_pending} pending applications at a time (${data.pending_count} right now).`;

  data.items.forEach(a => { appCache[a.application_id] = a; });
  $('#applicationList').innerHTML = data.items.length ? data.items.map(a => {
    const job = a.job;
    const emp = job.employer;
    let extra = a.status_reason && ['rejected', 'withdrawn'].includes(a.status)
      ? `<div class="small text-muted mt-2"><i class="bi bi-info-circle"></i> ${esc(a.status_reason)}</div>` : '';
    if (a.terms) {
      extra = `<div class="locked-note mt-3"><i class="bi bi-lock-fill"></i> Terms locked: ${peso(a.terms.pay_amount)}${PAY_LABEL[a.terms.pay_basis]},
        ${esc(a.terms.schedule_text || 'schedule to be agreed')} at ${esc(a.terms.location_text)}.
        Contact ${esc(emp.employer_name)}: ${esc(a.employer_contact || 'no number given')}</div>`;
    }
    let rateBit = '';
    if (a.status === 'completed') {
      rateBit = a.can_rate
        ? `<button class="btn btn-sm btn-brand" data-action="rate-employer" data-id="${a.application_id}"><i class="bi bi-star"></i> Rate employer</button>`
        : a.my_rating ? myRatingHtml(a.my_rating) : '';
    }
    return `
      <div class="row-card">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
          <div>
            <h2 class="h6 fw-bold mb-1">${esc(job.title)}</h2>
            <div class="small text-muted">${esc(emp.employer_name)} ${verifiedMark(emp)} &middot; Applied ${fmtDate(a.applied_at)} &middot; ${payHtml(job)}</div>
          </div>
          <div class="d-flex align-items-center gap-2">
            ${appBadge(a)}
            ${rateBit}
            ${['pending', 'accepted', 'completed'].includes(a.status) ? `<button class="btn btn-sm btn-outline-brand" data-action="open-chat" data-id="${a.application_id}"><i class="bi bi-chat-dots"></i> Message</button>` : ''}
            ${a.status === 'pending' ? `<button class="btn btn-sm btn-outline-secondary" data-action="withdraw" data-id="${a.application_id}">Withdraw</button>` : ''}
          </div>
        </div>
        ${extra}
      </div>`;
  }).join('') : emptyState('card-checklist', "You haven't applied to any jobs yet.",
    '<button class="btn btn-brand btn-sm" data-action="go" data-id="student-jobs">Browse jobs</button>');
};

/* ---------- shift monitoring (student) ---------- */
renderers['student-shifts'] = async function (t) {
  const data = await api('GET', '/me/shifts');
  if (t !== renderToken) return;
  const shifts = data.items || [];

  shifts.forEach(s => { appCache[s.application_id] = s; });

  $('#shiftList').innerHTML = shifts.length ? shifts.map(s => {
    const job = s.job;
    const emp = s.employer;

    // determine which step we're on
    const checkedIn = !!s.checked_in_at;
    const completed = s.status === 'completed';

    let step = 0;                           // 0 = accepted only
    if (checkedIn && !completed) step = 1;  // checked in, working
    if (completed) step = 2;                // checked out / done

    const steps = [
      { label: 'Application accepted', icon: 'bi-check-circle-fill' },
      { label: 'Checked in',           icon: 'bi-box-arrow-in-right' },
      { label: completed ? 'Checked out' : 'Check out', icon: 'bi-box-arrow-right' }
    ];

    const stepsHtml = steps.map((st, i) => {
      let cls = 'shift-step';
      if (i < step || (i === step && (i === 0 || completed))) cls += ' done';
      else if (i === step && !completed && (i === 1)) cls += ' active';
      else if (i === 0 && step === 0) cls += ' active';
      return `
        <div class="${cls}">
          <div class="step-dot"><i class="bi ${st.icon}"></i></div>
          <span class="step-label">${st.label}</span>
          ${i === 0 ? `<span class="step-time">${fmtDate(s.decided_at)}</span>` : ''}
          ${i === 1 && checkedIn ? `<span class="step-time">${fmtDateTime(s.checked_in_at)}</span>` : ''}
          ${i === 2 && completed ? `<span class="step-time">${fmtDateTime(s.completed_at)}</span>` : ''}
        </div>`;
    }).join('');

    // action buttons
    let actionBtn = '';
    if (!checkedIn && !completed) {
      actionBtn = `<button class="btn btn-brand btn-sm" data-action="checkin" data-id="${s.application_id}"><i class="bi bi-box-arrow-in-right"></i> Check in</button>`;
    } else if (checkedIn && !completed) {
      actionBtn = `<button class="btn btn-brand btn-sm" data-action="checkout" data-id="${s.application_id}"><i class="bi bi-box-arrow-right"></i> Check out</button>`;
    } else if (completed && s.can_rate) {
      actionBtn = `<button class="btn btn-brand btn-sm" data-action="rate-employer" data-id="${s.application_id}"><i class="bi bi-star"></i> Rate employer</button>`;
    } else if (completed && s.my_rating) {
      actionBtn = myRatingHtml(s.my_rating);
    }

    const statusLabel = completed ? 'Completed' : (checkedIn ? 'Working now' : 'In progress');
    const statusTone  = completed ? 'primary' : 'success';

    return `
      <div class="row-card shift-card">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
          <div>
            <h2 class="h6 fw-bold mb-1">${esc(job.title)}</h2>
            <div class="small text-muted">${esc(emp.employer_name)} ${verifiedMark(emp)} ${ratingHtml(emp)}</div>
          </div>
          <span class="badge bg-${statusTone}-subtle text-${statusTone}-emphasis">${statusLabel}</span>
        </div>

        <div class="shift-details mb-3">
          <div class="shift-detail"><i class="bi bi-calendar3"></i> ${esc(job.schedule_text || 'Flexible')}</div>
          <div class="shift-detail"><i class="bi bi-geo-alt"></i> ${esc(job.location_text)}</div>
          <div class="shift-detail"><i class="bi bi-cash-coin"></i> ${payHtml(job)}</div>
        </div>

        <div class="shift-progress">${stepsHtml}</div>

        <div class="d-flex gap-2 mt-3">
          ${actionBtn}
          <button class="btn btn-sm btn-outline-brand" data-action="open-chat" data-id="${s.application_id}"><i class="bi bi-chat-dots"></i> Message</button>
        </div>
      </div>`;
  }).join('') : emptyState('clock-history', "No active or recent shifts.",
    '<button class="btn btn-brand btn-sm" data-action="go" data-id="student-jobs">Browse jobs</button>');
};

// date+time formatter for shift timestamps
const fmtDateTime = iso => iso ? new Date(iso).toLocaleString('en-PH', {
  month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit'
}) : '';

/* ---------- profile page (also the first-time "complete your profile" step) ---------- */
let pfPicker = null;      // employer business address picker
const DOCS_FOR = {
  student:  [['cor', 'Certificate of Registration (COR)', true], ['school_id', 'School ID', true]],
  employer: [['valid_id', 'Government-issued ID', true], ['business_permit', 'Business permit / DTI / SEC', false]]
};

renderers['profile'] = async function (t) {
  const data = await api('GET', '/me/profile');
  if (t !== renderToken) return;
  fillProfile(data);
};

function verificationBox(status, note, role) {
  const what = role === 'employer' ? 'business details and ID' : 'COR and school ID';
  const box = {
    unsubmitted: `<p class="mb-0 small text-muted">Complete your profile and upload your ${what}. An admin will then review them.</p>`,
    pending: `<p class="mb-1">${statusBadge('pending', 'Under review')}</p><p class="small text-muted mb-0">An admin is checking your ${what}. You will get a notification.</p>`,
    verified: `<p class="mb-1">${statusBadge('verified', 'Verified')}</p><p class="small text-muted mb-0">${role === 'employer' ? 'You can post jobs.' : 'You can apply for jobs.'} Uploading a new document sends it for review again.</p>`,
    rejected: `<p class="mb-1">${statusBadge('rejected', 'Not approved')}</p><p class="small mb-0">${esc(note || 'Please upload clearer copies of your documents.')}</p>`,
    expired: `<p class="mb-1">${statusBadge('rejected', 'Expired')}</p><p class="small mb-0">Your verification for the semester has ended. Upload your COR for this semester to renew it.</p>`
  };
  return box[status] || box.unsubmitted;
}

/** The ID number box: required until one is saved; afterwards blank means "keep the saved one". */
function setIdField(id, u) {
  const input = $('#' + id);
  input.value = '';
  input.required = !u.id_number_last4;
  input.placeholder = u.id_number_last4 ? `Saved: ending in ${u.id_number_last4}` : 'e.g. 2023-00145';
  $('#' + id + 'Help').textContent = u.id_number_last4
    ? 'Leave blank to keep the saved number. One person, one account.'
    : 'Required. One person, one account: the same ID number cannot be used twice.';
}

function fillProfile(data) {
  const u = data.user;
  session = u;
  setNavUser();
  const isStudent = u.role === 'student';
  $('#pfStudent').classList.toggle('d-none', !isStudent);
  $('#pfStudent').disabled = !isStudent;
  $('#pfEmployer').classList.toggle('d-none', isStudent);
  $('#pfEmployer').disabled = isStudent;
  $('#profileTitle').textContent = u.display_name || u.full_name;
  $('#view-profile [data-profile-kind]').textContent = !u.profile_complete ? 'Complete your profile' : isStudent ? 'My profile' : 'Business profile';
  $('#profileSubtitle').textContent = isStudent
    ? 'Employers see this, together with your COR and school ID, when you apply.'
    : 'Job seekers see your business name, description and location.';
  $('#profileBanner').innerHTML = u.profile_complete ? '' : `
    <div class="alert alert-warning"><i class="bi bi-person-exclamation me-1"></i>
      <strong>Almost there!</strong> Please add: ${esc(u.profile_missing.join(', '))}. You can use KitaKita once your profile is complete.</div>`;

  if (isStudent) {
    const st = u.student;
    $('#pfName').value = u.full_name;
    $('#pfBirth').value = st.birth_date || '';
    $('#pfBirth').max = new Date(Date.now() - 15 * 365.25 * 864e5).toISOString().slice(0, 10);
    $('#pfAge').textContent = st.age != null ? `(${st.age} years old)` : '';
    $('#pfSchool').value = st.school;
    $('#pfCourse').value = st.course;
    $('#pfBio').value = st.bio || '';
    $('#pfSkills').value = (data.skills || []).join(', ');
    $('#pfExperience').value = st.experience || '';
    $('#pfNoExp').checked = /^no work experience yet/i.test(st.experience || '');
    $('#verifyStatusBox').innerHTML = verificationBox(st.verification_status, st.verification_note, 'student')
      + (st.verification_status === 'verified' && st.verification_expires_at
        ? `<p class="small text-muted mt-2 mb-0"><i class="bi bi-calendar-check"></i> Valid until ${new Date(st.verification_expires_at).toLocaleDateString('en-PH', { month: 'long', day: 'numeric', year: 'numeric' })}${st.renew_open ? ' &middot; <strong>upload your new COR to renew</strong>' : ''}.</p>` : '');
    setIdField('pfIdNumber', u);
  } else {
    const em = u.employer;
    $('#pfBizName').value = em.employer_name;
    $('#pfBizType').value = em.employer_type;
    $('#pfContactPerson').value = em.contact_person || '';
    $('#pfContact').value = u.contact_number || '';
    $('#pfBizBio').value = em.bio || '';
    setIdField('pfEmpIdNumber', u);
    if (!pfPicker) pfPicker = createAddressPicker($('#pfAddress'), 'pfAddr');
    pfPicker.set(em.address).then(() => pfPicker.refreshMap());
    setTimeout(() => pfPicker.refreshMap(), 60);
    $('#verifyStatusBox').innerHTML = verificationBox(u.profile_complete ? em.verification_status : 'unsubmitted', em.verification_note, 'employer');
  }
  drawDocList(u);
}

function drawDocList(u) {
  const have = Object.fromEntries((u.documents || []).map(d => [d.doc_type, d]));
  $('#docList').innerHTML = DOCS_FOR[u.role].map(([type, label, required]) => {
    const d = have[type];
    return `
      <div class="doc-card ${d ? '' : 'missing'}">
        <div class="doc-icon"><i class="bi bi-${d ? (d.is_image ? 'file-earmark-image' : 'file-earmark-pdf') : 'cloud-upload'}"></i></div>
        <div class="doc-meta">
          <strong class="small">${esc(label)}</strong> ${required ? '' : '<span class="badge text-bg-light">optional</span>'}
          <small>${d ? `${esc(d.original_name)} &middot; ${fmtDate(d.uploaded_at)}` : 'Not uploaded yet'}</small>
        </div>
        ${d ? `<button type="button" class="btn btn-sm btn-light" data-action="view-doc" data-id="${d.document_id}" data-image="${d.is_image ? 1 : 0}" data-label="${esc(label)}" aria-label="View ${esc(label)}"><i class="bi bi-eye"></i></button>` : ''}
        <label class="btn btn-sm ${d ? 'btn-outline-brand' : 'btn-brand'} mb-0">
          ${d ? 'Replace' : 'Upload'}
          <input type="file" class="d-none doc-input" data-type="${type}" accept="image/jpeg,image/png,application/pdf">
        </label>
      </div>`;
  }).join('');
}

/** Uploads one document (multipart). The API answers with the updated profile. */
async function uploadDocument(input) {
  const file = input.files[0];
  if (!file) return;
  if (file.size > 5 * 1024 * 1024) return toast('That file is larger than 5 MB. Please choose a smaller file.', 'warning');
  const form = new FormData();
  form.append('doc_type', input.dataset.type);
  form.append('file', file);
  const label = input.closest('label');
  label.classList.add('disabled');
  label.firstChild.textContent = 'Uploading...';
  try {
    const res = await fetch(API_BASE + '/me/documents', {
      method: 'POST', credentials: 'same-origin', body: form,
      headers: { Accept: 'application/json', 'X-KitaKita-Upload': '1', 'X-CSRF-Token': await getCsrfToken() }
    });
    const json = await res.json().catch(() => null);
    if (!json || !json.ok) throw new ApiError(res.status, (json && json.error && json.error.message) || 'Upload failed. Please try again.');
    const wasComplete = session.profile_complete;
    fillProfile(json.data);
    toast('Document uploaded.');
    if (!wasComplete && session.profile_complete) profileCompleted();
  } catch (e) {
    handleError(e);
    drawDocList(session);
  }
}
document.addEventListener('change', e => { if (e.target.classList.contains('doc-input')) uploadDocument(e.target); });

function profileCompleted() {
  toast(session.role === 'student'
    ? 'Profile complete! An admin will check your COR and school ID. You can browse jobs meanwhile.'
    : 'Profile complete! An admin will verify your business so you can post jobs.');
  navigate(HOME_VIEW[session.role]);
}

$('#pfNoExp').addEventListener('change', e => {
  if (e.target.checked) $('#pfExperience').value = 'No work experience yet.';
  else if (/^no work experience yet/i.test($('#pfExperience').value)) $('#pfExperience').value = '';
});
$('#pfBirth').addEventListener('change', e => {
  const b = new Date(e.target.value);
  const age = isNaN(b) ? null : Math.floor((Date.now() - b) / (365.25 * 864e5));
  $('#pfAge').textContent = age != null && age >= 0 ? `(${age} years old)` : '';
});

$('#profileForm').addEventListener('submit', async e => {
  e.preventDefault();
  hideError('profileError');
  const isStudent = session.role === 'student';
  const addressProblem = !isStudent && pfPicker ? pfPicker.check() : '';
  if (!validate(e.target) || addressProblem) return;
  const body = isStudent
    ? { full_name: $('#pfName').value.trim(), birth_date: $('#pfBirth').value, school: $('#pfSchool').value.trim(),
        course: $('#pfCourse').value.trim(), bio: $('#pfBio').value.trim(), skills: $('#pfSkills').value.trim(),
        experience: $('#pfExperience').value.trim(), id_number: $('#pfIdNumber').value.trim() }
    : { employer_type: $('#pfBizType').value, contact_person: $('#pfContactPerson').value.trim(),
        contact_number: $('#pfContact').value.trim(), bio: $('#pfBizBio').value.trim(), ...pfPicker.value(),
        id_number: $('#pfEmpIdNumber').value.trim() };
  await busy(e.target.querySelector('[type="submit"]'), async () => {
    try {
      const wasComplete = session.profile_complete;
      const data = await api('PUT', '/me/profile', { body });
      e.target.classList.remove('was-validated');
      fillProfile(data);
      if (!wasComplete && session.profile_complete) return profileCompleted();
      toast(session.profile_complete ? 'Profile saved.' : 'Saved. Upload your documents to finish.');
    } catch (err) {
      if (err.fields && err.fields.address && pfPicker) pfPicker.showError(err.fields.address);
      if (!err.handled) showError('profileError', errorText(err));
    }
  });
});

/** The report pop-up is used for a job and for a person; only the matching reasons are shown. */
function setReportMode(mode, name) {
  $('#reportUserId').value = '';
  $('#reportJobId').value = '';
  $('#reportTitle').textContent = mode === 'person' ? `Report ${name || 'this person'}` : 'Report this job';
  $$('#reportReason option[data-for]').forEach(o => { o.hidden = o.disabled = o.dataset.for !== mode; });
  $('#reportReason').value = '';
}

$('#reportForm').addEventListener('submit', async e => {
  e.preventDefault();
  if (!validate(e.target)) return;
  await busy(e.target.querySelector('[type="submit"]'), async () => {
    try {
      const userId = Number($('#reportUserId').value);
      await api('POST', '/reports', { body: {
        ...(userId ? { reported_user_id: userId } : { job_id: Number($('#reportJobId').value) }),
        reason: $('#reportReason').value,
        details: $('#reportDetails').value.trim()
      } });
      resetForm(e.target);
      modal('reportModal').hide();
      toast('Thank you. An admin will review your report.');
    } catch (err) {
      handleError(err);
    }
  });
});

/**
 * AJAX job search. Typing in the search box or changing a filter asks the server for the matching jobs and
 * replaces ONLY the job list: no page reload, and the rest of the screen is left alone. A newer search cancels the
 * older one still on its way, so slow answers can never overwrite fresh ones.
 */
let jobSearch = null;
async function searchJobs() {
  if (currentView !== 'student-jobs') return;
  if (jobSearch) jobSearch.abort();
  const mine = jobSearch = new AbortController();
  const box = $('#jobList');
  box.setAttribute('aria-busy', 'true');
  box.classList.add('is-loading');
  $('#jobSearchSpin').classList.remove('d-none');
  try {
    const list = await api('GET', '/jobs', { query: { ...jobFilters(), limit: JOBS_PAGE }, signal: mine.signal });
    if (mine !== jobSearch) return;
    pages.jobs.items = list.items;
    pages.jobs.total = list.total;
    drawJobList();
  } catch (e) {
    if ((e && e.name === 'AbortError') || mine !== jobSearch || e.handled) return;
    box.innerHTML = `<div class="col-12">${errorBox(errorText(e))}</div>`;
    $('#jobCount').textContent = '';
  } finally {
    if (mine === jobSearch) {
      box.removeAttribute('aria-busy');
      box.classList.remove('is-loading');
      $('#jobSearchSpin').classList.add('d-none');
    }
  }
}
const refreshJobs = debounce(searchJobs);
$('#fSearch').addEventListener('input', refreshJobs);
$('#fCategory').addEventListener('change', refreshJobs);
$('#fSort').addEventListener('change', () => {
  if ($('#fSort').value !== 'nearest' || nearOrigin || !navigator.geolocation) return refreshJobs();
  // Ask the browser once. If the person says no, the saved location in My profile is used instead.
  navigator.geolocation.getCurrentPosition(
    pos => { nearOrigin = { lat: pos.coords.latitude.toFixed(5), lng: pos.coords.longitude.toFixed(5) }; refreshJobs(); },
    () => refreshJobs(),
    { timeout: 8000, maximumAge: 600000 });
});
$('#fProvince').addEventListener('change', refreshJobs);


/* =============================================================
   7. EMPLOYER SCREENS
   ============================================================= */
const applicantCache = {};     // application_id -> applicant row (for the confirm / rating texts)
const isVerified = () => !!session && session.employer && session.employer.verification_status === 'verified';

const VERIFY_BANNERS = {
  pending: '<div class="alert alert-warning"><i class="bi bi-hourglass-split"></i> <strong>Verification pending.</strong> An admin is reviewing your account. You can post jobs once you are approved.</div>',
  rejected: '<div class="alert alert-danger"><i class="bi bi-x-octagon"></i> <strong>Verification was not approved.</strong> Please contact the KitaKita admin.</div>',
  verified: ''
};

renderers['employer-dashboard'] = async function (t) {
  const data = await api('GET', '/employer/dashboard');
  if (t !== renderToken) return;
  session.employer.verification_status = data.verification_status;
  $('#verifyBanner').innerHTML = data.verification_status === 'rejected' && session.employer.verification_note
    ? `<div class="alert alert-danger"><i class="bi bi-x-octagon"></i> <strong>Verification was not approved:</strong> ${esc(session.employer.verification_note)}
        <button type="button" class="link-btn" data-action="go" data-id="profile">Update your business profile</button>.</div>`
    : VERIFY_BANNERS[data.verification_status] || '';

  const s = data.stats;
  $('#empStats').innerHTML =
    statCard('briefcase', s.active_postings, 'Active postings') +
    statCard('people', s.total_applicants, 'Total applicants') +
    statCard('hourglass-split', s.waiting, 'Waiting for you', 'warn') +
    statCard('person-check', s.hired, 'Students hired');

  data.waiting_applicants.forEach(a => { applicantCache[a.application_id] = a; });
  $('#empRecent').innerHTML = data.waiting_applicants.length
    ? data.waiting_applicants.map(applicantRow).join('')
    : emptyState('inbox', 'No applicants waiting right now.');
};

let pjPicker = null;      // job location picker

function syncWorkType() {
  const remote = $('#pjLocationType').value === 'Remote';
  $('#pjAddressWrap').classList.toggle('d-none', remote);
  $('#pjRemoteNote').classList.toggle('d-none', !remote);
  if (!remote && pjPicker) setTimeout(() => pjPicker.refreshMap(), 60);
}
$('#pjLocationType').addEventListener('change', syncWorkType);

renderers['employer-post'] = async function (t) {
  const data = await api('GET', '/auth/me');       // re-check: an admin may have approved the account meanwhile
  if (t !== renderToken) return;
  session = data.user;
  if (!pjPicker) {
    pjPicker = createAddressPicker($('#pjAddress'), 'pjAddr');
    if (session.employer.address) await pjPicker.set(session.employer.address);   // start from the business address
  }
  syncWorkType();
  const status = session.employer.verification_status;
  $('#postJobFields').disabled = status !== 'verified';
  $('#postBlocked').innerHTML = status === 'verified' ? ''
    : `<div class="alert alert-warning"><i class="bi bi-lock"></i> Only verified employers can post jobs. ${
        status === 'rejected' ? 'Your verification was not approved. Please contact the KitaKita admin.' : 'Your account is waiting for admin approval.'}</div>`;
};

// A place for the API's messages (e.g. "Pay must be between ...") on the post-a-job form.
$('#postJobForm [type="submit"]').insertAdjacentHTML('beforebegin', '<div id="postJobError" class="alert alert-danger py-2 mt-3 d-none" role="alert"></div>');

$('#postJobForm').addEventListener('submit', async e => {
  e.preventDefault();
  hideError('postJobError');
  if (!isVerified()) return toast('Only verified employers can post jobs.', 'warning');
  const remote = $('#pjLocationType').value === 'Remote';
  const addressProblem = remote ? '' : pjPicker.check();
  if (!validate(e.target) || addressProblem) return;

  await busy(e.target.querySelector('[type="submit"]'), async () => {
    try {
      await api('POST', '/jobs', { body: {
        title: $('#pjTitle').value.trim(),
        category_id: Number($('#pjCategory').value),
        description: $('#pjDescription').value.trim(),
        pay_amount: Number($('#pjPay').value),
        pay_basis: $('#pjPayType').value,
        work_type: WORK_VALUE[$('#pjLocationType').value],
        requirements: $('#pjRequirements').value.trim(),
        ...(remote ? {} : pjPicker.value()),
        schedule_text: $('#pjSchedule').value.trim(),
        slots: Number($('#pjSlots').value),
        confirm_safe: $('#pjSafe').checked
      } });
      resetForm(e.target);
      if (session.employer.address) await pjPicker.set(session.employer.address);
      syncWorkType();
      toast('Job published! Students can see it now.');
      navigate('employer-jobs');
    } catch (err) {
      if (err.fields && err.fields.address) pjPicker.showError(err.fields.address);
      if (err instanceof ApiError && !err.handled) showError('postJobError', errorText(err));
    }
  });
});

renderers['employer-jobs'] = async function (t) {
  const { items } = await api('GET', '/employer/jobs');
  if (t !== renderToken) return;
  if (!items.length) {
    $('#empJobList').innerHTML = emptyState('briefcase', "You haven't posted any jobs yet.",
      '<button class="btn btn-brand btn-sm" data-action="go" data-id="employer-post">Post your first job</button>');
    return;
  }
  $('#empJobList').innerHTML = `
    <div class="card"><div class="table-responsive"><table class="table align-middle mb-0">
      <thead><tr><th>Job</th><th>Pay</th><th>Slots</th><th>Applicants</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
      <tbody>${items.map(j => {
        const locked = j.job_status === 'removed';
        return `<tr>
          <td><div class="fw-semibold">${esc(j.title)}</div><small class="text-muted">Posted ${fmtDate(j.posted_at)}</small></td>
          <td>${payHtml(j)}</td>
          <td>${j.slots_filled} / ${j.slots}</td>
          <td><button class="btn btn-sm btn-light" data-action="view-applicants" data-id="${j.job_id}">${j.applicant_count} <i class="bi bi-arrow-right-short"></i></button></td>
          <td>${statusBadge(j.job_status)}</td>
          <td class="text-end text-nowrap">
            ${locked ? '<small class="text-muted">Removed by admin</small>' : `
              ${j.job_status === 'filled' ? '' : `<button class="btn btn-sm btn-outline-secondary" data-action="toggle-job" data-id="${j.job_id}" data-status="${j.job_status}">${j.job_status === 'open' ? 'Close' : 'Reopen'}</button>`}
              <button class="btn btn-sm btn-outline-danger" data-action="delete-job" data-id="${j.job_id}" data-title="${esc(j.title)}" aria-label="Delete job"><i class="bi bi-trash"></i></button>`}
          </td>
        </tr>`;
      }).join('')}</tbody>
    </table></div></div>`;
};

async function toggleJob(id, status) {
  if (status === 'open') {
    await api('POST', `/jobs/${id}/close`);
    toast('Job closed. Students can no longer apply.', 'info');
  } else {
    await api('POST', `/jobs/${id}/reopen`);
    toast('Job reopened.');
  }
  return refresh();
}

function deleteJob(id, title) {
  confirmAction(`Delete "${title}"? Students will no longer see it, and anyone still waiting is told they were not selected.`, async () => {
    await api('DELETE', '/jobs/' + id);
    toast('Job deleted.', 'info');
    return refresh();
  });
}

renderers['employer-applicants'] = async function (t) {
  const select = $('#appJobFilter');
  let keep = pendingJobFilter || select.value || 'all';
  pendingJobFilter = null;

  const fetchApplicants = jobId => api('GET', '/employer/applicants', { query: { job_id: jobId === 'all' ? '' : jobId } });
  let [jobs, applicants] = await Promise.all([api('GET', '/employer/jobs'), fetchApplicants(keep)]);
  if (t !== renderToken) return;

  if (keep !== 'all' && !jobs.items.some(j => String(j.job_id) === String(keep))) {   // that job is gone
    keep = 'all';
    applicants = await fetchApplicants('all');
    if (t !== renderToken) return;
  }
  select.innerHTML = '<option value="all">All my jobs</option>' +
    jobs.items.map(j => `<option value="${j.job_id}">${esc(j.title)}</option>`).join('');
  select.value = String(keep);

  applicants.items.forEach(a => { applicantCache[a.application_id] = a; });
  $('#applicantList').innerHTML = applicants.items.length
    ? applicants.items.map(applicantRow).join('')
    : emptyState('people', 'No applicants yet.');
};
$('#appJobFilter').addEventListener('change', () => refresh());

/** One applicant card. What the employer can do depends on the application's status. */
function applicantRow(a) {
  const s = a.student;
  let right;
  if (a.status === 'pending') {
    right = `
      <button class="btn btn-sm btn-brand" data-action="accept" data-id="${a.application_id}"><i class="bi bi-check-lg"></i> Accept</button>
      <button class="btn btn-sm btn-outline-secondary" data-action="reject" data-id="${a.application_id}">Reject</button>`;
  } else if (a.status === 'accepted') {
    right = `${appBadge(a)}
      <button class="btn btn-sm btn-brand" data-action="complete" data-id="${a.application_id}"><i class="bi bi-check2-circle"></i> Mark completed</button>`;
  } else if (a.status === 'completed') {
    right = `${appBadge(a)}
      ${a.can_rate
        ? `<button class="btn btn-sm btn-brand" data-action="rate-student" data-id="${a.application_id}"><i class="bi bi-star"></i> Rate student</button>`
        : a.my_rating ? myRatingHtml(a.my_rating) : ''}`;
  } else {
    right = appBadge(a);
  }
  return `
    <div class="row-card">
      <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
        <div>
          <h2 class="h6 fw-bold mb-1">${avatarHtml(s.avatar_url, s.full_name, 'sm')} ${esc(s.full_name)} ${s.verified ? '<i class="bi bi-patch-check-fill text-brand" title="Verified job seeker"></i>' : ''}</h2>
          <div class="small text-muted">${s.age != null ? s.age + ' yrs old &middot; ' : ''}${esc(s.course)} &middot; ${esc(s.school)}</div>
          ${s.bio ? `<div class="small mt-1 clamp-2">${esc(s.bio)}</div>` : ''}
          <div class="small mt-1"><i class="bi bi-briefcase text-brand"></i> Applied for <strong>${esc(a.job.title)}</strong> &middot; ${fmtDate(a.applied_at)}</div>
          ${s.skills && s.skills.length ? `<div class="small text-muted mt-1">Skills: ${esc(s.skills.join(', '))}</div>` : ''}
          ${s.contact_number ? `<div class="small mt-1"><i class="bi bi-telephone text-brand"></i> ${esc(s.contact_number)}</div>` : ''}
          ${a.status === 'completed' && a.completed_at ? `<div class="small text-muted mt-1">Completed ${fmtDate(a.completed_at)}</div>` : ''}
          ${a.status_reason ? `<div class="small text-muted mt-1"><i class="bi bi-info-circle"></i> ${esc(a.status_reason)}</div>` : ''}
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
          ${['pending', 'accepted', 'completed'].includes(a.status) ? `<button class="btn btn-sm btn-outline-brand" data-action="open-chat" data-id="${a.application_id}"><i class="bi bi-chat-dots"></i> Message</button>` : ''}
          <button class="btn btn-sm btn-outline-secondary" data-action="report-person" data-id="${s.user_id}" data-name="${esc(s.full_name)}" title="Report this person"><i class="bi bi-flag"></i></button>
          <button class="btn btn-sm btn-outline-brand" data-action="view-student" data-id="${s.student_id}"><i class="bi bi-person-vcard"></i> View profile${s.document_count ? ` &amp; ${s.document_count} document${s.document_count > 1 ? 's' : ''}` : ''}</button>
          ${right}
        </div>
      </div>
    </div>`;
}

/* ---------- full profile of a job seeker (employers: their applicants; admins: anyone) ---------- */
const docThumbs = docs => docs.length ? `<div class="doc-grid">${docs.map(d => `
  <button type="button" class="doc-thumb" data-action="view-doc" data-id="${d.document_id}" data-image="${d.is_image ? 1 : 0}" data-label="${esc(d.label)}" title="View ${esc(d.label)}">
    ${d.is_image ? `<img src="${API_BASE}/${d.url}" alt="${esc(d.label)}" loading="lazy">` : '<div class="doc-pdf"><i class="bi bi-file-earmark-pdf"></i></div>'}
    <span>${esc(d.label)} <i class="bi bi-eye small"></i></span>
  </button>`).join('')}</div>` : '<p class="text-muted small mb-0">No documents uploaded.</p>';

const VERIFY_LABEL = { unsubmitted: 'Profile incomplete', pending: 'Under review', verified: 'Verified', rejected: 'Not approved' };
const verifyBadge = status => statusBadge(status === 'unsubmitted' ? 'withdrawn' : status, VERIFY_LABEL[status] || status);

/** For admins: the last 4 characters of the ID number, and a warning when another account uses the same one. */
function idNote(p) {
  if (!session || session.role !== 'admin' || !('id_number_last4' in p)) return '';
  if (!p.id_number_last4) return '<span class="badge bg-warning-subtle text-warning-emphasis">No ID number given</span>';
  return `<span class="badge badge-soft">ID ending ${esc(p.id_number_last4)}</span>`
    + (p.id_duplicates ? ` <span class="badge bg-danger-subtle text-danger-emphasis"><i class="bi bi-exclamation-triangle"></i> Same ID as ${p.id_duplicates} other account${p.id_duplicates > 1 ? 's' : ''}</span>` : '');
}

function studentProfileHtml(p) {
  const stars = p.rating.count ? `<i class="bi bi-star-fill text-warning"></i> ${Number(p.rating.average).toFixed(1)} (${p.rating.count})` : 'No ratings yet';
  return `
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
      ${verifyBadge(p.verification_status)}
      ${p.verification_status === 'rejected' && p.verification_note ? `<small class="text-muted">"${esc(p.verification_note)}"</small>` : ''}
      ${p.verification_status === 'verified' && p.verification_expires_at ? `<small class="text-muted">until ${fmtDate(p.verification_expires_at)}</small>` : ''}
      ${idNote(p)}
    </div>
    <dl class="info-list mb-4">
      <dt>Age</dt><dd>${p.age != null ? p.age + ' years old' : '—'}</dd>
      <dt>School</dt><dd>${esc(p.school)}</dd>
      <dt>Course &amp; year</dt><dd>${esc(p.course)}</dd>
      <dt>Completed jobs</dt><dd>${p.completed_jobs}</dd>
      <dt>Rating</dt><dd>${stars}</dd>
      <dt>Member since</dt><dd>${fmtDate(p.joined_at)}</dd>
      ${p.contact ? `<dt>Email</dt><dd>${esc(p.contact.email)}</dd><dt>Mobile</dt><dd>${esc(p.contact.mobile || '—')}</dd>` : ''}
    </dl>
    ${p.contact ? '' : '<p class="small text-muted"><i class="bi bi-lock"></i> Contact details appear after you accept this applicant.</p>'}
    <h3 class="h6 fw-bold">Background</h3>
    <p class="small">${esc(p.bio || '—').replace(/\n/g, '<br>')}</p>
    <h3 class="h6 fw-bold">Experience</h3>
    <p class="small">${esc(p.experience || '—').replace(/\n/g, '<br>')}</p>
    <h3 class="h6 fw-bold">Skills</h3>
    <p>${p.skills.length ? p.skills.map(k => `<span class="badge badge-soft me-1 mb-1">${esc(k)}</span>`).join('') : '<span class="text-muted small">—</span>'}</p>
    <h3 class="h6 fw-bold mt-3">Availability</h3>
    <p>${typeof availabilityHtml === 'function' ? availabilityHtml(p.availability) : ''}</p>
    <h3 class="h6 fw-bold mt-3">Credentials</h3>
    ${docThumbs(p.documents)}
    ${p.reviews.length ? `<h3 class="h6 fw-bold mt-4">Reviews</h3>${p.reviews.map(r => `
      <div class="border-bottom py-2 small"><i class="bi bi-star-fill text-warning"></i> ${r.score}/5 &middot; <strong>${esc(r.reviewer)}</strong>
        ${r.comment ? `<div class="text-muted">"${esc(r.comment)}"</div>` : ''}</div>`).join('')}` : ''}`;
}

async function openStudentProfile(studentId) {
  const p = await api('GET', '/students/' + studentId);
  $('#personModalTitle').innerHTML = `${avatarHtml(p.avatar_url, p.full_name, 'md')} ${esc(p.full_name)}`;
  $('#personModalBody').innerHTML = studentProfileHtml(p);
  $('#personModalFooter').innerHTML = '<button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>';
  modal('personModal').show();
}

/* ---------- "reject with a reason" dialog ---------- */
let noteCallback = null;
function askNote(title, callback) {
  $('#noteTitle').textContent = title;
  $('#noteText').value = '';
  noteCallback = callback;
  modal('noteModal').show();
}
$('#noteForm').addEventListener('submit', async e => {
  e.preventDefault();
  const callback = noteCallback;
  noteCallback = null;
  modal('noteModal').hide();
  if (callback) { try { await callback($('#noteText').value.trim()); } catch (err) { handleError(err); } }
});


async function decideApplication(id, decision) {
  if (decision === 'reject') {
    return askReason({
      title: 'Reject this applicant', label: 'Note for the job seeker (optional)', button: 'Reject', min: 0,
      help: 'The job seeker will see this note. Keep it short and polite.',
      onSubmit: async text => { await api('POST', `/applications/${id}/reject`, { body: { reason: text } }); toast('Applicant rejected.', 'info'); }
    });
  }
  const data = await api('POST', `/applications/${id}/${decision}`);
  if (decision === 'accept') {
    toast('Student accepted. Pay and schedule are now locked.');
    if (data.job_filled) {
      toast(`All slots filled.${data.others_rejected ? ' Other pending applicants were marked as not selected.' : ''}`, 'info');
    }
  } else {
    toast('Applicant rejected.', 'info');
  }
  return refresh();
}

/** Employer says the accepted student finished the work. After this, both sides can rate each other. */
function completeApplication(id) {
  const a = applicantCache[id];
  const who = a ? a.student.full_name : 'this student';
  const job = a ? a.job.title : 'this job';
  confirmAction(`Mark ${who}'s work on "${job}" as completed? You and the student can then rate each other.`, async () => {
    await api('POST', `/applications/${id}/complete`);
    toast(`Marked as completed. You can now rate ${who}.`);
    return refresh();
  }, { label: 'Mark completed', tone: 'brand', icon: 'check2-circle' });
}


/* =============================================================
   8. RATINGS
   One modal, built here so index.html does not need to change.
   Student -> rates the employer.  Employer -> rates the student.
   Only possible once the employer has marked the work as completed.
   ============================================================= */
let rateTarget = null;      // { applicationId, name, job }
let rateScore = 0;

document.head.insertAdjacentHTML('beforeend', `<style>
  .star-row { display: flex; justify-content: center; gap: 2px; }
  .star-btn { border: 0; background: transparent; font-size: 2.2rem; line-height: 1; padding: 0.1rem 0.25rem; color: #c3d2d6; border-radius: 10px; cursor: pointer; }
  .star-btn:hover, .star-btn.on { color: var(--kk-accent); }
  .star-btn:focus-visible { outline: 2px solid var(--kk-primary); outline-offset: 2px; }
</style>`);

document.body.insertAdjacentHTML('beforeend', `
  <div class="modal fade" id="rateModal" tabindex="-1" aria-labelledby="rateTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <form class="modal-content" id="rateForm" novalidate>
        <div class="modal-header">
          <h2 class="modal-title h5" id="rateTitle">Leave a rating</h2>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <p class="text-muted mb-3" id="rateSubtitle"></p>
          <div class="star-row mb-1" id="starRow" role="radiogroup" aria-label="Rating from 1 to 5 stars">
            ${[1, 2, 3, 4, 5].map(n => `<button type="button" class="star-btn" role="radio" aria-checked="false" aria-label="${n} star${n > 1 ? 's' : ''}" data-star="${n}"><i class="bi bi-star-fill"></i></button>`).join('')}
          </div>
          <div class="text-center fw-semibold mb-3" id="starWord" aria-live="polite">&nbsp;</div>
          <label class="form-label" for="rateComment">Comment <span class="text-muted small">(optional)</span></label>
          <textarea class="form-control" id="rateComment" rows="3" maxlength="500" placeholder="How did it go?"></textarea>
          <div id="rateError" class="alert alert-danger py-2 mt-3 mb-0 d-none" role="alert"></div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-brand">Submit rating</button>
        </div>
      </form>
    </div>
  </div>`);

function setRateScore(n) {
  rateScore = n;
  $$('#starRow .star-btn').forEach(b => {
    const on = Number(b.dataset.star) <= n;
    b.classList.toggle('on', on);
    b.setAttribute('aria-checked', Number(b.dataset.star) === n ? 'true' : 'false');
  });
  $('#starWord').textContent = n ? `${n}/5 - ${RATING_WORDS[n - 1]}` : ' ';
  if (n) hideError('rateError');
}

function openRateModal(applicationId, name, job, who) {
  rateTarget = { applicationId };
  $('#rateTitle').textContent = `Rate ${who === 'employer' ? 'this employer' : 'this student'}`;
  $('#rateSubtitle').textContent = `${name} - ${job}`;
  $('#rateComment').value = '';
  setRateScore(0);
  hideError('rateError');
  modal('rateModal').show();
}

$('#starRow').addEventListener('click', e => {
  const btn = e.target.closest('.star-btn');
  if (btn) setRateScore(Number(btn.dataset.star));
});
$('#starRow').addEventListener('keydown', e => {      // arrow keys move the rating, like a slider
  const step = { ArrowRight: 1, ArrowUp: 1, ArrowLeft: -1, ArrowDown: -1 }[e.key];
  if (!step) return;
  e.preventDefault();
  const next = Math.min(5, Math.max(1, (rateScore || (step > 0 ? 0 : 6)) + step));
  setRateScore(next);
  $(`#starRow [data-star="${next}"]`).focus();
});

$('#rateForm').addEventListener('submit', async e => {
  e.preventDefault();
  if (!rateTarget) return;
  if (!rateScore) return showError('rateError', 'Please choose a rating from 1 to 5 stars.');

  await busy(e.target.querySelector('[type="submit"]'), async () => {
    try {
      await api('POST', `/applications/${rateTarget.applicationId}/rating`, {
        body: { score: rateScore, comment: $('#rateComment').value.trim() }
      });
      modal('rateModal').hide();
      toast('Thank you! Your rating was saved.');
      refresh();
    } catch (err) {
      if (!(err instanceof ApiError) || !err.handled) showError('rateError', errorText(err));
      if (err instanceof ApiError && err.status === 409) refresh();       // e.g. already rated: update the page
    }
  });
});


/* =============================================================
   9. ADMIN SCREENS
   ============================================================= */
renderers['admin-dashboard'] = async function (t) {
  const [stats, pendingEmp, pendingStu, reports] = await Promise.all([
    api('GET', '/admin/stats'),
    api('GET', '/admin/employers', { query: { status: 'pending' } }),
    api('GET', '/admin/students', { query: { status: 'pending' } }),
    api('GET', '/admin/reports', { query: { status: 'open' } })
  ]);
  if (t !== renderToken) return;
  setAdminBadges(stats);

  const col = 'col-6 col-lg-4 col-xl-2';
  $('#adminStats').innerHTML =
    statCard('mortarboard', stats.students, 'Job seekers', '', col) +
    statCard('shop', stats.employers, 'Employers', '', col) +
    statCard('briefcase', stats.open_jobs, 'Open jobs', '', col) +
    statCard('card-checklist', stats.applications, 'Applications', '', col) +
    statCard('patch-check', stats.awaiting_verification, 'To verify', 'warn', col) +
    statCard('flag', stats.open_reports, 'Open reports', 'danger', col);

  const pend = [
    ...pendingStu.items.map(p => ({ name: p.full_name, sub: 'Job seeker &middot; ' + esc(p.school) })),
    ...pendingEmp.items.map(u => ({ name: u.employer_name, sub: 'Employer &middot; ' + esc(u.email) }))
  ].slice(0, 4);
  $('#adminPendingPreview').innerHTML = pend.length
    ? pend.map(u => `<div class="d-flex justify-content-between align-items-center py-2 border-bottom">
        <div><div class="fw-semibold">${esc(u.name)}</div><small class="text-muted">${u.sub}</small></div>
        <button class="btn btn-sm btn-outline-brand" data-action="go" data-id="admin-verifications">Review</button></div>`).join('')
    : '<p class="text-muted mb-0">Nothing to review.</p>';

  const reps = reports.items.slice(0, 3);
  $('#adminReportPreview').innerHTML = reps.length
    ? reps.map(r => `<div class="d-flex justify-content-between align-items-center py-2 border-bottom">
        <div><div class="fw-semibold">${esc(r.target_label)}</div><small class="text-muted">${esc(r.reason)}</small></div>
        <button class="btn btn-sm btn-outline-brand" data-action="go" data-id="admin-reports">Open</button></div>`).join('')
    : '<p class="text-muted mb-0">No open reports.</p>';
};

function employerDetailsHtml(u) {
  const a = u.address;
  return `
    <dl class="info-list mb-3">
      <dt>Type</dt><dd>${esc(EMPLOYER_TYPE_LABEL[u.employer_type] || u.employer_type)}</dd>
      <dt>Contact person</dt><dd>${esc(u.contact_person || '—')}</dd>
      ${'id_number_last4' in u ? `<dt>ID number</dt><dd>${idNote(u)}</dd>` : ''}
      <dt>Email</dt><dd>${esc(u.email)}</dd>
      <dt>Contact number</dt><dd>${esc(u.contact_number || '—')}</dd>
      <dt>Address</dt><dd>${a ? esc(a.text) + (a.latitude != null ? ` &middot; <a class="link-brand" target="_blank" rel="noopener" href="${directionsUrl(a.latitude, a.longitude)}">Get directions<span class="visually-hidden"> (opens in a new tab)</span></a>` : '') : '—'}</dd>
      <dt>Joined</dt><dd>${fmtDate(u.joined_at)}</dd>
    </dl>
    <p class="small mb-3">${esc(u.bio || '')}</p>
    ${docThumbs(u.documents)}`;
}

renderers['admin-verifications'] = async function (t) {
  const [students, employers] = await Promise.all([
    api('GET', '/admin/students', { query: { status: 'pending' } }),
    api('GET', '/admin/employers', { query: { status: 'pending' } })
  ]);
  if (t !== renderToken) return;
  $('#verifyStudentCount').textContent = students.items.length || '';
  $('#verifyEmployerCount').textContent = employers.items.length || '';

  $('#verifyStudentList').innerHTML = students.items.length ? students.items.map(p => `
    <div class="row-card">
      <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
        <div>
          <h3 class="h6 fw-bold mb-1">${esc(p.full_name)}</h3>
          <div class="small text-muted">${p.age != null ? p.age + ' yrs old &middot; ' : ''}${esc(p.course)} &middot; ${esc(p.school)}</div>
        </div>
        <div class="d-flex flex-wrap gap-2">
          <button class="btn btn-sm btn-light" data-action="view-student" data-id="${p.student_id}">Full profile</button>
          <button class="btn btn-sm btn-brand" data-action="approve-student" data-id="${p.student_id}"><i class="bi bi-check-lg"></i> Approve</button>
          <button class="btn btn-sm btn-outline-danger" data-action="reject-student" data-id="${p.student_id}" data-name="${esc(p.full_name)}">Reject</button>
        </div>
      </div>
      ${docThumbs(p.documents)}
    </div>`).join('') : emptyState('patch-check', 'No job seekers are waiting for verification.');

  $('#verifyList').innerHTML = employers.items.length ? employers.items.map(u => `
    <div class="row-card">
      <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-2">
        <h3 class="h6 fw-bold mb-1">${esc(u.employer_name)}</h3>
        <div class="d-flex gap-2">
          <button class="btn btn-sm btn-brand" data-action="approve-employer" data-id="${u.employer_id}"><i class="bi bi-check-lg"></i> Approve</button>
          <button class="btn btn-sm btn-outline-danger" data-action="reject-employer" data-id="${u.employer_id}" data-name="${esc(u.employer_name)}">Reject</button>
        </div>
      </div>
      ${employerDetailsHtml(u)}
    </div>`).join('') : emptyState('patch-check', 'No employers are waiting for verification.');
};

async function setStudentVerification(studentId, decision, note) {
  await api('POST', `/admin/students/${studentId}/${decision}`, { body: note ? { note } : {} });
  toast(decision === 'approve' ? 'Job seeker verified. They can now apply for jobs.' : 'Verification rejected. The job seeker was notified.',
    decision === 'approve' ? 'success' : 'info');
  if ($('#personModal').classList.contains('show')) modal('personModal').hide();
  return refresh();
}

/* ---------- one user, everything (admin) ---------- */
async function openUserDetail(userId) {
  const d = await api('GET', '/admin/users/' + userId);
  const u = d.user;
  const sec = d.security;
  $('#personModalTitle').innerHTML = `${avatarHtml(u.avatar_url, u.display_name, 'md')} ${esc(u.display_name)} <span class="badge badge-soft ms-1">${esc(ROLE_LABEL[u.role])}</span>`;
  const account = `
    <div class="row-card mb-3">
      <dl class="info-list mb-0">
        <dt>Email</dt><dd>${esc(u.email)}</dd>
        <dt>Mobile</dt><dd>${esc(sec.mobile || '—')} ${sec.mobile_verified ? statusBadge('verified', 'SMS verified') : statusBadge('pending', 'Not verified')}</dd>
        <dt>Account</dt><dd>${statusBadge(u.account_status)} ${sec.locked ? statusBadge('rejected', 'Locked (wrong passwords)') : ''}</dd>
        <dt>Profile</dt><dd>${u.profile_complete ? statusBadge('completed', 'Complete') : esc('Missing: ' + u.profile_missing.join(', '))}</dd>
        ${d.activity ? Object.entries(d.activity).map(([k, v]) => `<dt>${esc(cap(k.replace('_', ' ')))}</dt><dd>${v}</dd>`).join('') : ''}
      </dl>
    </div>`;
  $('#personModalBody').innerHTML = account + (d.student ? studentProfileHtml(d.student)
    : d.employer ? `<div class="mb-2">${verifyBadge(d.employer.profile_complete ? d.employer.verification_status : 'unsubmitted')}</div>${employerDetailsHtml(d.employer)}` : '');

  const verify = d.student ? d.student.verification_status : d.employer ? d.employer.verification_status : null;
  const canVerify = u.profile_complete && verify && verify !== 'verified';
  const canReject = u.profile_complete && verify && verify !== 'rejected';
  const vid = d.student ? d.student.student_id : d.employer ? d.employer.employer_id : null;
  const kind = d.student ? 'student' : 'employer';
  $('#personModalFooter').innerHTML = `
    ${sec.locked ? `<button class="btn btn-outline-secondary" data-action="unlock-user" data-id="${u.user_id}"><i class="bi bi-unlock"></i> Unlock</button>` : ''}
    ${u.role !== 'admin' ? (u.account_status === 'active'
      ? `<button class="btn btn-outline-danger" data-action="suspend-user" data-id="${u.user_id}" data-name="${esc(u.display_name)}">Suspend</button>`
      : `<button class="btn btn-outline-brand" data-action="reactivate-user" data-id="${u.user_id}">Reactivate</button>`) : ''}
    ${canReject ? `<button class="btn btn-outline-danger" data-action="reject-${kind}" data-id="${vid}" data-name="${esc(u.display_name)}">Reject verification</button>` : ''}
    ${canVerify ? `<button class="btn btn-brand" data-action="approve-${kind}" data-id="${vid}"><i class="bi bi-check-lg"></i> Verify</button>` : ''}
    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>`;
  modal('personModal').show();
}

renderers['admin-applications'] = async function (t) {
  const list = await api('GET', '/admin/applications', { query: { status: $('#aaStatus').value, limit: 200 } });
  if (t !== renderToken) return;
  $('#adminAppTable').innerHTML = list.items.length ? list.items.map(a => `
    <tr>
      <td><button class="clickable-name" data-action="view-student" data-id="${a.student.student_id}">${esc(a.student.full_name)}</button></td>
      <td><button class="clickable-name" data-action="open-job" data-id="${a.job.job_id}">${esc(a.job.title)}</button></td>
      <td><button class="clickable-name" data-action="view-user" data-id="${a.employer.user_id}">${esc(a.employer.name)}</button></td>
      <td class="text-muted small">${fmtDate(a.applied_at)}</td>
      <td>${appBadge(a)}</td>
    </tr>`).join('') + (list.total > list.items.length ? `<tr><td colspan="5" class="text-center small text-muted">Showing the latest ${list.items.length} of ${list.total}.</td></tr>` : '')
    : '<tr><td colspan="5" class="text-center text-muted py-4">No applications.</td></tr>';
};
$('#aaStatus').addEventListener('change', () => refresh());

renderers['admin-reports'] = async function (t) {
  const { items } = await api('GET', '/admin/reports', { query: { status: 'open' } });
  if (t !== renderToken) return;
  $('#reportList').innerHTML = items.length ? items.map(r => {
    const jobLive = r.job && !['deleted', 'removed'].includes(r.job.job_status);
    const canSuspend = r.reported_user.account_status === 'active' && r.reported_user.role !== 'admin';
    const who = r.reported_user.role === 'employer' ? 'employer' : 'user';
    return `
      <div class="row-card">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
          <div>
            <h2 class="h6 fw-bold mb-1">${esc(r.target_label)}</h2>
            <span class="badge bg-danger-subtle text-danger-emphasis">${esc(r.reason)}</span>
            ${r.reported_user.account_status === 'suspended' ? '<span class="badge bg-secondary-subtle text-secondary-emphasis ms-1">Already suspended</span>' : ''}
            ${r.details ? `<p class="small mt-2 mb-1">"${esc(r.details)}"</p>` : ''}
            <div class="small text-muted mt-1">Reported by ${esc(r.reporter.name)} on ${fmtDate(r.reported_at)}</div>
          </div>
          <div class="d-flex flex-wrap gap-2">
            <button class="btn btn-sm btn-outline-secondary" data-action="dismiss-report" data-id="${r.report_id}">Dismiss</button>
            ${jobLive ? `<button class="btn btn-sm btn-outline-danger" data-action="report-remove-job" data-id="${r.report_id}" data-title="${esc(r.job.title)}">Remove job</button>` : ''}
            ${r.reported_user.role !== 'admin' && r.reported_user.account_status === 'active' ? `<button class="btn btn-sm btn-outline-secondary" data-action="report-strike" data-id="${r.report_id}" data-name="${esc(r.reported_user.name)}">Warn / strike</button>` : ''}
            ${canSuspend ? `<button class="btn btn-sm btn-danger" data-action="report-suspend" data-id="${r.report_id}" data-name="${esc(r.reported_user.name)}">Suspend ${who}</button>` : ''}
          </div>
        </div>
      </div>`;
  }).join('') : emptyState('flag', 'No open reports. Nice!');
};

renderers['admin-users'] = async function (t) {
  const list = await api('GET', '/admin/users', { query: {
    q: $('#uSearch').value.trim(), role: $('#uRole').value === 'all' ? '' : $('#uRole').value,
    limit: refreshLimit(pages.users, LIST_PAGE, 200)
  } });
  if (t !== renderToken) return;
  pages.users.items = list.items;
  pages.users.total = list.total;
  drawUserTable();
};

function drawUserTable() {
  const { items, total } = pages.users;
  $('#userTable').innerHTML = (items.length ? items.map(u => `
    <tr>
      <td>${avatarHtml(u.avatar_url, u.display_name, 'sm')} <button class="clickable-name" data-action="view-user" data-id="${u.user_id}">${esc(u.display_name)}</button>
        <div class="small">${verifyBadge(u.verification_status || 'unsubmitted')}</div></td>
      <td>${esc(ROLE_LABEL[u.role] || u.role)}</td>
      <td class="text-muted">${esc(u.email)}</td>
      <td>${statusBadge(u.account_status)} ${u.locked ? statusBadge('rejected', 'Locked') : ''}</td>
      <td class="text-end text-nowrap">
        <button class="btn btn-sm btn-light" data-action="view-user" data-id="${u.user_id}">View</button>
        ${u.locked ? `<button class="btn btn-sm btn-outline-secondary" data-action="unlock-user" data-id="${u.user_id}">Unlock</button>` : ''}
        ${u.role !== 'admin' ? `<button class="btn btn-sm btn-outline-secondary" data-action="strike-user" data-id="${u.user_id}" data-name="${esc(u.display_name)}">Warn / strike</button>` : ''}
        ${u.account_status === 'active'
          ? `<button class="btn btn-sm btn-outline-danger" data-action="suspend-user" data-id="${u.user_id}" data-name="${esc(u.display_name)}">Suspend</button>`
          : `<button class="btn btn-sm btn-outline-brand" data-action="reactivate-user" data-id="${u.user_id}">Reactivate</button>`}
      </td>
    </tr>`).join('')
    : '<tr><td colspan="5" class="text-center text-muted py-4">No users found.</td></tr>')
    + (items.length < total ? `<tr><td colspan="5" class="text-center">${loadMoreBtn('more-users', items.length, total)}</td></tr>` : '');
}

async function loadMoreUsers() {
  const more = await api('GET', '/admin/users', { query: {
    q: $('#uSearch').value.trim(), role: $('#uRole').value === 'all' ? '' : $('#uRole').value,
    limit: LIST_PAGE, offset: pages.users.items.length
  } });
  pages.users.items = pages.users.items.concat(more.items);
  pages.users.total = more.total;
  drawUserTable();
}

const refreshUsers = debounce(() => { if (currentView === 'admin-users') { pages.users.items = []; refresh(); } });
$('#uSearch').addEventListener('input', refreshUsers);
$('#uRole').addEventListener('change', refreshUsers);

renderers['admin-jobs'] = async function (t) {
  const list = await api('GET', '/admin/jobs', { query: { limit: refreshLimit(pages.adminJobs, LIST_PAGE, 200) } });
  if (t !== renderToken) return;
  pages.adminJobs.items = list.items;
  pages.adminJobs.total = list.total;
  drawAdminJobTable();
};

function drawAdminJobTable() {
  const { items, total } = pages.adminJobs;
  $('#adminJobTable').innerHTML = (items.length ? items.map(j => `
      <tr>
        <td><button class="clickable-name" data-action="open-job" data-id="${j.job_id}">${esc(j.title)}</button><div><small class="text-muted">${peso(j.pay_amount)}${PAY_LABEL[j.pay_basis]} &middot; ${esc(j.category_name)} &middot; ${esc(j.address ? j.address.city : j.location_text)}</small></div></td>
        <td>${esc(j.employer.employer_name)}</td>
        <td>${j.work_type === 'off_site' ? '<span class="badge bg-warning-subtle text-warning-emphasis">Off-site</span>' : esc(WORK_LABEL[j.work_type])}</td>
        <td>${statusBadge(j.job_status)}</td>
        <td class="text-end">
          ${j.job_status === 'removed'
            ? `<button class="btn btn-sm btn-outline-brand" data-action="restore-job" data-id="${j.job_id}">Restore</button>`
            : `<button class="btn btn-sm btn-outline-danger" data-action="remove-job" data-id="${j.job_id}" data-title="${esc(j.title)}">Remove</button>`}
        </td>
      </tr>`).join('')
    : '<tr><td colspan="5" class="text-center text-muted py-4">No job posts.</td></tr>')
    + (items.length < total ? `<tr><td colspan="5" class="text-center">${loadMoreBtn('more-admin-jobs', items.length, total)}</td></tr>` : '');
}

async function loadMoreAdminJobs() {
  const more = await api('GET', '/admin/jobs', { query: { limit: LIST_PAGE, offset: pages.adminJobs.items.length } });
  pages.adminJobs.items = pages.adminJobs.items.concat(more.items);
  pages.adminJobs.total = more.total;
  drawAdminJobTable();
}

async function setEmployerVerification(employerId, decision, note) {
  await api('POST', `/admin/employers/${employerId}/${decision}`, { body: note ? { note } : {} });
  if ($('#personModal').classList.contains('show')) modal('personModal').hide();
  toast(decision === 'approve' ? 'Employer approved. They can now post jobs.' : 'Employer verification rejected.',
    decision === 'approve' ? 'success' : 'info');
  return refresh();
}

function suspendUser(id, name) {
  if ($('#personModal').classList.contains('show')) modal('personModal').hide();
  askReason({
    title: `Suspend ${name}`, button: 'Suspend',
    help: 'They can still log in, but only to read this reason and appeal within 7 days. Their waiting applications are closed.',
    onSubmit: async text => { await api('POST', `/admin/users/${id}/suspend`, { body: { reason: text } }); toast(`${name} was suspended.`, 'info'); }
  });
}

function removeJob(id, title) {
  confirmAction(`Remove "${title}"? Students will no longer see it.`, async () => {
    await api('POST', `/admin/jobs/${id}/remove`);
    toast('Job removed.', 'info');
    return refresh();
  });
}

async function restoreJob(id) {
  await api('POST', `/admin/jobs/${id}/restore`);
  toast('Job restored.');
  return refresh();
}

function reportRemoveJob(id, title) {
  confirmAction(`Remove "${title}" and resolve this report?`, async () => {
    await api('POST', `/admin/reports/${id}/remove-job`);
    toast('Job removed and report resolved.', 'info');
    return refresh();
  });
}

function reportSuspend(id, name) {
  confirmAction(`Suspend ${name} and resolve this report?`, async () => {
    await api('POST', `/admin/reports/${id}/suspend-user`);
    toast(`${name} was suspended.`, 'info');
    return refresh();
  });
}


/* =============================================================
   10. CLICK HANDLING + STARTUP
   Every button/link with data-action="..." ends up here.
   data-id carries the id of the thing being clicked.
   A handler may return a promise: the button is locked until it
   finishes, and any error is shown as a toast.
   ============================================================= */
const actions = {
  // navigation
  'go':           id => navigate(id),
  'go-screen':    id => showScreen(id),
  'go-login':     id => { setLoginRole(id); showScreen('login'); },
  'go-register':  () => { setRegRole(loginRole); showScreen('register'); },
  'go-forgot':    () => openForgot(),
  'scroll-to':    id => {
    const el = $('#' + id);
    if (!el) return;
    el.scrollIntoView({ behavior: reduceMotion() ? 'auto' : 'smooth', block: 'start' });
    const heading = el.querySelector('h1, h2');
    if (heading) { heading.setAttribute('tabindex', '-1'); heading.focus({ preventScroll: true }); }
  },
  'open-notification': id => {
    bootstrap.Dropdown.getOrCreateInstance($('#bellBtn')).hide();
    if (id && (VIEW_TARGETS[id] || renderers[id])) return navigate(id);
  },
  'otp-show-change': () => {
    $('#otpChangeForm').classList.remove('d-none');
    hideError('otpChangeError');
    $('#otpNewMobile').focus();
  },
  'otp-hide-change': () => $('#otpChangeForm').classList.add('d-none'),
  'otp-cancel':   async () => {
    try { await api('POST', '/auth/logout'); } catch (e) { /* leaving anyway */ }
    stopOtp();
    showScreen('login');
  },
  'logout':       () => logout(),
  'retry':        () => refresh(),
  'view-doc':     (id, el) => openDocViewer(id, el.dataset.image === '1', el.dataset.label),
  'close-doc':    () => closeDocViewer(),
  'toggle-pass':  (id, el) => {
    const input = $('#' + id);
    input.type = input.type === 'password' ? 'text' : 'password';
    el.querySelector('i').className = input.type === 'password' ? 'bi bi-eye' : 'bi bi-eye-slash';
    el.setAttribute('aria-pressed', input.type === 'text' ? 'true' : 'false');
  },

  // student
  'open-job':     id => {
    if ($('#personModal').classList.contains('show')) modal('personModal').hide();
    return openJobModal(id);
  },
  'apply':        id => applyToJob(id),
  'more-jobs':    () => loadMoreJobs(),
  'load-route':   id => loadRoute(Number(id)),
  'checkin':      id => confirmAction('Check in to this shift?', async () => {
    await api('POST', `/applications/${id}/checkin`);
    toast('Checked in! Your employer has been notified.', 'success');
    return refresh();
  }),
  'checkout':     id => confirmAction('Check out of this shift? This will mark the job as completed.', async () => {
    await api('POST', `/applications/${id}/checkout`);
    toast('Checked out! You can now rate your employer.', 'success');
    return refresh();
  }),
  'withdraw':     id => confirmAction('Withdraw this application?', async () => {
    await api('POST', `/applications/${id}/withdraw`);
    toast('Application withdrawn.', 'info');
    return refresh();
  }),
  'report-job':   id => {
    setReportMode('job');
    $('#reportJobId').value = id;
    // close the job modal first, then open the report modal (Bootstrap can't stack modals well)
    $('#jobModal').addEventListener('hidden.bs.modal', () => modal('reportModal').show(), { once: true });
    modal('jobModal').hide();
  },
  'rate-employer': id => {
    const a = appCache[id];
    if (a) openRateModal(id, a.job.employer.employer_name, a.job.title, 'employer');
  },

  // employer
  'accept':          id => decideApplication(id, 'accept'),
  'reject':          id => decideApplication(id, 'reject'),
  'complete':        id => completeApplication(id),
  'rate-student':    id => {
    const a = applicantCache[id];
    if (a) openRateModal(id, a.student.full_name, a.job.title, 'student');
  },
  'toggle-job':      (id, el) => toggleJob(id, el.dataset.status),
  'delete-job':      (id, el) => deleteJob(id, el.dataset.title),
  'view-applicants': id => { pendingJobFilter = id; return navigate('employer-applicants'); },
  'view-student':    id => openStudentProfile(id),
  'use-business-address': async () => {
    if (!session.employer.address) return toast('Add your business address in Business profile first.', 'warning');
    await pjPicker.set(session.employer.address);
    pjPicker.refreshMap();
  },

  // admin
  'approve-employer':  id => setEmployerVerification(id, 'approve'),
  'reject-employer':   (id, el) => askNote(`Reject ${el.dataset.name || 'this employer'}?`, note => setEmployerVerification(id, 'reject', note)),
  'approve-student':   id => setStudentVerification(id, 'approve'),
  'reject-student':    (id, el) => askNote(`Reject ${el.dataset.name || 'this job seeker'}?`, note => setStudentVerification(id, 'reject', note)),
  'view-user':         id => openUserDetail(id),
  'unlock-user':       async id => {
    await api('POST', `/admin/users/${id}/unlock`);
    toast('Account unlocked. The user can log in again.');
    if ($('#personModal').classList.contains('show')) modal('personModal').hide();
    return refresh();
  },
  'dismiss-report':    async id => { await api('POST', `/admin/reports/${id}/dismiss`); toast('Report dismissed.', 'info'); return refresh(); },
  'report-remove-job': (id, el) => reportRemoveJob(id, el.dataset.title),
  'report-suspend':    (id, el) => reportSuspend(id, el.dataset.name),
  'suspend-user':      (id, el) => suspendUser(id, el.dataset.name),
  'reactivate-user':   async id => {
    await api('POST', `/admin/users/${id}/reactivate`);
    toast('Account reactivated.');
    if ($('#personModal').classList.contains('show')) modal('personModal').hide();
    return refresh();
  },
  'remove-job':        (id, el) => removeJob(id, el.dataset.title),
  'restore-job':       id => restoreJob(id),
  'more-users':        () => loadMoreUsers(),
  'more-admin-jobs':   () => loadMoreAdminJobs()
};

/* ---------- document viewer: shows an uploaded file inside the app, with a Back button ---------- */
let docViewerReturn = null;     // the button that opened the viewer (focus goes back there)
let docViewerInert = [];        // page parts made inert while the viewer is open
function openDocViewer(id, isImage, label) {
  const url = `${API_BASE}/documents/${Number(id)}`;     // the server still checks who may see it
  const body = $('#docViewerBody');
  body.replaceChildren();
  const view = document.createElement(isImage ? 'img' : 'iframe');
  view.src = url;
  if (isImage) view.alt = label || 'Document'; else view.title = label || 'Document';
  body.appendChild(view);
  $('#docViewerTitle').textContent = label || 'Document';
  docViewerReturn = document.activeElement;
  $('#docViewer').classList.remove('d-none');
  document.body.classList.add('doc-viewer-open');
  // keyboard focus stays inside the viewer: everything behind it is made inert
  docViewerInert = [...document.body.children].filter(el => el.id !== 'docViewer' && el.id !== 'toastArea' && el.tagName !== 'SCRIPT' && !el.inert);
  docViewerInert.forEach(el => { el.inert = true; });
  $('#docViewer [data-action="close-doc"]').focus();
}
function closeDocViewer() {
  $('#docViewer').classList.add('d-none');
  $('#docViewerBody').replaceChildren();
  document.body.classList.remove('doc-viewer-open');
  docViewerInert.forEach(el => { el.inert = false; });
  docViewerInert = [];
  if (docViewerReturn && document.contains(docViewerReturn)) docViewerReturn.focus();
  docViewerReturn = null;
}
// Skip link: jumps past the menus to the heading of the screen or page that is showing.
$('#skipLink').addEventListener('click', e => {
  e.preventDefault();
  const main = $('#appMain').hidden ? $('#publicMain') : $('#appMain');
  const page = [...main.querySelectorAll('.screen, .view')].find(el => !el.classList.contains('d-none')) || main;
  const target = page.querySelector('h1') || main;
  target.setAttribute('tabindex', '-1');
  target.focus();
});

// Esc closes the viewer first (before any pop-up that is open behind it).
document.addEventListener('keydown', e => {
  if (e.key === 'Escape' && !$('#docViewer').classList.contains('d-none')) {
    e.stopPropagation(); e.preventDefault(); closeDocViewer();
  }
}, true);

document.addEventListener('click', async e => {
  const el = e.target.closest('[data-action]');
  if (!el) return;
  e.preventDefault();
  const handler = actions[el.dataset.action];
  if (!handler || el.dataset.busy) return;

  el.dataset.busy = '1';
  if (el.tagName === 'BUTTON') el.disabled = true;
  try {
    await handler(el.dataset.id, el);
  } catch (err) {
    handleError(err);
  } finally {
    delete el.dataset.busy;
    if (el.tagName === 'BUTTON') el.disabled = false;
  }
});

$('#confirmYes').addEventListener('click', async () => {
  modal('confirmModal').hide();
  const callback = confirmCallback;
  confirmCallback = null;
  if (!callback) return;
  try { await callback(); } catch (err) { handleError(err); }
});

// startup: if the browser still has a valid login cookie, go straight back into the app
(async function boot() {
  setLoginRole('student');
  setRegRole('student');
  showScreen('welcome');
  $('#publicArea').classList.add('d-none');            // no flash of the welcome page while we check the login

  const splash = document.createElement('div');
  splash.className = 'd-flex justify-content-center align-items-center';
  splash.style.minHeight = '100vh';
  splash.innerHTML = '<div class="spinner-border text-secondary" role="status"><span class="visually-hidden">Loading...</span></div>';
  document.body.prepend(splash);

  try {
    const data = await api('GET', '/auth/me');
    await startSession(data.user);
  } catch (e) {
    // 401 just means "not logged in". Maybe this browser is half-way through SMS verification?
    const waitingForOtp = e instanceof ApiError && e.status === 401 && await openOtpFromServer();
    setArea('public');
    if (!waitingForOtp && !(e instanceof ApiError && (e.status === 401 || e.handled))) handleError(e);
  } finally {
    splash.remove();
  }
})();