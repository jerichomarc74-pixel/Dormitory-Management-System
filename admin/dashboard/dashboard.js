document.addEventListener("DOMContentLoaded", function () {

    loadDashboard();

    function loadDashboard() {

        fetch("php/dashboard_data.php")
            .then(response => {
                if (!response.ok) {
                    throw new Error("Unable to load dashboard data.");
                }

                return response.json();
            })
            .then(result => {

                if (!result.success) {
                    throw new Error(result.message);
                }

                const data = result.data;

                // Logged-in administrator
                if (data.admin) {
                    document.getElementById("adminName").textContent =
                        data.admin.last_name;

                    document.getElementById("adminType").textContent =
                        data.admin.personnel_type;
                }

                // Overview cards
                document.getElementById("statManage").textContent =
                    data.manageStudents;

                document.getElementById("statAttend").textContent =
                    data.attendance;

                document.getElementById("statProof").textContent =
                    data.pendingPayments;

                document.getElementById("statRooms").textContent =
                    data.rooms;

                document.getElementById("statEnrolled").textContent =
                    data.enrolled;

                // Announcements
                const annStat = document.getElementById("statAnn");
                if (annStat) annStat.textContent = data.announcementCount ?? 0;

                displayAnnouncements(data.announcementList || []);

                // Admissions counts
                document.getElementById("heroReg").textContent =
                    data.awaitingApproval;

                // Personnel count
                document.getElementById("persCount").textContent =
                    data.personnelCount;

                document.getElementById("heroPers").textContent =
                    data.personnelCount;

                // Admissions lists
                displayStudents("awaitingList", data.awaitingList);
                displayStudents("validatedList", data.validatedList);

                // Personnel list
                displayPersonnel(data.personnelList);

                // Update descriptions
                document.getElementById("statManageSub").textContent =
                    "Students awaiting approval or room assignment";

                document.getElementById("statRoomsSub").textContent =
                    "Rooms with assigned students";

            })
            .catch(error => {
                console.error("Dashboard error:", error);
            });
    }

    // Display student names
    function displayStudents(elementId, students) {

        const list = document.getElementById(elementId);
        list.innerHTML = "";

        if (students.length === 0) {
            const li = document.createElement("li");
            li.textContent = "No students found.";
            list.appendChild(li);
            return;
        }

        students.forEach(student => {

            const li = document.createElement("li");

            li.textContent =
                student.first_name + " " +
                student.last_name +
                " (ID: " + student.student_id + ")";

            list.appendChild(li);

        });
    }

    // Display latest announcements
    function displayAnnouncements(items) {

        const list = document.getElementById("annList");
        if (!list) return;

        list.innerHTML = "";

        if (items.length === 0) {
            const li = document.createElement("li");
            li.className = "feed-empty";
            li.textContent = "No announcements yet.";
            list.appendChild(li);
            return;
        }

        items.forEach(a => {

            const li = document.createElement("li");

            const title = document.createElement("h3");
            title.textContent = a.title || "Announcement";

            const body = document.createElement("p");
            body.textContent = a.content;

            const date = document.createElement("span");
            date.className = "feed-date";
            date.textContent = new Date(a.created_at.replace(" ", "T"))
                .toLocaleString("en-US", {
                    month: "short", day: "numeric",
                    hour: "numeric", minute: "2-digit"
                });

            li.appendChild(title);
            li.appendChild(body);
            li.appendChild(date);
            list.appendChild(li);

        });
    }

    // Display personnel waiting for approval
    function displayPersonnel(personnel) {

        const container = document.getElementById("persList");
        container.innerHTML = "";

        if (personnel.length === 0) {
            container.textContent = "No pending personnel registrations.";
            return;
        }

        personnel.forEach(person => {

            const card = document.createElement("div");
            card.className = "personnel-card";

            const name = document.createElement("h3");
            name.textContent =
                person.first_name + " " + person.last_name;

            const type = document.createElement("p");
            type.textContent = person.personnel_type;

            const email = document.createElement("p");
            email.textContent = person.email;

            card.appendChild(name);
            card.appendChild(type);
            card.appendChild(email);

            container.appendChild(card);

        });
    }

    // Refresh button
    const refreshBtn = document.getElementById("refreshBtn");

    if (refreshBtn) {
        refreshBtn.addEventListener("click", loadDashboard);
    }

});