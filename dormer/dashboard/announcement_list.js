(function () {
  const list = document.getElementById("announcementList");

  function card(title, content) {
    const article = document.createElement("article");
    article.className = "notice";

    const h3 = document.createElement("h3");
    h3.textContent = title;
    const p = document.createElement("p");
    p.textContent = content;
    const a = document.createElement("a");
    a.href = "../announcement/announcements.html";
    a.textContent = "See more";

    article.append(h3, p, a);
    return article;
  }

  fetch("latest_announcement.php", { cache: "no-store" })
    .then((res) => {
      if (!res.ok) throw new Error("HTTP " + res.status);
      return res.json();
    })
    .then((items) => {
      if (items.length) {
        list.replaceChildren(...items.map((n) => card(n.title, n.content)));
      } else {
        list.replaceChildren(card("No announcements", "Check back later."));
      }
    })
    .catch((err) => {
      console.error(err);
      list.replaceChildren(card("Unavailable", "Announcements could not be loaded."));
    });
})();