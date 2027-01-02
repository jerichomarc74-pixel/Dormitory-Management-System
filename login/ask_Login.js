// Powers ask_Login.html:
//   1. Theme switcher
//   2. Switches the credential field when the person picks "Student Dormer" or "Dorm Personnel"
//      (student = Student ID, personnel = email)
//   3. Show / Hide password button
//   4. Shows an error message when login.php sends the person back with ?error=...
//   5. Shows a notice after registration
//   6. Locks the Login button while the form is sending

(function () {
    "use strict";

    const KEY = "dormAdminTheme";
    const root = document.documentElement;

    /* ---------- Theme ---------- */
    let theme = "light";
    try {
        const saved = localStorage.getItem(KEY);
        if (saved === "light" || saved === "dark") {
            theme = saved;
        } else if (window.matchMedia && window.matchMedia("(prefers-color-scheme: dark)").matches) {
            theme = "dark";
        }
    } catch (error) { /* storage blocked: keep the default */ }
    root.setAttribute("data-theme", theme);

    /* ---------- What changes for each role ---------- */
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

    const ERRORS = {
        invalid: "Incorrect ID, email or password. Please try again.",
        pending: "Your account is still waiting for approval from the dorm administrator.",
        login: "Please log in first.",
        other: "We couldn't log you in. Please try again.",
    };

    const NOTICES = {
        registered_student: "Registration submitted. Please wait for the dorm administrator to approve your account.",
        registered_personnel: "Registration submitted. Please wait for the dorm administrator to approve your account.",
    };

    /* ---------- Page elements ---------- */
    const el = {
        form:          document.getElementById("loginForm"),
        roleInputs:    document.querySelectorAll('input[name="role"]'),
        usernameLabel: document.getElementById("usernameLabel"),
        username:      document.getElementById("email"),
        password:      document.getElementById("password"),
        toggle:        document.getElementById("togglePassword"),
        loginBtn:      document.getElementById("loginBtn"),
        registerLink:  document.getElementById("registerLink"),
        error:         document.getElementById("loginError"),
        themeBtn:      document.getElementById("themeBtn"),
    };

    function getSelectedRole() {
        const checked = document.querySelector('input[name="role"]:checked');
        return checked ? checked.value : "student";
    }

    function applyRole(role, clearField) {
        const settings = ROLES[role] || ROLES.student;

        el.usernameLabel.textContent = settings.label;
        el.username.placeholder = settings.placeholder;
        el.username.type = settings.type;
        el.username.autocomplete = settings.autocomplete;

        el.registerLink.textContent = settings.registerText;
        el.registerLink.href = settings.registerHref;

        if (clearField) el.username.value = "";
    }

    function togglePassword() {
        const show = el.password.type === "password";
        el.password.type = show ? "text" : "password";
        el.toggle.textContent = show ? "Hide" : "Show";
        el.toggle.setAttribute("aria-pressed", String(show));
    }

    function showMessagesFromUrl() {
        const params = new URLSearchParams(window.location.search);

        const role = params.get("role");
        if (ROLES[role]) {
            const radio = document.querySelector('input[name="role"][value="' + role + '"]');
            if (radio) radio.checked = true;
        }

        const key = params.get("error");
        if (key !== null) {
            const message = ERRORS[key === "1" ? "invalid" : key] || ERRORS.other;
            el.error.textContent = message;
            el.error.hidden = false;
            return;
        }

        const notice = params.get("notice");
        if (notice && NOTICES[notice]) {
            el.error.textContent = NOTICES[notice];
            el.error.hidden = false;
            el.error.classList.add("notice");
        }
    }

    function handleSubmit() {
        el.username.value = el.username.value.trim();
        el.loginBtn.disabled = true;
        el.loginBtn.textContent = "Logging in...";
    }

    function resetButton() {
        el.loginBtn.disabled = false;
        el.loginBtn.innerHTML = "LOGIN &gt;";
    }

    document.addEventListener("DOMContentLoaded", function () {
        if (el.themeBtn) {
            el.themeBtn.addEventListener("click", function () {
                const next = root.getAttribute("data-theme") === "dark" ? "light" : "dark";
                root.setAttribute("data-theme", next);
                try { localStorage.setItem(KEY, next); } catch (error) { /* ignore */ }
            });
        }

        showMessagesFromUrl();
        applyRole(getSelectedRole(), false);

        el.roleInputs.forEach(function (input) {
            input.addEventListener("change", function () {
                applyRole(getSelectedRole(), true);
            });
        });
        el.toggle.addEventListener("click", togglePassword);
        el.form.addEventListener("submit", handleSubmit);
        window.addEventListener("pageshow", resetButton);
    });
})();