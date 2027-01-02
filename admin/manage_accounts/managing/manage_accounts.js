/* =====================================================================
   Manage Students (accounts + violations + payment in one page)
   PHP files used (all in the same folder as this page):
   - unvalidated_accounts.php, validated_accounts.php   (table rows)
   - validate_account.php, update_account.php, delete_account.php, reject_account.php
   - get_rooms.php, get_unvalidated_personnel.php, validate_personnel.php, reject_personnel.php
   - violation/get_violation.php, violation/add_violation.php
   - proof_of_payment/get_payments.php, proof_of_payment/get_proof_image.php,
     proof_of_payment/set_payment_recorded.php
   Open this page through your server (http://localhost/...).
   ===================================================================== */

var pending = [];      // students waiting for approval
var students = [];     // validated dormers
var violations = [];   // rows from get_violations.php
var payments = [];     // rows from get_payments.php
var rooms = [];        // rows from get_rooms.php
var personnel = [];    // rows from get_unvalidated_personnel.php
var filter = 'all';        // table filter chip
var activeTab = 'account'; // tab shown in the detail panel
var detailId = null;       // dormer shown in the detail panel
var selectedId = null;     // dormer chosen for the enroll dialog


/* ---------- Helpers ---------- */
function $(id) { return document.getElementById(id); }

function esc(s) {
  return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
    return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
  });
}
function indexOfId(list, id) { return list.findIndex(function (x) { return String(x.id) === String(id); }); }
function findById(list, id) { return list[indexOfId(list, id)]; }

function fullName(s) {
  if (s.full_name) return s.full_name;
  var mid = s.middle_name ? s.middle_name.trim().charAt(0).toUpperCase() + '.' : '';
  return [s.first_name, mid, s.last_name].filter(Boolean).join(' ');
}

function parseRoom(room) {
  var m = /^\s*(\d+)\s*-\s*(\d+)\s*$/.exec(room || '');
  if (m) return { floor: m[1], room: m[2], label: 'Floor ' + m[1] + ' \u00b7 Room ' + m[2] };
  var parts = (room || '').split(' - ');
  return { floor: parts[0] || 'Not available', room: parts.slice(1).join(' - ') || 'Not available', label: room || '' };
}

function detail(label, value) { return value ? '<dt>' + label + '</dt><dd>' + esc(value) + '</dd>' : ''; }

function fmtDateTime(str) {
  var d = new Date(String(str).replace(' ', 'T'));
  return isNaN(d) ? esc(str) : d.toLocaleString('en-US', { month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit' });
}

/* ---------- Violation and payment helpers ---------- */
function recsOf(s) { return violations.filter(function (v) { return String(v.student_id) === String(s.id); }); }
function offenseRows(s) { return recsOf(s).filter(function (x) { return x.offenses && x.offenses.trim() !== ''; }); }
function totalAbsent(s) {
  return recsOf(s).reduce(function (n, x) { return n + (parseInt(x.absent, 10) || 0); }, 0);
}
function latestPayment(s) {            // get_payments.php sorts newest first
  var list = payments.filter(function (p) { return String(p.student_id) === String(s.id); });
  return list.length ? list[0] : null;
}
function isRecorded(p) { return !!p && p.status === 'Verified'; }


/* ---------- Loading data from PHP ---------- */
function getText(url) {
  return fetch(url).then(function (r) {
    if (!r.ok) throw new Error('Failed to load ' + url);
    return r.text();
  });
}
// The new endpoints return JSON. If one fails, the page still works with an empty list.
function getJson(url) {
  return fetch(url).then(function (r) {
    if (!r.ok) throw new Error('Failed to load ' + url);
    return r.json();
  }).catch(function (err) { console.error(err); return []; });
}

function rowsFrom(html) {
  var doc = new DOMParser().parseFromString('<table><tbody>' + html + '</tbody></table>', 'text/html');
  var rows = Array.prototype.slice.call(doc.querySelectorAll('tr'));
  rows.forEach(function (tr) {
    if (/Database Error/i.test(tr.textContent)) throw new Error(tr.textContent.trim());
  });
  return rows;
}

function parsePending(html) {
  var list = [];
  rowsFrom(html).forEach(function (tr) {
    var b = tr.querySelector('.viewUnvalidatedBtn');
    if (!b) return;
    list.push({
      id: b.dataset.studentId,
      full_name: b.dataset.name,
      email: b.dataset.email,
      age: b.dataset.age || tr.cells[2].textContent.trim(),
      gender: b.dataset.gender || tr.cells[3].textContent.trim(),
      year_level: b.dataset.yearLevel || ''
    });
  });
  return list;
}

function parseValidated(html) {
  var list = [];
  rowsFrom(html).forEach(function (tr) {
    var b = tr.querySelector('.viewValidatedBtn');
    if (!b) return;
    var d = b.dataset;
    list.push({
      id: d.id, first_name: d.firstname, middle_name: d.middlename, last_name: d.lastname,
      age: d.age, gender: d.gender, year_level: d.yearLevel || '', email: d.email,
      address: d.address, room: d.room, room_id: d.roomId || ''
    });
  });
  return list;
}

function loadAccounts() {
  return Promise.all([
    getText('unvalidated_accounts.php'), getText('validated_accounts.php'),
    getJson('violation/get_violation.php'), getJson('proof_of_payment/get_payments.php'),
    getJson('get_rooms.php'), getJson('get_unvalidated_personnel.php')
  ]).then(function (r) {
    pending = parsePending(r[0]);
    students = parseValidated(r[1]);
    violations = r[2];
    payments = r[3];
    rooms = (r[4] && r[4].rooms) || [];
    personnel = (r[5] && r[5].personnel) || [];
    renderAll();
    renderPersonnel();
  }).catch(function (err) {
    console.error(err);
    $('validatedTable').innerHTML = '<tr><td class="empty" colspan="3">Unable to load accounts. ' + esc(err.message) + '</td></tr>';
    $('enrolledTable').innerHTML = '<tr><td class="empty" colspan="6">Unable to load accounts. ' + esc(err.message) + '</td></tr>';
    $('pendingList').innerHTML = '<div class="pers-empty">Unable to load pending registrations.</div>';
  });
}


/* ---------- Sending actions to PHP ---------- */
  function api(url, fields) {
    var fd = new FormData();
    Object.keys(fields).forEach(function (k) { fd.append(k, fields[k]); });
    return fetch(url, { method: 'POST', body: fd }).then(function (r) {
      return r.text().then(function (text) {
        try {
          return JSON.parse(text);
        } catch (e) {
          console.error('Server replied with:', text);
          throw new Error('Server error');
        }
      });
    });
  }

function run(url, fields, onSuccess) {
  api(url, fields).then(function (data) {
    if (data.success) { if (onSuccess) onSuccess(data); loadAccounts(); }
    else alert(data.message || 'Something went wrong.');
  }).catch(function (err) {
    console.error(err);
    alert('Something went wrong. Please try again.');
  });
}

function roomById(roomId) {
  return rooms.find(function (r) { return String(r.room_id) === String(roomId); }) || null;
}

function roomLabel(r) {
  return 'Floor ' + r.floor_number + ' - ' + r.room_name;
}

function studentFields(s, roomId) {
  var r = roomById(roomId);
  var assignment = r ? roomLabel(r) : (s.room || '');
  return {
    student_id: s.id, first_name: s.first_name, middle_name: s.middle_name || '', last_name: s.last_name,
    age: s.age, gender: s.gender, year_level: s.year_level || '', email: s.email,
    address: s.address, room_assignment: assignment, room_id: r ? r.room_id : (s.room_id || 0)
  };
}

function allRoomOptions(selectedId, selectedRoom) {
  var html = '<option value="">Select a room</option>';
  rooms.forEach(function (r) {
    var selected = String(r.room_id) === String(selectedId);
    var full = r.occupied >= r.capacity;
    html += '<option value="' + esc(r.room_id) + '"' + (full && !selected ? ' disabled' : '') +
      (selected ? ' selected' : '') + '>' +
      esc(roomLabel(r)) + ' (' + r.occupied + '/' + r.capacity + (full ? ', full' : '') + ')</option>';
  });
  return html;
}


/* ---------- Drawing the page ---------- */
function matches(s, q) {
  if (!q) return true;
  var h = [fullName(s), s.id, s.email, s.room].join(' ').toLowerCase(), ql = q.toLowerCase();
  return h.indexOf(ql) !== -1 || h.replace(/\s/g, '').indexOf(ql.replace(/\s/g, '')) !== -1;
}

function renderPending() {
  $('pendingList').innerHTML = pending.length ? pending.map(function (p) {
    return '<article class="pcard">' +
      '<div class="pcard-top"><h4>' + esc(fullName(p)) + '</h4><span class="status">PENDING</span></div>' +
      '<dl>' + detail('ID', p.id) + detail('Email', p.email) +
      detail('Age', [p.age, p.gender].filter(Boolean).join(' \u00b7 ')) +
      detail('Year level', p.year_level) + detail('Home', p.address) + '</dl>' +
      '<label class="lbl">Room</label>' +
      '<div class="room-pick">' +
        '<select class="field floorSel">' + floorOptions('') + '</select>' +
        '<select class="field roomSel" disabled><option value="">Select a floor first</option></select>' +
      '</div>' +
      '<div class="actions">' +
        '<button class="btn primary sm" type="button" data-action="approve" data-id="' + esc(p.id) + '" disabled>Approve</button>' +
        '<button class="btn sm" type="button" data-action="reject" data-id="' + esc(p.id) + '">Reject</button>' +
      '</div>' +
      '</article>';
  }).join('') : '<div class="pers-empty">No registrations waiting for approval.</div>';
}

function renderValidated() {
  var all = students.filter(function (s) { return !s.room; });
  var list = all.filter(function (s) { return matches(s, $('validatedSearch').value); });
  $('validatedSection').hidden = all.length === 0;
  $('validatedShowing').textContent = 'Showing ' + list.length + ' of ' + all.length;
  $('validatedTable').innerHTML = list.length ? list.map(function (s) {
    return '<tr><td class="strong">' + esc(fullName(s)) + '</td><td>' + esc(s.id) + '</td>' +
      '<td class="right"><button class="btn sm" type="button" data-action="open-enroll" data-id="' + esc(s.id) + '">View</button></td></tr>';
  }).join('') : '<tr><td class="empty" colspan="3">No students found.</td></tr>';
}

function passesFilter(s) {
  var p = latestPayment(s);
  if (filter === 'violations') return offenseRows(s).length > 0;
  if (filter === 'absences')   return totalAbsent(s) > 0;
  if (filter === 'unrecorded') return !!p && !isRecorded(p);
  return true;
}

function violationBadge(s) {
  var n = offenseRows(s).length, a = totalAbsent(s);
  if (!n && !a) return '<span class="badge ok">None</span>';
  return '<div class="badges">' +
    (n ? '<span class="badge other">' + n + ' violation' + (n > 1 ? 's' : '') + '</span>' : '') +
    (a ? '<span class="badge absence">' + a + ' absence' + (a > 1 ? 's' : '') + '</span>' : '') + '</div>';
}

function paymentBadge(s) {
  var p = latestPayment(s);
  if (!p) return '<span class="tag">No proof</span>';
  if (p.status === 'Verified') return '<span class="badge ok">Recorded</span>';
  if (p.status === 'Rejected') return '<span class="badge major">Rejected</span>';
  return '<span class="badge other">Unrecorded</span>';
}

function renderEnrolled() {
  var all = students.filter(function (s) { return s.room; });
  var list = all.filter(function (s) { return passesFilter(s) && matches(s, $('enrolledSearch').value); });
  $('enrolledShowing').textContent = 'Showing ' + list.length + ' of ' + all.length;
  $('enrolledTable').innerHTML = list.length ? list.map(function (s) {
    return '<tr><td class="strong">' + esc(fullName(s)) + '</td><td>' + esc(s.id) + '</td>' +
      '<td>' + esc(parseRoom(s.room).label) + '</td>' +
      '<td>' + violationBadge(s) + '</td><td>' + paymentBadge(s) + '</td>' +
      '<td class="right"><button class="btn sm" type="button" data-action="open-view" data-id="' + esc(s.id) + '">View</button></td></tr>';
  }).join('') : '<tr><td class="empty" colspan="6">No enrolled students found.</td></tr>';
}

function renderDetail() {
  var s = detailId ? findById(students, detailId) : null;
  $('detailPanel').hidden = !s;
  if (!s) return;

  $('detailName').textContent = fullName(s);
  $('detailSub').textContent = '\u00b7 ' + s.id + ' \u00b7 ' + parseRoom(s.room).label;

  document.querySelectorAll('.tab').forEach(function (t) {
    t.setAttribute('aria-selected', String(t.dataset.tab === activeTab));
  });
  ['account', 'violations', 'payment'].forEach(function (n) { $('tab-' + n).hidden = n !== activeTab; });

  // Account tab
  function row(l, v) { return '<div class="row"><dt>' + l + '</dt><dd>' + esc(v) + '</dd></div>'; }
  $('accountRows').innerHTML = row('Email', s.email) + row('Age and gender', s.age + ' \u00b7 ' + s.gender) +
    row('Year level', s.year_level) + row('Home', s.address);

  // Violations tab
  var v = recsOf(s);
  $('violationList').innerHTML = v.length ? v.map(function (x) {
    var parts = [];
    if (x.curfew) parts.push('Curfew: ' + fmtDateTime(x.curfew));
    if (parseInt(x.absent, 10) > 0) parts.push(x.absent + ' absence' + (x.absent > 1 ? 's' : ''));
    return '<li><div class="h-top"><b>' + esc(x.offenses || (x.curfew ? 'Curfew' : 'Absence')) + '</b></div>' +
      (parts.length ? '<p>' + esc(parts.join(' \u00b7 ')) + '</p>' : '') + '</li>';
  }).join('') : '<li class="muted">No records yet.</li>';

  // Payment tab
  var p = latestPayment(s);
  var img = p ? 'proof_of_payment/get_proof_image.php?id=' + encodeURIComponent(p.id) : '';
  $('tab-payment').innerHTML = !p ? '<p class="muted">This dormer has not uploaded a proof yet.</p>' :
    '<div class="proof-box"><a href="' + esc(img) + '" target="_blank" rel="noopener"><img src="' + esc(img) + '" alt="Uploaded proof of payment"></a></div>' +
    '<dl class="rows"><div class="row"><dt>Uploaded</dt><dd>' + fmtDateTime(p.uploaded_at) + '</dd></div>' +
    '<div class="row"><dt>Status</dt><dd>' + paymentBadge(s) + '</dd></div></dl>' +
    '<div class="actions"><button class="btn ' + (isRecorded(p) ? '' : 'primary ') + 'sm" type="button" data-action="toggle-payment" data-payment="' + esc(p.id) + '" data-status="' + (isRecorded(p) ? 'Pending' : 'Verified') + '">' +
    (isRecorded(p) ? 'Mark as unrecorded' : 'Mark as recorded') + '</button></div>';
}

function renderAll() {
  renderPending(); renderValidated(); renderEnrolled(); renderDetail();
  var notEnrolled = students.filter(function (s) { return !s.room; }).length;
  $('pendingCount').textContent = pending.length;
  $('heroPending').textContent = pending.length;
  $('heroValidated').textContent = notEnrolled;
  $('heroEnrolled').textContent = students.length - notEnrolled;
}


/* ---------- Buttons and dialogs ---------- */
document.addEventListener('click', function (e) {
  var btn = e.target.closest('[data-action]');
  if (!btn) return;
  var id = btn.dataset.id, action = btn.dataset.action;

if (action === 'approve') {
  var roomId = btn.closest('.pcard').querySelector('.roomSel').value;
  if (!roomId) { alert('Select a floor and a room.'); return; }
  run('validate_account.php', { student_id: id, room_id: roomId }, function (data) {
    $('resultMessage').textContent = (data.message || 'The dormer\u2019s account is ready.') +
      (data.room_assignment ? ' Room: ' + data.room_assignment + '.' : '');
    $('generatedPassword').value = data.password || '';
    $('resultModal').showModal();
  });
}

  if (action === 'reject') {
    if (confirm('Reject this registration? This removes it from the pending list.')) {
      run('reject_account.php', { student_id: id });
    }
  }

  if (action === 'open-enroll') {
    var s = findById(students, id);
    selectedId = id;
    $('enrollName').textContent = fullName(s);
    $('enrollEmail').textContent = s.email;
    $('enrollAddress').textContent = s.address;
    $('enrollYear').textContent = s.year_level || 'Not provided';
    $('enrollRoom').innerHTML = allRoomOptions('', '');
    $('enrollModal').showModal();
  }

  // NEW: open the detail panel instead of the old popup
  if (action === 'open-view') {
    detailId = id;
    activeTab = 'account';
    renderDetail();
    $('detailPanel').scrollIntoView({ behavior: 'smooth' });
  }

  // NEW: switch tab
  if (action === 'tab') {
    activeTab = btn.dataset.tab;
    renderDetail();
  }

  // NEW: mark payment recorded / unrecorded
  if (action === 'toggle-payment') {
    run('proof_of_payment/set_payment_recorded.php', { payment_id: btn.dataset.payment, status: btn.dataset.status });
  }
});

// Enroll a validated student who has no room yet
$('enrollBtn').addEventListener('click', function () {
  var roomId = $('enrollRoom').value;
  if (!roomId) { alert('Please select a room.'); return; }
  run('update_account.php', studentFields(findById(students, selectedId), roomId), function () { $('enrollModal').close(); });
});
$('enrollCloseBtn').addEventListener('click', function () { $('enrollModal').close(); });

// Modify, delete, close (now use detailId)
$('viewModifyBtn').addEventListener('click', function () {
  var s = findById(students, detailId);
  if (!s) { alert('No student selected.'); return; }
  $('editStudentId').value = s.id;
  $('editFirstName').value = s.first_name;
  $('editMiddleName').value = s.middle_name || '';
  $('editLastName').value = s.last_name;
  $('editAge').value = s.age;
  $('editGender').value = s.gender;
  $('editYearLevel').value = s.year_level || '';
  $('editEmail').value = s.email;
  $('editAddress').value = s.address;
  $('editRoomId').innerHTML = allRoomOptions(s.room_id, s.room);
  $('modifyAccountModal').showModal();
});

$('cancelModifyBtn').addEventListener('click', function () { $('modifyAccountModal').close(); });

$('modifyAccountForm').addEventListener('submit', function (e) {
  e.preventDefault();
  var fields = Object.fromEntries(new FormData(this));
  if (!fields.room_id) { alert('Please select a room.'); return; }
  var r = roomById(fields.room_id);
  if (r) fields.room_assignment = roomLabel(r);
  run('update_account.php', fields, function (data) {
    $('modifyAccountModal').close();
    if (data.message) alert(data.message);
  });
});

$('viewDeleteBtn').addEventListener('click', function () {
  if (!confirm('Are you sure you want to delete this dormer account?')) return;
  run('delete_account.php', { student_id: detailId }, function () { detailId = null; });
});

$('detailCloseBtn').addEventListener('click', function () { detailId = null; renderDetail(); });

// NEW: add a violation / absence record
$('violationForm').addEventListener('submit', function (e) {
  e.preventDefault();
  run('violation/add_violation.php', {
    student_id: detailId,
    offenses: $('vOffenses').value.trim(),
    absent: $('vAbsent').value || 0,
    curfew: $('vCurfew').value
  }, function () {
    $('vOffenses').value = '';
    $('vCurfew').value = '';
    $('vAbsent').value = 0;
  });
});

// NEW: filter chips
$('chips').addEventListener('click', function (e) {
  var chip = e.target.closest('[data-filter]');
  if (!chip) return;
  filter = chip.dataset.filter;
  document.querySelectorAll('#chips .chip').forEach(function (c) { c.setAttribute('aria-pressed', String(c === chip)); });
  renderEnrolled();
});

$('resultCloseBtn').addEventListener('click', function () {
  $('generatedPassword').value = '';
  $('resultModal').close();
});

$('validatedSearch').addEventListener('input', renderValidated);
$('enrolledSearch').addEventListener('input', renderEnrolled);
document.querySelectorAll('[data-refresh]').forEach(function (b) { b.addEventListener('click', loadAccounts); });

/* ---------- Floor and room dropdowns (pending cards) ---------- */
function floorOptions(selected) {
  var seen = {}, html = '<option value="">Floor</option>';
  rooms.forEach(function (r) {
    if (seen[r.floor_number]) return;
    seen[r.floor_number] = true;
    html += '<option value="' + esc(r.floor_number) + '">Floor ' + esc(r.floor_number) + '</option>';
  });
  return html;
}

function roomOptions(floor) {
  var html = '<option value="">' + (floor ? 'Room' : 'Select a floor first') + '</option>';
  rooms.filter(function (r) { return String(r.floor_number) === String(floor); })
    .forEach(function (r) {
      var full = r.occupied >= r.capacity;
      html += '<option value="' + esc(r.room_id) + '"' + (full ? ' disabled' : '') + '>' +
        esc(r.room_name) + ' (' + r.occupied + '/' + r.capacity + (full ? ', full' : '') + ')</option>';
    });
  return html;
}

$('pendingList').addEventListener('change', function (e) {
  var card = e.target.closest('.pcard');
  if (!card) return;
  var f = card.querySelector('.floorSel'), r = card.querySelector('.roomSel');
  if (e.target === f) {
    r.innerHTML = roomOptions(f.value);
    r.disabled = !f.value;
  }
  card.querySelector('[data-action="approve"]').disabled = !r.value;
});

/* ---------- Personnel registrations ---------- */
function personnelName(p) {
  return [p.first_name, p.middle_initial, p.last_name].filter(Boolean).join(' ');
}

function renderPersonnel() {
  $('personnelCount').textContent = personnel.length;
  $('personnelList').innerHTML = personnel.length ? personnel.map(function (p) {
    return '<article class="pcard">' +
      '<div class="pcard-top"><h4>' + esc(personnelName(p)) + '</h4><span class="status">PENDING</span></div>' +
      '<dl>' + detail('Role', p.personnel_type) + detail('Email', p.email) +
      detail('Age', [p.age, p.gender].filter(Boolean).join(' \u00b7 ')) +
      detail('Registered', fmtDateTime(p.registration_date)) + '</dl>' +
      '<div class="actions">' +
        '<button class="btn primary sm" type="button" data-action="approve-personnel" data-id="' + esc(p.registration_id) + '">Approve</button>' +
        '<button class="btn sm" type="button" data-action="reject-personnel" data-id="' + esc(p.registration_id) + '">Reject</button>' +
      '</div>' +
      '</article>';
  }).join('') : '<div class="pers-empty">No pending personnel registrations.</div>';
}

$('personnelList').addEventListener('click', function (e) {
  var btn = e.target.closest('[data-action]');
  if (!btn) return;

  if (btn.dataset.action === 'approve-personnel') {
    if (!confirm('Approve this personnel and create their staff account?')) return;
    run('validate_personnel.php', { registration_id: btn.dataset.id }, function (data) {
      alert(data.message);
    });
  }

  if (btn.dataset.action === 'reject-personnel') {
    if (!confirm('Reject this registration? This removes it from the list.')) return;
    run('reject_personnel.php', { registration_id: btn.dataset.id });
  }
});