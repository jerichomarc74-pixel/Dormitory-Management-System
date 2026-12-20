
(function () {
    "use strict";

    const API = "room_management.php";

    let rooms = [];
    let currentRoom = null;
    let openFloors = { "1": true };

    const $ = id => document.getElementById(id);

    function showAlert(message) {
        $("alert").hidden = false;
        $("alert").textContent = message;
    }

    function hideAlert() {
        $("alert").hidden = true;
        $("alert").textContent = "";
    }

    function esc(value) {
        return String(value ?? "").replace(/[&<>"']/g, c => ({
            "&": "&amp;", "<": "&lt;", ">": "&gt;",
            '"': "&quot;", "'": "&#39;"
        })[c]);
    }


async function request(url, options = {}) {
    const response = await fetch(url, options);
    const text = await response.text();

    let result;

    try {
        result = JSON.parse(text);
    } catch (error) {
        console.error("PHP RESPONSE:", text);

        throw new Error(
            "PHP returned an error instead of JSON. Check the browser Console."
        );
    }

    if (!response.ok || !result.success) {
        throw new Error(result.message || "Request failed.");
    }

    return result;
}


    function post(data) {
        return request(API, {
            method: "POST",
            headers: {
                "Content-Type": "application/x-www-form-urlencoded"
            },
            body: new URLSearchParams(data)
        });
    }

    function isChecked(room) {
        return Number(room.is_checked) === 1;
    }

    function badge(room) {
        return isChecked(room)
            ? '<span class="badge ok">Checked</span>'
            : '<span class="badge other">Unchecked</span>';
    }

    function formatDate(value) {
        if (!value) return "Never checked";

        const date = new Date(value.replace(" ", "T"));

        return isNaN(date.getTime())
            ? value
            : date.toLocaleString();
    }

    async function loadFloors() {
        try {
            const result = await request(API + "?action=get_floors");

            $("roomFloor").innerHTML =
                '<option value="">Select a floor</option>';

            result.floors.forEach(floor => {
                $("roomFloor").innerHTML += `
                    <option value="${Number(floor.floor_id)}">
                        Floor ${Number(floor.floor_number)}
                    </option>
                `;
            });

        } catch (error) {
            showAlert(error.message);
        }
    }

    async function addFloor(event) {
        event.preventDefault();

        const floorNumber = $("newFloor").value.trim();

        if (!floorNumber || Number(floorNumber) < 1) {
            showAlert("Enter a valid floor number.");
            return;
        }

        try {
            const result = await post({
                action: "add_floor",
                floor_number: floorNumber
            });

            $("floorFormSubmit").reset();
            $("floorForm").hidden = true;

            await loadFloors();
            await loadRooms();

            showAlert(result.message);

        } catch (error) {
            showAlert(error.message);
        }
    }

    async function addRoom(event) {
        event.preventDefault();

        const floorId = $("roomFloor").value;
        const roomName = $("roomName").value.trim();
        const capacity = $("roomCapacity").value;

        if (!floorId || !roomName || !capacity || Number(capacity) < 1) {
            showAlert("Complete all room information.");
            return;
        }

        try {
            const result = await post({
                action: "add_room",
                floor_id: floorId,
                room_name: roomName,
                capacity: capacity
            });

            $("roomFormSubmit").reset();
            $("roomForm").hidden = true;

            await loadRooms();

            showAlert(result.message);

        } catch (error) {
            showAlert(error.message);
        }
    }

    async function loadRooms() {
        hideAlert();

        try {
            const result = await request(API + "?action=list");

            rooms = result.rooms || [];

            render();

            if (currentRoom !== null) {
                const room = rooms.find(
                    r => Number(r.room_id) === currentRoom
                );

                if (room) {
                    updateDialog(room);
                } else if ($("dlg").open) {
                    $("dlg").close();
                }
            }

        } catch (error) {
            showAlert(error.message);
        }
    }

    function summary() {
        $("mc").textContent = rooms.filter(isChecked).length;
        $("mu").textContent = rooms.filter(r => !isChecked(r)).length;
        $("mt").textContent = rooms.length;

        $("mo").textContent = rooms.reduce(
            (sum, room) => sum + Number(room.occupants_count || 0), 0
        );
    }

    function render() {
        summary();

        const floors = [...new Set(
            rooms.map(room => Number(room.floor_number))
        )].sort((a, b) => a - b);

        if (!floors.length) {
            $("floors").innerHTML =
                '<p class="occ-empty">No floors or rooms available. Add a floor to get started.</p>';
            return;
        }

        $("floors").innerHTML = floors.map(floor => {
            const floorRooms = rooms.filter(
                room => Number(room.floor_number) === floor
            );

            const unchecked = floorRooms.filter(
                room => !isChecked(room)
            ).length;

            return `
                <details class="floor" data-f="${floor}"
                    ${openFloors[floor] ? "open" : ""}>
                    <summary>
                        <h3>Floor ${floor}</h3>
                        <span class="badge ${unchecked ? "other" : "ok"}">
                            ${unchecked ? unchecked + " unchecked" : "All checked"}
                        </span>
                    </summary>

                    <div class="tbl-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Room</th>
                                    <th>Occupants</th>
                                    <th>Status</th>
                                    <th class="right">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                ${floorRooms.map(room => `
                                    <tr>
                                        <td class="strong">${esc(room.room_name)}</td>
                                        <td>${Number(room.occupants_count || 0)} / ${Number(room.capacity)}</td>
                                        <td>${badge(room)}</td>
                                        <td class="right">
                                            <button class="btn sm" type="button"
                                                data-v="${Number(room.room_id)}">
                                                View
                                            </button>
                                        </td>
                                    </tr>
                                `).join("")}
                            </tbody>
                        </table>
                    </div>
                </details>
            `;
        }).join("");
    }

    function viewRoom(roomId) {
        const room = rooms.find(
            r => Number(r.room_id) === Number(roomId)
        );

        if (!room) return;

        currentRoom = Number(room.room_id);
        updateDialog(room);
        $("dlg").showModal();
    }

    function updateDialog(room) {
        $("de").textContent = "Floor " + room.floor_number;
        $("dt").textContent = room.room_name;

        const occupants = Number(room.occupants_count || 0);

        $("dm").innerHTML = `
            ${badge(room)}
            <span>Occupants: <strong>${occupants} / ${Number(room.capacity)}</strong></span>
            <span>${esc(formatDate(room.checked_at))}</span>
        `;

        const students = Array.isArray(room.occupants)
            ? room.occupants
            : [];

        $("ds").innerHTML = students.length
            ? `<ul>${students.map(student => {
                const name = student.full_name ||
                    [student.first_name, student.last_name].filter(Boolean).join(" ");

                return `<li>${esc(name || "Unnamed student")}</li>`;
            }).join("")}</ul>`
            : '<p class="occ-empty">No occupant information available.</p>';

        $("note").textContent = isChecked(room)
            ? "This room has already been checked today."
            : "Inspect the room. If it is clean, click Check.";

        $("chk").disabled = isChecked(room);
        $("chk").textContent = isChecked(room) ? "Checked" : "Check";

        if ($("af")) $("af").hidden = true;
    }

    async function checkRoom() {
        if (!currentRoom) return;

        const room = rooms.find(
            r => Number(r.room_id) === currentRoom
        );

        if (!room || isChecked(room)) return;

        $("chk").disabled = true;
        $("chk").textContent = "Saving...";

        try {
            const result = await post({
                action: "check_room",
                room_id: currentRoom
            });

            await loadRooms();
            showAlert(result.message);

        } catch (error) {
            showAlert(error.message);
            $("chk").disabled = false;
            $("chk").textContent = "Check";
        }
    }

    $("addFloorBtn").addEventListener("click", () => {
        $("floorForm").hidden = !$("floorForm").hidden;
    });

    $("addRoomBtn").addEventListener("click", async () => {
        await loadFloors();
        $("roomForm").hidden = !$("roomForm").hidden;
    });

    $("floorFormSubmit").addEventListener("submit", addFloor);
    $("roomFormSubmit").addEventListener("submit", addRoom);

    $("cancelFloor").addEventListener("click", () => {
        $("floorFormSubmit").reset();
        $("floorForm").hidden = true;
    });

    $("cancelRoom").addEventListener("click", () => {
        $("roomFormSubmit").reset();
        $("roomForm").hidden = true;
    });

    $("refresh").addEventListener("click", async () => {
        await loadFloors();
        await loadRooms();
    });

    $("floors").addEventListener("click", event => {
        const button = event.target.closest("[data-v]");
        if (button) viewRoom(button.dataset.v);
    });

    $("floors").addEventListener("toggle", event => {
        const floor = event.target;
        if (floor.dataset?.f) {
            openFloors[floor.dataset.f] = floor.open;
        }
    }, true);

    $("chk").addEventListener("click", checkRoom);

    $("dx").addEventListener("click", () => $("dlg").close());
    $("dc").addEventListener("click", () => $("dlg").close());

    $("dlg").addEventListener("close", () => {
        currentRoom = null;
    });

    document.addEventListener("visibilitychange", () => {
        if (!document.hidden) loadRooms();
    });

    loadFloors();
    loadRooms();

})();
