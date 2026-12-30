(function () {
  const set = (field, text) =>
    document.querySelectorAll('[data-field="' + field + '"]')
      .forEach((el) => { el.textContent = text; });

  function show(c) {
    if (!c) {
      set("cleaning-date", "Not scheduled yet");
      set("cleaning-time", "—");
      set("cleaning-room", "—");
      return;
    }
    const d = new Date(c.date.replace(" ", "T"));
    set("cleaning-date", d.toLocaleDateString("en-US", { weekday: "long", month: "short", day: "numeric" }));
    set("cleaning-time", d.toLocaleTimeString("en-US", { hour: "numeric", minute: "2-digit" }));
    set("cleaning-room", c.room);
  }

  fetch("next_cleaning.php", { cache: "no-store" })
    .then((res) => {
      if (!res.ok) throw new Error("HTTP " + res.status);
      return res.json();
    })
    .then(show)
    .catch((err) => {
      console.error(err);
      set("cleaning-date", "Unavailable");
    });
})();