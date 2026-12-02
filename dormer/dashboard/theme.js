// theme.js
// Light / dark mode for the admin dashboard.
//   - Remembers the choice (so it is still there next visit)
//   - First visit: follows the device setting (light if there is none)
//   - Runs in the <head> so the page never flashes the wrong colors
//
// This takes over the round button (#themeBtn). If script.js also has code
// that switches the theme, you can delete that part.

(function () {
    var KEY = "dormAdminTheme";
    var root = document.documentElement;

    // 1. Pick the starting theme
    var theme = "light";
    try {
        var saved = localStorage.getItem(KEY);
        if (saved === "light" || saved === "dark") {
            theme = saved;
        } else if (window.matchMedia && window.matchMedia("(prefers-color-scheme: dark)").matches) {
            theme = "dark";
        }
    } catch (error) { /* storage blocked: keep the default */ }
    root.setAttribute("data-theme", theme);

    // 2. Switch when the button is clicked
    window.addEventListener("click", function (event) {
        var button = event.target.closest && event.target.closest("#themeBtn");
        if (!button) return;

        event.stopImmediatePropagation();   // only this file handles the button

        var next = root.getAttribute("data-theme") === "dark" ? "light" : "dark";
        root.setAttribute("data-theme", next);
        try { localStorage.setItem(KEY, next); } catch (error) { /* ignore */ }
    }, true);
})();

