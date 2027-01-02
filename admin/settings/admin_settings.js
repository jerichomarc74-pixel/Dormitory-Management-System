/* Settings page: change password. Works on its own: no other scripts are needed. */
(function () {
  "use strict";

  const API_URL = "admin_settings.php"; // receives the password change

  const $ = (id) => document.getElementById(id);
  const form = $("passwordForm");
  const fields = {
    current: { input: $("currentPassword"), error: $("currentError") },
    next: { input: $("newPassword"), error: $("newError") },
    confirm: { input: $("confirmPassword"), error: $("confirmError") },
  };

  /* ---------- Messages ---------- */
  function fieldError(key, message) {
    const f = fields[key];
    f.error.textContent = message || "";
    f.input.setAttribute("aria-invalid", message ? "true" : "false");
  }
  function clearErrors() {
    Object.keys(fields).forEach((k) => fieldError(k));
    status("");
  }
  function status(message, ok) {
    const box = $("formStatus");
    box.textContent = message;
    box.classList.toggle("is-ok", !!message && !!ok);
    box.classList.toggle("is-error", !!message && !ok);
    box.hidden = !message;
  }

  /* ---------- Validation ---------- */
  function validate() {
    clearErrors();
    let first = null;
    const cur = fields.current.input.value;
    const nxt = fields.next.input.value;
    const con = fields.confirm.input.value;
    const bad = (key, msg) => { fieldError(key, msg); first = first || fields[key].input; };

    if (!cur) bad("current", "Enter your current password.");
    if (!nxt) bad("next", "Enter a new password.");
    else if (nxt.length < 8) bad("next", "Use at least 8 characters.");
    else if (nxt === cur) bad("next", "Choose a password different from your current one.");
    if (!con) bad("confirm", "Type the new password again.");
    else if (nxt && con !== nxt) bad("confirm", "The two new passwords do not match.");

    if (first) first.focus();
    return !first;
  }

  /* ---------- Show / hide password ---------- */
  function setupToggles() {
    document.querySelectorAll(".toggle").forEach((btn) => {
      btn.addEventListener("click", () => {
        const input = $(btn.getAttribute("aria-controls"));
        if (!input) return;
        const show = input.type === "password";
        input.type = show ? "text" : "password";
        btn.textContent = show ? "Hide" : "Show";
        btn.setAttribute("aria-pressed", String(show));
        btn.setAttribute(
          "aria-label",
          btn.getAttribute("aria-label").replace(show ? /^Show/ : /^Hide/, show ? "Hide" : "Show")
        );
      });
    });
  }

  /* ---------- Save ---------- */
  async function save(e) {
    e.preventDefault();
    if (!validate()) return;

    const button = $("saveBtn");
    button.disabled = true;
    button.textContent = "Updating";
    try {
      const res = await fetch(API_URL, {
        method: "POST",
        credentials: "same-origin",
        headers: { "Content-Type": "application/json", Accept: "application/json" },
        body: JSON.stringify({
          current_password: fields.current.input.value,
          new_password: fields.next.input.value,
          confirm_password: fields.confirm.input.value,
        }),
      });
      let data = {};
      try { data = await res.json(); } catch (err) { /* no JSON body */ }

      if (!res.ok || data.success === false || data.ok === false) {
        const msg = data.message || data.error || "Your password could not be updated.";
        if (data.code === "bad_password" || /current/i.test(msg)) fieldError("current", msg);
        else status(msg, false);
        return;
      }
      form.reset();
      document.querySelectorAll(".toggle").forEach((b) => {
        $(b.getAttribute("aria-controls")).type = "password";
        b.textContent = "Show";
        b.setAttribute("aria-pressed", "false");
        b.setAttribute("aria-label", b.getAttribute("aria-label").replace(/^Hide/, "Show"));
      });
      status(data.message || "Password updated. You are still signed in.", true);
    } catch (err) {
      status("We could not reach the dormitory server. Check your connection and try again.", false);
    } finally {
      button.disabled = false;
      button.textContent = "Update password";
    }
  }

  /* ---------- Signed-in account ---------- */
  async function loadMe() {
    try {
      const res = await fetch(API_URL + "?action=me", {
        credentials: "same-origin",
        headers: { Accept: "application/json" },
      });
      if (!res.ok) return;
      const data = await res.json();
      if (!data.success) return;
      const nameEl = document.querySelector("[data-user-name]");
      const roleEl = document.querySelector("[data-user-role]");
      if (nameEl && data.name) nameEl.textContent = data.name;
      if (roleEl && data.role) roleEl.textContent = data.role;
    } catch (err) { /* keep defaults */ }
  }

  document.addEventListener("DOMContentLoaded", () => {
    setupToggles();
    form.addEventListener("submit", save);
    Object.keys(fields).forEach((k) =>
      fields[k].input.addEventListener("input", () => fieldError(k)),
    );
    loadMe();
  });
})();