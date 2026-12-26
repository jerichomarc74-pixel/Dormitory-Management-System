(function () {
  const $all = (f) => document.querySelectorAll('[data-field="' + f + '"]');
  const set = (f, text) => $all(f).forEach((el) => { el.textContent = text; });
  const message = document.getElementById("pageMessage");
  const list = document.getElementById("cleaningList");
  const toDate = (v) => new Date(String(v).replace(" ", "T"));
  const day = (d) => d.toLocaleDateString("en-US", { weekday: "long", month: "short", day: "numeric" });
  const time = (d) => d.toLocaleTimeString("en-US", { hour: "numeric", minute: "2-digit" });

  function showMessage(text, isError) {
    message.textContent = text;
    message.hidden = !text;
    message.classList.toggle("is-error", !!isError);
  }

  // false = could not read it, null = nothing recorded
  const value = (v, empty) => (v === false ? "Unavailable" : v === null ? empty : v);

  function fillList(lines) {
    list.replaceChildren(...lines.map((text) => {
      const li = document.createElement("li");
      li.textContent = text;
      return li;
    }));
  }

  function render(d) {
    set("student-name", d.name || "Student");
    set("student-initial", (d.name || "S").charAt(0).toUpperCase());
    set("room-number", value(d.room, "Not assigned"));

    const a = d.attendance;
    set("attendance-summary", a === false ? "Unavailable"
      : Number(a.total) === 0 ? "No record" : a.attended + " / " + a.total);
    set("payment-status", value(d.payment, "No record"));
    set("violation-count", value(d.violations, "0"));

    const t = d.today;
    set("attendance-date", day(new Date()));
    set("attendance-time", t && t.time_in ? time(toDate(t.date + " " + t.time_in)) : t === false ? "Unavailable" : "—");
    set("attendance-status", t === false ? "Unavailable" : t ? t.status : "No record yet");
    if (t && /^(present|late|absent)$/i.test(t.status)) {
      $all("attendance-status").forEach((el) => el.classList.add("status-" + t.status.toLowerCase()));
    }

    // Monthly schedule and next cleaning
    const c = d.cleanings;
    const next = c ? c.map(toDate).find((x) => x >= new Date()) : null;
    set("cleaning-date", c === false ? "Unavailable" : next ? day(next) : "No upcoming cleaning this month");
    set("cleaning-time", next ? time(next) : "—");
    set("cleaning-room", d.room_number || "—");

    if (c === false) fillList(["Cleaning schedule is unavailable."]);
    else if (!d.room_number) fillList(["No room assigned yet."]);
    else if (!c.length) fillList(["No cleaning scheduled this month."]);
    else fillList(c.map((v) => day(toDate(v)) + ", " + time(toDate(v))));

    const failed = [a, t, d.payment, d.violations, c].includes(false);
    showMessage(failed ? "Some information could not be loaded from the database." : "", failed);
  }

  set("today-date", new Date().toLocaleDateString("en-US", { weekday: "long", month: "long", day: "numeric", year: "numeric" }));

  fetch("dashboarddata.php", { credentials: "same-origin", cache: "no-store" })
    .then((res) => {
      if (res.status === 401) {
        location.href = "../../login/ask_Login.html?error=login";
        return null;
      }
      if (!res.ok) throw new Error("HTTP " + res.status);
      return res.json();
    })
    .then((d) => { if (d) render(d); })
    .catch(() => {
      ["student-name", "room-number", "attendance-summary", "payment-status", "violation-count",
       "attendance-date", "attendance-time", "attendance-status", "cleaning-date"]
        .forEach((f) => set(f, "Unavailable"));
      set("student-initial", "?");
      fillList(["Cleaning schedule is unavailable."]);
      showMessage("Could not load your dashboard. Check that the server and database are running, then refresh.", true);
    });
})();
/* Load real student name, avatar, and today's date from ../profile/profile.php */
document.addEventListener("DOMContentLoaded", async () => {
  // 1. Replace "(date)" with today's date
  const allEls = document.querySelectorAll("p, span, div, h1, h2, h3, small, strong, b");
  const today = new Date().toLocaleDateString("en-US", {
    weekday: "long",
    year: "numeric",
    month: "long",
    day: "numeric",
  });

  allEls.forEach((el) => {
    if (el.children.length === 0 && el.textContent.trim() === "(date)") {
      el.textContent = today;
    }
  });

  // 2. Fetch student profile from ../profile/profile.php
  try {
    const res = await fetch("../profile/profile.php", {
      credentials: "same-origin",
    });
    const data = await res.json();
    if (!res.ok || !data.ok || !data.profile) return;

    const p = data.profile;
    const fullName =
      p.name ||
      [p.first_name, p.middle_name, p.last_name].filter(Boolean).join(" ");
    const firstName = p.first_name || fullName;

    // Update "Welcome back, (name)!"
    const welcome = document.getElementById("welcome-title");
    if (welcome) {
      welcome.textContent = `Welcome back, ${firstName}!`;
    }

    // Update top-right "(name)"
    allEls.forEach((el) => {
      if (el.children.length === 0 && el.textContent.trim() === "(name)") {
        el.textContent = fullName;
      }
    });

    // Update circular avatar letter ("N")
    allEls.forEach((el) => {
      if (
        el.children.length === 0 &&
        el.textContent.trim() === "N" &&
        el.closest("header, nav, .topbar, .user, .profile")
      ) {
        el.textContent = firstName.trim().charAt(0).toUpperCase();
      }
    });
  } catch (err) {
    console.error("Failed to load dashboard profile:", err);
  }
});