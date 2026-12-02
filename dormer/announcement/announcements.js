/* Announcements page. Works on its own: no other scripts are needed. */
(function () {
  "use strict";

  /* ---------- Settings: change these two lines to match your project ---------- */
  const API_URL = "../../dormer/announcements/announcements.php"; // where announcements come from
  const SHOW_SAMPLE_IF_OFFLINE = true; // show sample posts while the server is not ready

  const $ = (id) => document.getElementById(id);
  const list = $("noticeList");
  const VISIT_KEY = "dorm.announcements.lastVisit";

  const SAMPLE = [
    { title: "Curfew reminder", body: "Curfew is 10:00 PM. Please be back before the gates close; late arrivals receive warnings.", created_at: "2026-11-29 10:30:00", posted_by: "Demo Dorm Administrator" },
    { title: "Dorm fee reminder", body: "The monthly dorm fee is due on or before the 5th. Upload your proof of payment in the Payment tab.", created_at: "2026-12-01 10:30:00", posted_by: "Demo Dorm Administrator" },
    { title: "Announcement", body: "Floor 3 Room 1 and 3 please clean your rooms", created_at: "2026-12-02 09:30:00", posted_by: "Demo Dorm Administrator" },
  ];

  /* ---------- Light / dark button ---------- */
  function setupTheme() {
    $("themeBtn").addEventListener("click", () => {
      const next = document.documentElement.dataset.theme === "dark" ? "light" : "dark";
      document.documentElement.dataset.theme = next;
      try { localStorage.setItem("dorm-theme", next); } catch (e) { /* not saved */ }
    });
  }

  /* ---------- Helpers ---------- */
  function parseDate(value) {
    if (!value) return null;
    const d = new Date(String(value).replace(" ", "T"));
    return isNaN(d) ? null : d;
  }
  function fmtStamp(d) {
    if (!d) return "";
    return (
      d.toLocaleDateString("en-US", { month: "short", day: "numeric", year: "numeric" }) +
      " · " +
      d.toLocaleTimeString("en-US", { hour: "2-digit", minute: "2-digit" })
    );
  }
  function lastVisit() {
    try {
      const v = localStorage.getItem(VISIT_KEY);
      return v ? new Date(v) : null;
    } catch (e) { return null; }
  }
  function saveVisit() {
    try { localStorage.setItem(VISIT_KEY, new Date().toISOString()); } catch (e) { /* not saved */ }
  }
  function setName(name) {
    if (!name) return;
    document.querySelectorAll("[data-student-name]").forEach((n) => { n.textContent = name; });
    $("avatar").textContent = name.trim().charAt(0).toUpperCase();
  }
  function note(message, isError) {
    const box = $("loadNote");
    box.textContent = message;
    box.classList.toggle("is-error", !!isError);
    box.hidden = !message;
  }

  /* Accepts a few likely shapes from the server. */
  function normalize(item) {
    return {
      title: item.title || "Announcement",
      body: item.body || item.message || item.content || "",
      author: item.posted_by || item.author || item.admin_name || "Dorm administrator",
      posted: parseDate(item.created_at || item.posted_at || item.date),
    };
  }

  /* ---------- Rendering ---------- */
  function card(a, isNew) {
    const article = document.createElement("article");
    article.className = "notice";

    const top = document.createElement("div");
    top.className = "notice-top";
    const h2 = document.createElement("h2");
    h2.textContent = a.title;
    top.appendChild(h2);
    if (isNew) {
      const tag = document.createElement("span");
      tag.className = "tag-new";
      tag.textContent = "NEW";
      top.appendChild(tag);
    }

    const meta = document.createElement("p");
    meta.className = "notice-meta";
    const stamp = document.createElement("span");
    stamp.textContent = fmtStamp(a.posted);
    const dot = document.createElement("span");
    dot.className = "dot";
    dot.setAttribute("aria-hidden", "true");
    const by = document.createElement("span");
    by.textContent = "Posted by " + a.author;
    meta.append(stamp, dot, by);

    const body = document.createElement("p");
    body.className = "notice-body";
    body.textContent = a.body;

    article.append(top, meta, body);
    article.dataset.search = (a.title + " " + a.body + " " + a.author).toLowerCase();
    return article;
  }

  function render(items) {
    const seen = lastVisit();
    const rows = items.map(normalize).sort((x, y) => (y.posted || 0) - (x.posted || 0));

    list.textContent = "";
    list.setAttribute("aria-busy", "false");

    let newCount = 0;
    rows.forEach((a) => {
      const isNew = !seen || !!(a.posted && a.posted > seen);
      if (isNew) newCount += 1;
      list.appendChild(card(a, isNew));
    });

    $("emptyState").hidden = rows.length > 0;
    $("bellDot").hidden = newCount === 0;
    $("newSummary").textContent = !rows.length
      ? "Nothing posted yet"
      : newCount
        ? newCount + " new since your last visit"
        : "You're all caught up";
    saveVisit();
  }

  function filter(query) {
    const q = query.trim().toLowerCase();
    let shown = 0;
    list.querySelectorAll(".notice").forEach((n) => {
      const match = !q || (n.dataset.search || "").includes(q);
      n.hidden = !match;
      if (match) shown += 1;
    });
    const empty = $("emptyState");
    empty.hidden = shown > 0 || !list.children.length;
    if (!empty.hidden) empty.textContent = "No announcements match “" + query.trim() + "”.";
  }

  /* ---------- Load ---------- */
  async function load() {
    try {
      const res = await fetch(API_URL, { credentials: "same-origin", headers: { Accept: "application/json" } });
      if (!res.ok) throw new Error("The server answered with an error (" + res.status + ").");
      const data = await res.json();
      const items = data.announcements || data.items || (Array.isArray(data) ? data : []);
      render(items);
      const s = data.student || data.user || {};
      setName(s.name || s.first_name);
      note("");
    } catch (err) {
      if (SHOW_SAMPLE_IF_OFFLINE) {
        render(SAMPLE);
        note("Showing sample announcements because the server could not be reached.", false);
      } else {
        list.textContent = "";
        list.setAttribute("aria-busy", "false");
        $("newSummary").textContent = "Announcements unavailable";
        note(err.message || "Announcements could not be loaded.", true);
      }
    }
  }

  document.addEventListener("DOMContentLoaded", () => {
    setupTheme();
    $("searchBox").addEventListener("input", (e) => filter(e.target.value));
    load();
  });
})();
