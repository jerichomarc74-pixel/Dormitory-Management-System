// violation.js
// Loads the logged-in student's violation records from violation.php
// and shows them on violation.html. Theme switching lives in theme.js.

(function () {
    "use strict";

    const API_URL = "./violation.php";
    const NO_OFFENSES_TEXT = "No offenses";
    const COLUMN_COUNT = 4;

    const el = {};

    document.addEventListener("DOMContentLoaded", init);

    function init() {
        el.status = document.getElementById("status");
        el.statusTitle = document.getElementById("statusTitle");
        el.statusText = document.getElementById("statusText");
        el.retryBtn = document.getElementById("retryBtn");
        el.offenses = document.getElementById("offenses");
        el.absent = document.getElementById("absent");
        el.curfewCount = document.getElementById("curfewCount");
        el.violationRecords = document.getElementById("violationRecords");
        el.recordCount = document.getElementById("recordCount");

        if (el.retryBtn) {
            el.retryBtn.addEventListener("click", loadViolations);
        }

        loadViolations();
    }

    // =====================================================
    // MAIN FUNCTION
    // =====================================================

    async function loadViolations() {
        setStatus("loading", "Checking your record...", "");
        setSummaryLoading();
        setRecordsLoading();

        try {
            const data = await fetchViolations();
            const records = Array.isArray(data.records) ? data.records : [];

            const latestOffense = findLatestOffense(records);
            const totalAbsent = records.reduce(
                (sum, record) => sum + Math.max(0, Number(record.absent) || 0),
                0
            );
            const curfewCount = records.filter(record => record.curfew).length;

            showSummary(latestOffense, totalAbsent, curfewCount);
            showRecords(records);
            showStatus(records, totalAbsent, curfewCount);

        } catch (error) {
            showError(error);
        }
    }

    async function fetchViolations() {
        const response = await fetch(API_URL, {
            credentials: "same-origin",
            headers: { "Accept": "application/json" }
        });

        let data = null;
        try {
            data = await response.json();
        } catch (parseError) {
            throw new Error("The server returned an unexpected response. Please try again.");
        }

        if (!response.ok || !data || !data.success) {
            throw new Error((data && data.message) || "Unable to load violations.");
        }

        return data;
    }

    function findLatestOffense(records) {
        for (const record of records) {
            const offense = String(record.offenses || "").trim();
            if (offense !== "") {
                return offense;
            }
        }
        return NO_OFFENSES_TEXT;
    }

    // =====================================================
    // SHOW THE DATA
    // =====================================================

    function setSummaryLoading() {
        if (el.offenses) el.offenses.textContent = "Loading...";
        if (el.absent) el.absent.textContent = "Loading...";
        if (el.curfewCount) el.curfewCount.textContent = "Loading...";
    }

    function showSummary(latestOffense, totalAbsent, curfewCount) {
        if (el.offenses) el.offenses.textContent = latestOffense || NO_OFFENSES_TEXT;
        if (el.absent) el.absent.textContent = String(totalAbsent);
        if (el.curfewCount) el.curfewCount.textContent = String(curfewCount);
    }

    function setRecordsLoading() {
        if (!el.violationRecords) {
            return;
        }

        el.violationRecords.innerHTML = "";
        el.violationRecords.appendChild(makeMessageRow("Loading..."));

        if (el.recordCount) {
            el.recordCount.textContent = "";
        }
    }

    function showRecords(records) {
        if (!el.violationRecords) {
            return;
        }

        el.violationRecords.innerHTML = "";

        if (el.recordCount) {
            el.recordCount.textContent = " (" + records.length + ")";
        }

        if (records.length === 0) {
            el.violationRecords.appendChild(
                makeMessageRow("No violations on record.")
            );
            return;
        }

        records.forEach(record => {
            const offense = String(record.offenses || "").trim();
            const absent = Math.max(0, Number(record.absent) || 0);
            const curfew = parseCurfew(record.curfew);

            const row = document.createElement("tr");
            row.appendChild(makeCell(offense || "—"));
            row.appendChild(makeCell(String(absent)));
            row.appendChild(makeCell(curfew ? curfew.date : "—"));
            row.appendChild(makeCell(curfew && curfew.time ? curfew.time : "—"));
            el.violationRecords.appendChild(row);
        });
    }

    function showStatus(records, totalAbsent, curfewCount) {
        const offenseCount = records.filter(
            record => String(record.offenses || "").trim() !== ""
        ).length;

        const issues = [];

        if (offenseCount > 0) {
            issues.push(
                offenseCount + " " + (offenseCount === 1 ? "offense record" : "offense records")
            );
        }
        if (totalAbsent > 0) {
            issues.push(
                totalAbsent + " " + (totalAbsent === 1 ? "absence" : "absences")
            );
        }
        if (curfewCount > 0) {
            issues.push(
                curfewCount + " " + (curfewCount === 1 ? "curfew record" : "curfew records")
            );
        }
        if (issues.length === 0 && records.length > 0) {
            issues.push(
                records.length + " " + (records.length === 1 ? "violation record" : "violation records")
            );
        }

        if (issues.length === 0) {
            setStatus(
                "clear",
                "You're all clear",
                "You have no violations on record. Keep it up!"
            );
        } else {
            setStatus(
                "attention",
                "You have violations on record",
                "Your record shows: " + issues.join(", ") +
                    ". Talk to your dorm manager if you have questions."
            );
        }
    }

    function showError(error) {
        const isTechnical = error instanceof TypeError || error instanceof SyntaxError;
        const message = isTechnical
            ? "We couldn't reach the server. Check your connection and try again."
            : (error.message || "Unable to load violations.");

        if (el.offenses) el.offenses.textContent = "Unable to load";
        if (el.absent) el.absent.textContent = "Unable to load";
        if (el.curfewCount) el.curfewCount.textContent = "Unable to load";
        if (el.recordCount) el.recordCount.textContent = "";

        if (el.violationRecords) {
            el.violationRecords.innerHTML = "";
            el.violationRecords.appendChild(
                makeMessageRow("Unable to load violation records.")
            );
        }

        setStatus("error", "Something went wrong", message);
    }

    // =====================================================
    // SMALL HELPERS
    // =====================================================

    // type = "loading" | "clear" | "attention" | "error"
    function setStatus(type, title, text) {
        if (!el.status) {
            return;
        }

        el.status.className = "status status-" + type;

        if (el.statusTitle) el.statusTitle.textContent = title;
        if (el.statusText) el.statusText.textContent = text;
        if (el.retryBtn) el.retryBtn.hidden = type !== "error";
    }

    function makeCell(text) {
        const cell = document.createElement("td");
        cell.textContent = text;
        return cell;
    }

    function makeMessageRow(message) {
        const row = document.createElement("tr");
        const cell = makeCell(message);
        cell.colSpan = COLUMN_COUNT;
        row.appendChild(cell);
        return row;
    }

    function parseCurfew(value) {
        if (typeof value !== "string") {
            return null;
        }

        const text = value.trim();
        if (text === "") {
            return null;
        }

        const match = text.match(/^(\d{4}-\d{2}-\d{2})[ T](\d{2}):(\d{2})/);

        if (!match) {
            return { date: text, time: "" };
        }

        return {
            date: formatDate(match[1]),
            time: formatTime(match[2], match[3])
        };
    }

    // "2026-11-12" -> "Nov 12, 2026"
    function formatDate(dateText) {
        const date = new Date(dateText + "T00:00:00");
        if (Number.isNaN(date.getTime())) {
            return dateText;
        }

        return date.toLocaleDateString("en-US", {
            month: "short",
            day: "numeric",
            year: "numeric"
        });
    }

    // ("22", "45") -> "10:45 PM"
    function formatTime(hourText, minuteText) {
        const hour = Number(hourText);
        const minute = String(minuteText || "00").padStart(2, "0");

        if (Number.isNaN(hour)) {
            return hourText + ":" + minute;
        }

        const period = hour >= 12 ? "PM" : "AM";
        const hour12 = String(hour % 12 || 12).padStart(2, "0");
        return hour12 + ":" + minute + " " + period;
    }
})();
