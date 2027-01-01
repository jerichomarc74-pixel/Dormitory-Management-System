/* Settings page: change password. Works on its own: no other scripts are needed. */
(function () {
  "use strict";

  /* ---------- Setting: change this line to match your project ---------- */
  const API_URL = "settings.php"; // same folder as settings.html

  const $ = (id) => document.getElementById(id);
  const form = $("passwordForm");
  const fields = {
    current: { input: $("currentPassword"), error: $("currentError") },
    next: { input: $("newPassword"), error: $("newError") },
    confirm: { input: $("confirmPassword"), error: $("confirmError") },
  };

  /* ---------- Light / dark button ---------- */
  function setupTheme() {
    $("themeBtn").addEventListener("click", () => {
      const next = document.documentElement.dataset.theme === "dark" ? "light" : "dark";
      document.documentElement.dataset.theme = next;
      try { localStorage.setItem("dorm-theme", next); } catch (e) { /* not saved */ }
    });
  }

  /* ---------- Show / hide password ---------- */
  function setupToggles() {
    document.querySelectorAll(".toggle").forEach((btn) => {
      const input = $(btn.getAttribute("aria-controls"));
      btn.addEventListener("click", () => {
        const show = input.type === "password";
        input.type = show ? "text" : "password";
        btn.textContent = show ? "Hide" : "Show";
        btn.setAttribute("aria-pressed", String(show));
        btn.setAttribute("aria-label", (show ? "Hide " : "Show ") + btn.getAttribute("aria-label").replace(/^(Show|Hide) /, ""));
      });
    });
  }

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
    else if (new TextEncoder().encode(nxt).length > 72) bad("next", "Use a shorter password (72 characters at most).");
    else if (nxt === cur) bad("next", "Choose a password different from your current one.");
    if (!con) bad("confirm", "Type the new password again.");
    else if (nxt && con !== nxt) bad("confirm", "The two new passwords do not match.");

    if (first) first.focus();
    return !first;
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

      // Only an explicit success from settings.php counts
      if (!res.ok || data.success !== true) {
        const msg = data.message || "Your password could not be updated (server response " + res.status + ").";
        if (data.code === "bad_password") {
          fieldError("current", msg);
          fields.current.input.focus();
        } else status(msg, false);
        return;
      }
      form.reset();
      document.querySelectorAll(".toggle").forEach((b) => {
        $(b.getAttribute("aria-controls")).type = "password";
        b.textContent = "Show";
        b.setAttribute("aria-pressed", "false");
      });
      status(data.message || "Password updated. You are still signed in.", true);
    } catch (err) {
      status("We could not reach the dormitory server. Check your connection and try again.", false);
    } finally {
      button.disabled = false;
      button.textContent = "Update password";
    }
  }

  document.addEventListener("DOMContentLoaded", () => {
    setupTheme();
    setupToggles();
    form.addEventListener("submit", save);
    Object.keys(fields).forEach((k) =>
      fields[k].input.addEventListener("input", () => fieldError(k)),
    );
  });
})();