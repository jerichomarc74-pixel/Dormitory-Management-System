
// theme.js
(function () {
    const root = document.documentElement;
    const THEME_KEY = "website-theme";

    // Apply the saved theme when the page loads
    function loadTheme() {
        let savedTheme = null;

        try {
            savedTheme = localStorage.getItem(THEME_KEY);
        } catch (error) {
            console.warn("Unable to load saved theme.");
        }

        if (savedTheme === "dark" || savedTheme === "light") {
            root.setAttribute("data-theme", savedTheme);
        } else {
            root.setAttribute("data-theme", "light");
        }
    }

    // Change the theme
    function toggleTheme() {
        const currentTheme = root.getAttribute("data-theme");
        const newTheme = currentTheme === "dark" ? "light" : "dark";

        root.setAttribute("data-theme", newTheme);

        try {
            localStorage.setItem(THEME_KEY, newTheme);
        } catch (error) {
            console.warn("Unable to save theme.");
        }
    }

    loadTheme();

    // Attach the button event after the HTML is ready
    document.addEventListener("DOMContentLoaded", function () {
        const themeBtn = document.getElementById("themeBtn");

        if (themeBtn) {
            themeBtn.addEventListener("click", toggleTheme);
        }
    });
})();


document.addEventListener("click", function (e) {
  var link = e.target.closest("[data-logout]");
  if (!link) return;

  if (!confirm("Sign out of the dorm administrator account?")) {
    e.preventDefault();   // stay on the page
  }
});