// login.js
// Powers login.html:
//   1. Changes the form when the person picks "Student Dormer" or "Dorm Personnel"
//      (student = Student ID, personnel = email)
//   2. Show / Hide password button
//   3. Shows an error message when login.php sends the person back with ?error=...
//   4. Locks the Login button while the form is sending

(function () {
    var KEY = "dormAdminTheme";
    var root = document.documentElement;

    // 1. Pick the starting theme
    var theme = "light";
    try {
        var saved = localStorage.getItem(KEY);
        if (saved === "light" || saved === "dark") {
            theme = saved;
        } else if (window.matchMedia && window.matchMedia("(prefers-color-scheme: dark)").matches) {
            theme = "dark";
        }
    } catch (error) { /* storage blocked: keep the default */ }
    root.setAttribute("data-theme", theme);

    // 2. Switch when the button is clicked
    window.addEventListener("click", function (event) {
        var button = event.target.closest && event.target.closest("#themeBtn");
        if (!button) return;

        event.stopImmediatePropagation();   // only this file handles the button

        var next = root.getAttribute("data-theme") === "dark" ? "light" : "dark";
        root.setAttribute("data-theme", next);
        try { localStorage.setItem(KEY, next); } catch (error) { /* ignore */ }
    }, true);
})();
// ---------- What changes for each role ----------
const ROLES = {
    student: {
        label: "Student ID",
        placeholder: "Enter your student ID",
        type: "text",
        autocomplete: "username",
        registerText: "Register as a student dormer",
        registerHref: "../registration/register.html",
    },
    personnel: {
        label: "Email",
        placeholder: "Enter your email account",
        type: "email",
        autocomplete: "email",
        registerText: "Register as dorm personnel",
        registerHref: "../registration/admin_register.html",
    },
};

// ---------- Error messages (login.php sends back ?error=<key>) ----------
const ERRORS = {
    invalid: "Incorrect ID, email or password. Please try again.",
    pending: "Your account is still waiting for approval from the dorm administrator.",
    login:   "Please log in first.",
    other:   "We couldn't log you in. Please try again.",
};

// ---------- Page elements ----------
const el = {
    form:          document.getElementById("loginForm"),
    roleInputs:    document.querySelectorAll('input[name="role"]'),
    usernameLabel: document.getElementById("usernameLabel"),
    username:      document.getElementById("username"),
    password:      document.getElementById("password"),
    toggle:        document.getElementById("togglePassword"),
    loginBtn:      document.getElementById("loginBtn"),
    registerLink:  document.getElementById("registerLink"),
    error:         document.getElementById("loginError"),
};

// ---------- 1. Role choice ----------
function getSelectedRole() {
    const checked = document.querySelector('input[name="role"]:checked');
    return checked ? checked.value : "student";
}

// Updates the label, placeholder and register link for the chosen role
function applyRole(role, clearField) {
    const settings = ROLES[role] || ROLES.student;

    el.usernameLabel.textContent = settings.label;
    el.username.placeholder = settings.placeholder;
    el.username.type = settings.type;
    el.username.autocomplete = settings.autocomplete;

    el.registerLink.textContent = settings.registerText;
    el.registerLink.href = settings.registerHref;

    // A student ID makes no sense in the email box (and the other way round)
    if (clearField) el.username.value = "";
}

// ---------- 2. Show / Hide password ----------
function togglePassword() {
    const hidden = el.password.type === "password";

    el.password.type = hidden ? "text" : "password";
    el.toggle.textContent = hidden ? "Hide" : "Show";
    el.toggle.setAttribute("aria-pressed", String(hidden));
}

// ---------- 3. Error message from the URL ----------
function showErrorFromUrl() {
    const params = new URLSearchParams(window.location.search);

    // ?role=personnel picks that card again after a failed login
    const role = params.get("role");
    if (ROLES[role]) {
        document.querySelector(`input[name="role"][value="${role}"]`).checked = true;
    }

    const key = params.get("error");
    if (key === null) return;

    // ?error=1 is treated as "invalid"; unknown words show the general message
    const message = ERRORS[key === "1" ? "invalid" : key] || ERRORS.other;
    el.error.textContent = message;
    el.error.hidden = false;
}

// ---------- 4. Submit button ----------
function handleSubmit() {
    el.username.value = el.username.value.trim();   // remove accidental spaces
    el.loginBtn.disabled = true;
    el.loginBtn.textContent = "Logging in...";
}

// If the person presses the browser's Back button, unlock the button again
function resetButton() {
    el.loginBtn.disabled = false;
    el.loginBtn.innerHTML = "LOGIN &gt;";
}

// ---------- Start ----------
document.addEventListener("DOMContentLoaded", function () {
    showErrorFromUrl();
    applyRole(getSelectedRole(), false);

    el.roleInputs.forEach(input => {
        input.addEventListener("change", () => applyRole(getSelectedRole(), true));
    });
    el.toggle.addEventListener("click", togglePassword);
    el.form.addEventListener("submit", handleSubmit);
    window.addEventListener("pageshow", resetButton);
});

/* ---------- Switch the login field by role ---------- */
(function () {
  var STUDENT_REGISTER   = '../registration/register.html';
  var PERSONNEL_REGISTER = '../registration/admin_register.html'; // change to your personnel registration page

  var roles = {
    student: {
      label: 'Student ID',
      placeholder: 'Enter your student ID',
      type: 'text',
      autocomplete: 'username',
      registerHref: STUDENT_REGISTER,
      registerText: 'Register as a student dormer'
    },
    personnel: {
      label: 'Email',
      placeholder: 'Enter your email',
      type: 'email',
      autocomplete: 'email',
      registerHref: PERSONNEL_REGISTER,
      registerText: 'Register as dorm personnel'
    }
  };

  function applyRole(role, clear) {
    var r = roles[role] || roles.student;
    var input = document.getElementById('email');
    document.getElementById('usernameLabel').textContent = r.label;
    input.type = r.type;
    input.placeholder = r.placeholder;
    input.setAttribute('autocomplete', r.autocomplete);
    if (clear) input.value = '';

    var link = document.getElementById('registerLink');
    link.href = r.registerHref;
    link.textContent = r.registerText;
  }

  document.querySelectorAll('input[name="role"]').forEach(function (radio) {
    radio.addEventListener('change', function () { applyRole(radio.value, true); });
  });

  function current() {
    var c = document.querySelector('input[name="role"]:checked');
    return c ? c.value : 'student';
  }
  applyRole(current(), false);
  window.addEventListener('load', function () { applyRole(current(), false); });
})();

/* ---------- Show / hide password (login page) ---------- */
(function () {
  var btn   = document.getElementById('togglePassword');
  var input = document.getElementById('password');
  if (!btn || !input) return;

  btn.addEventListener('click', function () {
    var show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    btn.textContent = show ? 'Hide' : 'Show';
    btn.setAttribute('aria-pressed', String(show));
  });
})();

/* ---------- Show login errors ---------- */
(function () {
  var params = new URLSearchParams(window.location.search);
  var error  = params.get('error');
  var role   = params.get('role');
  var box    = document.getElementById('loginError');
  if (!error || !box) return;

  // reselect the role that was used, so the field matches
  if (role === 'personnel') {
    var radio = document.querySelector('input[name="role"][value="personnel"]');
    if (radio) { radio.checked = true; radio.dispatchEvent(new Event('change')); }
  }

  var idName = role === 'personnel' ? 'email' : 'student ID';
  var messages = {
    invalid: 'Incorrect ' + idName + ' or password. Please try again.',
    pending: 'Your account is still waiting for approval by the dorm administrator. Please try again later.'
  };

  box.textContent = messages[error] || 'Something went wrong. Please try again.';
  box.hidden = false;
})();