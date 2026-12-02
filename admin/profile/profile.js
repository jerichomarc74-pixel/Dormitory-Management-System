/* =====================================================
   profile.js  -  Admin profile page
   Sections: 1 Theme  2 Sidebar  3 Date  4 Profile form
   ===================================================== */
(function () {
  "use strict";

  var root = document.documentElement;
  var KEY_THEME = "dorm-theme";            // use the same key as your dashboard script
  var KEY_PROFILE = "dorm-admin-profile";  // demo storage - replace with your database

  /* ---------- 1. Theme (light / dark) ---------- */
  try { root.dataset.theme = localStorage.getItem(KEY_THEME) || root.dataset.theme; } catch (e) {}

  document.getElementById("themeBtn").addEventListener("click", function () {
    var next = root.dataset.theme === "dark" ? "light" : "dark";
    root.dataset.theme = next;
    try { localStorage.setItem(KEY_THEME, next); } catch (e) {}
  });

  /* ---------- 2. Sidebar (phone) + Manage submenu ---------- */
  var sidebar = document.getElementById("sidebar");
  var menuBtn = document.getElementById("menuBtn");

  menuBtn.addEventListener("click", function () {
    var open = sidebar.classList.toggle("open");
    menuBtn.setAttribute("aria-expanded", open);
  });
  document.addEventListener("keydown", function (e) {
    if (e.key === "Escape") {
      sidebar.classList.remove("open");
      menuBtn.setAttribute("aria-expanded", "false");
    }
  });

  var toggle = document.querySelector(".nav-toggle");
  var submenu = document.getElementById("manage-menu");
  toggle.addEventListener("click", function () {
    var expanded = toggle.getAttribute("aria-expanded") === "true";
    toggle.setAttribute("aria-expanded", !expanded);
    submenu.hidden = expanded;
  });

  /* ---------- 3. Date pill ---------- */
  document.getElementById("today").textContent =
    new Date().toLocaleDateString("en-US", { year: "numeric", month: "long", day: "numeric" });

  /* ---------- 4. Profile form ---------- */
  var form = document.getElementById("profileForm");
  var msg = document.getElementById("formMsg");
  var pw = document.getElementById("password");
  var pw2 = document.getElementById("password2");

  var ids = ["lastName", "firstName", "middleInitial", "age", "gender", "personnelType", "email"];
  var el = {};
  ids.forEach(function (id) { el[id] = document.getElementById(id); });

  // demo defaults - replace with values from your database (e.g. echoed by PHP)
  var defaults = {
    lastName: "Administrator", firstName: "Demo", middleInitial: "",
    age: "", gender: "", personnelType: "Dorm Administrator", email: ""
  };

  function load() {
    var saved = {};
    try { saved = JSON.parse(localStorage.getItem(KEY_PROFILE)) || {}; } catch (e) {}
    ids.forEach(function (id) {
      el[id].value = saved[id] !== undefined ? saved[id] : defaults[id];
    });
    refreshHeader();
  }

  function refreshHeader() {
    var first = el.firstName.value.trim() || "Demo";
    var last = el.lastName.value.trim() || "Administrator";
    var type = el.personnelType.value || "Dorm Administrator";
    var name = document.getElementById("heroName");

    name.textContent = "";
    name.append(first, document.createElement("br"), type);
    document.getElementById("heroType").textContent = type;
    document.getElementById("avatar").textContent = (first[0] + last[0]).toUpperCase();
  }

  function setMsg(text, kind) {
    msg.textContent = text;
    msg.className = "form-msg " + (kind || "");
  }
  function mark(input, bad) {
    input.setAttribute("aria-invalid", bad ? "true" : "false");
  }

  form.addEventListener("input", function () { setMsg(""); });

  form.addEventListener("submit", function (e) {
    e.preventDefault();
    var problems = [];

    ["lastName", "firstName", "email"].forEach(function (id) {
      var bad = !el[id].value.trim();
      mark(el[id], bad);
      if (bad) problems.push(id);
    });

    var ageBad = el.age.value !== "" && (el.age.value < 18 || el.age.value > 100);
    mark(el.age, ageBad);
    if (ageBad) problems.push("age");

    var emailBad = el.email.value && !el.email.checkValidity();
    mark(el.email, emailBad);
    if (emailBad) problems.push("email");

    var pwBad = pw.value !== "" && pw.value.length < 8;
    var matchBad = pw.value !== pw2.value;
    mark(pw, pwBad);
    mark(pw2, matchBad);

    if (problems.length) {
      setMsg("Fill in your name and a valid email, and use an age from 18 to 100.", "err");
      return;
    }
    if (pwBad) { setMsg("Use at least 8 characters for your password.", "err"); return; }
    if (matchBad) { setMsg("The two passwords don't match.", "err"); return; }

    var data = {};
    ids.forEach(function (id) { data[id] = el[id].value.trim(); });
    try { localStorage.setItem(KEY_PROFILE, JSON.stringify(data)); } catch (err) {}

    pw.value = "";
    pw2.value = "";
    refreshHeader();
    setMsg("Profile saved.", "ok");

    // TODO: send `data` (and the new password, if any) to your PHP endpoint:
    // fetch("save-profile.php", { method: "POST", body: new FormData(form) });
  });

  document.getElementById("resetBtn").addEventListener("click", function () {
    form.querySelectorAll("[aria-invalid]").forEach(function (i) { i.removeAttribute("aria-invalid"); });
    setTimeout(function () { load(); setMsg(""); }, 0);
  });

  load();
})();
