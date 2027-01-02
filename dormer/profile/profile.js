/* Profile page: read dormer/profile/profile.php; students may edit email + address only (profile_update.php). */
(function () {
  "use strict";

  const LNU = window.LNU;
  const K = window.DormKit;
  const $ = (id) => document.getElementById(id);
  const form = $("profileForm");
  const original = { email: "", address: "" };

  /* Small helpers: use the shared LNU ones when present, otherwise a local fallback. */
  function toast(message, tone) {
    if (LNU && LNU.toast) return LNU.toast(message, tone);
    const stack = $("toastStack");
    if (!stack) return;
    const t = document.createElement("div");
    t.className = "toast toast-" + (tone || "info");
    t.textContent = message;
    stack.appendChild(t);
    setTimeout(() => t.remove(), 4000);
  }
  function busy(button, on, label) {
    if (LNU && LNU.busy) return LNU.busy(button, on, label);
    if (!button) return;
    if (on) {
      button.dataset.label = button.textContent;
      button.textContent = label || "Saving";
    } else if (button.dataset.label) {
      button.textContent = button.dataset.label;
    }
    button.disabled = !!on;
  }
  function passwordToggles(scope) {
    if (LNU && LNU.passwordToggles) return LNU.passwordToggles(scope);
    if (!scope) return;
    scope.querySelectorAll("[data-password-toggle]").forEach((btn) => {
      const input = $(btn.getAttribute("aria-controls"));
      if (!input) return;
      btn.hidden = false;
      btn.addEventListener("click", () => {
        const show = input.type === "password";
        input.type = show ? "text" : "password";
        btn.setAttribute("aria-pressed", String(show));
        const labelEl = btn.querySelector("[data-toggle-label]");
        if (labelEl) labelEl.textContent = show ? "Hide" : "Show";
      });
    });
  }

  async function apiGet(url) {
    if (LNU && typeof LNU.get === "function") return LNU.get(url);
    const res = await fetch(url, { credentials: "same-origin" });
    const data = await res.json().catch(() => ({}));
    if (!res.ok || data.ok === false) {
      const err = new Error(data.message || `Request failed (${res.status})`);
      err.status = res.status;
      err.data = data;
      throw err;
    }
    return data;
  }

  async function apiPost(url, body) {
    if (LNU && typeof LNU.post === "function") return LNU.post(url, body);
    const res = await fetch(url, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(body),
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok || data.ok === false) {
      const err = new Error(data.message || `Request failed (${res.status})`);
      err.status = res.status;
      err.data = data;
      throw err;
    }
    return data;
  }

  function setText(id, value, fallback) {
    const node = $(id);
    if (!node) return;
    node.classList.remove("skeleton");
    node.textContent =
      value !== null && value !== undefined && String(value).trim() !== ""
        ? String(value)
        : fallback || "—";
  }

  function fillNameFallback(text) {
    if (K && typeof K.fillName === "function") {
      K.fillName(text);
      return;
    }
    document.querySelectorAll("[data-student-name], #userName, #heroName").forEach((el) => {
      el.textContent = text;
    });
  }

  function fill(p) {
    const name =
      [p.first_name, p.middle_name, p.last_name].filter(Boolean).join(" ") ||
      p.name;
    setText("pName", name);
    fillNameFallback(p.name || name);
    setText("pId", p.student_id);
    setText("pYear", p.year_level, "Not set");
    setText(
      "pRoom",
      p.room_label ? "Room " + p.room_label : null,
      "Not yet assigned",
    );
    setText("pFloor", p.floor ? "Floor " + p.floor : null, "Not yet assigned");
    setText("pAge", p.age, "Not set");
    setText("pGender", p.gender, "Not set");
    setText("pEmail", p.email);

    let sinceText = p.member_since;
    if (p.member_since) {
      const d = new Date(String(p.member_since).replace(" ", "T"));
      if (!isNaN(d)) {
        sinceText = d.toLocaleDateString("en-US", {
          month: "long",
          day: "numeric",
          year: "numeric",
        });
      }
    }
    setText("pSince", sinceText);
    setText("pAddress", p.address, "Not set");

    const statusLabel = p.status || (p.enrolled ? "Validated" : "Not enrolled");
    setText("heroStatus", statusLabel);
    const badge = $("statusBadge");
    if (badge) {
      badge.textContent = statusLabel;
      badge.className =
        "badge " + (p.enrolled ? "badge-success" : "badge-warning");
    }
    const avatar = $("avatar");
    if (avatar) {
      const initial = (p.first_name || p.name || name || "S").trim().charAt(0);
      avatar.textContent = initial.toUpperCase();
    }

    original.email = p.email || "";
    original.address = p.address || "";
    if ($("email")) $("email").value = original.email;
    if ($("address")) $("address").value = original.address;
    ["email", "address", "saveProfile"].forEach((id) => {
      const el = $(id);
      if (el) el.disabled = false;
    });
  }

  async function load() {
    try {
      const data = await apiGet("profile.php");
      fill(data.profile || {});
    } catch (err) {
      const box = $("loadError");
      if (box) {
        box.textContent = err.message;
        box.hidden = false;
      }
      document
        .querySelectorAll(".details dd")
        .forEach((dd) => setText(dd.id, null));
      setText("heroStatus", null);
      if ($("statusBadge")) $("statusBadge").textContent = "Unavailable";
      fillNameFallback("your account");
    }
  }

  /* ---------- Edit form ---------- */
  const emailChanged = () =>
    $("email").value.trim().toLowerCase() !== original.email.toLowerCase();

  function fieldError(id, inputId, message) {
    if ($(id)) $(id).textContent = message || "";
    if ($(inputId)) $(inputId).setAttribute("aria-invalid", message ? "true" : "false");
  }
  function clearErrors() {
    fieldError("emailError", "email");
    fieldError("addressError", "address");
    fieldError("passwordError", "currentPassword");
    if ($("formError")) $("formError").textContent = "";
  }

  function syncPasswordField() {
    const show = emailChanged();
    if ($("passwordField")) $("passwordField").hidden = !show;
    if (!show) {
      if ($("currentPassword")) $("currentPassword").value = "";
      fieldError("passwordError", "currentPassword");
    }
  }

  function validate() {
    clearErrors();
    let first = null;
    const email = $("email");
    const address = $("address").value.trim();
    if (!email.value.trim()) {
      fieldError("emailError", "email", "Enter your email address.");
      first = first || email;
    } else if (!email.checkValidity()) {
      fieldError(
        "emailError",
        "email",
        "Enter a valid email address, like name@lnu.edu.ph.",
      );
      first = first || email;
    }
    if (!address) {
      fieldError("addressError", "address", "Address cannot be empty.");
      first = first || $("address");
    } else if (address.length > 100) {
      fieldError(
        "addressError",
        "address",
        "Keep the address to 100 characters or fewer.",
      );
      first = first || $("address");
    }
    if (emailChanged() && !$("currentPassword").value) {
      fieldError(
        "passwordError",
        "currentPassword",
        "Enter your current password to change your email.",
      );
      first = first || $("currentPassword");
    }
    if (first) first.focus();
    return !first;
  }

  function showServerError(err) {
    const msg = err.message || "Your profile could not be updated.";
    const code = err.data && err.data.code;
    if (code === "bad_password" || /password/i.test(msg))
      fieldError("passwordError", "currentPassword", msg);
    else if (err.status === 409 || /email/i.test(msg))
      fieldError("emailError", "email", msg);
    else if (/address/i.test(msg)) fieldError("addressError", "address", msg);
    else if ($("formError")) $("formError").textContent = msg;
    toast(msg, "danger");
  }

  async function save(e) {
    e.preventDefault();
    if (!validate()) return;
    const body = {};
    const address = $("address").value.trim();
    if (address !== original.address) body.address = address;
    if (emailChanged()) {
      body.email = $("email").value.trim();
      body.current_password = $("currentPassword").value;
    }
    if (!Object.keys(body).length) {
      toast("Nothing to change.", "warning");
      return;
    }

    const button = $("saveProfile");
    busy(button, true, "Saving");
    try {
      const data = await apiPost("profile_update.php", body);
      const p = data.profile || {};
      original.email = p.email || body.email || original.email;
      original.address = p.address || body.address || original.address;
      $("email").value = original.email;
      $("address").value = original.address;
      setText("pEmail", original.email);
      setText("pAddress", original.address);
      syncPasswordField();
      toast(data.message || "Profile updated.", "success");
    } catch (err) {
      showServerError(err);
    } finally {
      busy(button, false);
    }
  }

  /* Top-bar search: filters the "On record" rows as you type. */
  function filterDetails(query) {
    const q = query.trim().toLowerCase();
    document.querySelectorAll(".details > div").forEach((row) => {
      row.hidden = q !== "" && !row.textContent.toLowerCase().includes(q);
    });
  }

  document.addEventListener("DOMContentLoaded", () => {
    if ($("profileSearch")) {
      $("profileSearch").addEventListener("input", (e) =>
        filterDetails(e.target.value),
      );
    }
    passwordToggles(form);
    if ($("email")) {
      $("email").addEventListener("input", () => {
        fieldError("emailError", "email");
        syncPasswordField();
      });
    }
    if ($("address")) {
      $("address").addEventListener("input", () =>
        fieldError("addressError", "address"),
      );
    }
    if ($("currentPassword")) {
      $("currentPassword").addEventListener("input", () =>
        fieldError("passwordError", "currentPassword"),
      );
    }
    if (form) form.addEventListener("submit", save);
    if (K && typeof K.whoAmI === "function") K.whoAmI();
    load();
  });
})();