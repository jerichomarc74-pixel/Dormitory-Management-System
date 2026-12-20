/* =====================================================
   profile.js  -  Admin profile page
   Loads the logged-in user from php/profile_data.php
   and saves changes back to it.
   ===================================================== */
(function () {
  "use strict";

  var API_URL = "profile.php";      // path from profile.html
  var LOGIN_URL = "../../login/login.html";  // same link your Sign out uses

  /* ---------- Sidebar (phone) ---------- */
  var sidebar = document.getElementById("sidebar");
  var menuBtn = document.getElementById("menuBtn");

  if (sidebar && menuBtn) {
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
  }

  /* ---------- Date pill ---------- */
  var today = document.getElementById("today");
  if (today) {
    today.textContent = new Date().toLocaleDateString("en-US", {
      year: "numeric", month: "long", day: "numeric"
    });
  }

  /* ---------- Form ---------- */
  var form = document.getElementById("profileForm");
  var msg = document.getElementById("formMsg");

  var fields = {
    last_name: document.getElementById("lastName"),
    first_name: document.getElementById("firstName"),
    middle_initial: document.getElementById("middleInitial"),
    age: document.getElementById("age"),
    gender: document.getElementById("gender"),
    email: document.getElementById("email"),
  };

  var lastLoaded = null;   // the profile as it is in the database

  function setMsg(text, kind) {
    msg.textContent = text;
    msg.className = "form-msg " + (kind || "");
  }

  function mark(input, bad) {
    input.setAttribute("aria-invalid", bad ? "true" : "false");
  }

  function clearMarks() {
    Object.keys(fields).forEach(function (key) {
      fields[key].removeAttribute("aria-invalid");
    });
  }

  // Put a profile object into the form and the banner
  function fillForm(p) {
    fields.last_name.value = p.last_name || "";
    fields.first_name.value = p.first_name || "";
    fields.middle_initial.value = p.middle_initial || "";
    fields.age.value = p.age || "";
    fields.gender.value = p.gender || "";
    fields.email.value = p.email || "";

    fields.email.disabled = false;

    refreshHeader(p);
  }

  // Banner: last name + personnel type, and the avatar initials
  function refreshHeader(p) {
    var first = (p.first_name || "").trim();
    var last = (p.last_name || "").trim();
    var type = p.personnel_type || "Dorm Administrator";

    var name = document.getElementById("heroName");
    name.textContent = "";
    name.append(last || "Admin", document.createElement("br"), type);

    document.getElementById("heroType").textContent = type;

    var initials = ((first[0] || "") + (last[0] || "")).toUpperCase();
    document.getElementById("avatar").textContent = initials || "AD";
  }

  /* ---------- Load from the database ---------- */
  function loadProfile() {
    fetch(API_URL, { credentials: "same-origin" })
      .then(function (response) {
        if (response.status === 401) {
          window.location.href = LOGIN_URL;
          throw new Error("Not logged in.");
        }
        return response.json();
      })
      .then(function (result) {
        if (!result.success) {
          throw new Error(result.message);
        }
        lastLoaded = result.data;
        fillForm(lastLoaded);
      })
      .catch(function (error) {
        console.error("Profile error:", error);
        setMsg("Could not load your profile. " + error.message, "err");
      });
  }

  /* ---------- Save to the database ---------- */
  form.addEventListener("input", function () { setMsg(""); });

  form.addEventListener("submit", function (e) {
    e.preventDefault();

    var problems = [];

    ["last_name", "first_name", "email"].forEach(function (key) {
      var bad = !fields[key].value.trim();
      mark(fields[key], bad);
      if (bad) problems.push(key);
    });

    var ageValue = Number(fields.age.value);
    var ageBad = !fields.age.value || ageValue < 1 || ageValue > 120;
    mark(fields.age, ageBad);
    if (ageBad) problems.push("age");

    var genderBad = !fields.gender.value;
    mark(fields.gender, genderBad);
    if (genderBad) problems.push("gender");

    var emailBad = fields.email.value && !fields.email.checkValidity();
    mark(fields.email, emailBad);
    if (emailBad) problems.push("email");

    if (problems.length) {
      setMsg("Please fill in your name, age, gender and a valid email.", "err");
      return;
    }

    var payload = {};
    Object.keys(fields).forEach(function (key) {
      payload[key] = fields[key].value.trim();
    });

    setMsg("Saving...", "");

    fetch(API_URL, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(payload)
    })
      .then(function (response) {
        return response.json();
      })
      .then(function (result) {
        if (!result.success) {
          throw new Error(result.message);
        }
        lastLoaded = Object.assign({}, lastLoaded, payload);
        refreshHeader(lastLoaded);
        setMsg("Profile saved.", "ok");
      })
      .catch(function (error) {
        console.error("Save error:", error);
        setMsg(error.message, "err");
      });
  });

  /* ---------- Reset button: go back to the saved values ---------- */
  document.getElementById("resetBtn").addEventListener("click", function (e) {
    e.preventDefault();
    clearMarks();
    if (lastLoaded) {
      fillForm(lastLoaded);
    }
    setMsg("");
  });

  loadProfile();
})();