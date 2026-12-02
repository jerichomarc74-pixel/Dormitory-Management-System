// Call this with the student's next scheduled cleaning, or with null if none.
function showNextCleaning(c) {
  const set = (field, text) =>
    document.querySelectorAll('[data-field="' + field + '"]')
      .forEach((el) => { el.textContent = text; });

  if (!c) {
    set("cleaning-date", "Not scheduled yet");
    set("cleaning-time", "2026-11-12");
    set("cleaning-room", "—");
    return;
  }
  const d = new Date(String(c.date).replace(" ", "T")); // e.g. "2026-12-05 09:00:00"
  set("cleaning-date", d.toLocaleDateString("en-US", { weekday: "long", month: "short", day: "numeric" }));
  set("cleaning-time", d.toLocaleTimeString("en-US", { hour: "numeric", minute: "2-digit" }));
  set("cleaning-room", c.room || "—");
}

// Example:
showNextCleaning({ date: "2026-12-05 09:00:00", room: "301" });