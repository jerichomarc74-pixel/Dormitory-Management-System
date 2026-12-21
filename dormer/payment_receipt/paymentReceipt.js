// paymentReceipt.js
// Handles client-side validation, image preview, upload, and the logged-in
// student's payment history. Theme switching lives in theme.js.

(function () {
    "use strict";

    const MAX_FILE_SIZE = 5 * 1024 * 1024; // 5 MB
    const ALLOWED_MIME_TYPES = ["image/jpeg", "image/png", "image/webp"];
    const ALLOWED_EXTENSION = /\.(jpe?g|png|webp)$/i;
    const ALLOWED_LABEL = "JPG, PNG, or WEBP";
    const KNOWN_STATUSES = ["pending", "verified", "rejected"];

    const el = {};
    let previewUrl = null;

    document.addEventListener("DOMContentLoaded", init);

    function init() {
        el.form = document.getElementById("paymentForm");
        el.proofImage = document.getElementById("proofImage");
        el.fileError = document.getElementById("fileError");
        el.formMessage = document.getElementById("formMessage");
        el.previewContainer = document.getElementById("previewContainer");
        el.previewImage = document.getElementById("previewImage");
        el.submitBtn = document.getElementById("submitBtn");
        el.paymentProofList = document.getElementById("paymentProofList");
        el.historyCount = document.getElementById("historyCount");
        el.currentDate = document.getElementById("currentDate");
        el.currentTime = document.getElementById("currentTime");

        if (el.proofImage) {
            el.proofImage.addEventListener("change", handleFileChange);
        }

        if (el.form) {
            el.form.addEventListener("submit", handleSubmit);
        }

        updateDateTime();
        setInterval(updateDateTime, 1000);
        loadPaymentHistory();
    }

    // ---------- Image preview + client-side validation ----------

    function validateFile(file) {
        if (!file) {
            return "Please select a payment receipt image.";
        }

        const mime = (file.type || "").toLowerCase();
        const hasAllowedMime = ALLOWED_MIME_TYPES.includes(mime);
        const hasAllowedExtension = ALLOWED_EXTENSION.test(file.name || "");

        if (!hasAllowedMime && !(mime === "" && hasAllowedExtension)) {
            return "Only " + ALLOWED_LABEL + " images are allowed.";
        }

        if (file.size === 0) {
            return "The selected file is empty.";
        }

        if (file.size > MAX_FILE_SIZE) {
            return "The image is too large. Maximum size is 5 MB.";
        }

        return "";
    }

    function handleFileChange() {
        clearFormMessage();

        const file = el.proofImage && el.proofImage.files
            ? el.proofImage.files[0]
            : null;

        if (!file) {
            showFileError("");
            resetPreview();
            return;
        }

        const error = validateFile(file);

        if (error) {
            showFileError(error);
            el.proofImage.value = "";
            resetPreview();
            return;
        }

        showFileError("");
        showPreview(file);
    }

    function showFileError(message) {
        if (!el.fileError) {
            return;
        }

        el.fileError.textContent = message;
        el.fileError.hidden = message === "";
    }

    function showPreview(file) {
        if (!el.previewContainer || !el.previewImage) {
            return;
        }

        resetPreview();
        previewUrl = URL.createObjectURL(file);
        el.previewImage.src = previewUrl;
        el.previewContainer.hidden = false;
    }

    function resetPreview() {
        if (previewUrl) {
            URL.revokeObjectURL(previewUrl);
            previewUrl = null;
        }

        if (el.previewImage) {
            el.previewImage.removeAttribute("src");
        }

        if (el.previewContainer) {
            el.previewContainer.hidden = true;
        }
    }

    // ---------- Upload ----------

    async function handleSubmit(event) {
        event.preventDefault();
        clearFormMessage();

        const file = el.proofImage && el.proofImage.files
            ? el.proofImage.files[0]
            : null;

        const error = validateFile(file);

        if (error) {
            showFileError(error);
            return;
        }

        showFileError("");
        setSubmitting(true);

        try {
            const response = await fetch(el.form.action, {
                method: "POST",
                body: new FormData(el.form),
                credentials: "same-origin",
                headers: { "Accept": "application/json" }
            });

            let data = null;
            try {
                data = await response.json();
            } catch (parseError) {
                data = null;
            }

            if (!response.ok || !data || !data.success) {
                throw new Error(
                    (data && data.message) ||
                    "Unable to upload payment proof. Please try again."
                );
            }

            showFormMessage(
                data.message || "Payment proof uploaded successfully.",
                "success"
            );

            el.form.reset();
            resetPreview();
            await loadPaymentHistory();

        } catch (error) {
            const message = error instanceof TypeError
                ? "We couldn't reach the server. Check your connection and try again."
                : (error.message || "Unable to upload payment proof. Please try again.");

            showFormMessage(message, "error");
        } finally {
            setSubmitting(false);
        }
    }

    function setSubmitting(isSubmitting) {
        if (!el.submitBtn) {
            return;
        }

        if (!el.submitBtn.dataset.defaultLabel) {
            el.submitBtn.dataset.defaultLabel = el.submitBtn.textContent.trim();
        }

        el.submitBtn.disabled = isSubmitting;
        el.submitBtn.textContent = isSubmitting
            ? "Uploading..."
            : el.submitBtn.dataset.defaultLabel;
    }

    function showFormMessage(message, type) {
        if (!el.formMessage) {
            return;
        }

        el.formMessage.textContent = message;
        el.formMessage.className = "form-message " + type;
        el.formMessage.hidden = false;
    }

    function clearFormMessage() {
        if (!el.formMessage) {
            return;
        }

        el.formMessage.textContent = "";
        el.formMessage.className = "form-message";
        el.formMessage.hidden = true;
    }

    // ---------- Current date and time ----------

    function updateDateTime() {
        const now = new Date();

        if (el.currentDate) {
            el.currentDate.textContent = now.toLocaleDateString();
        }

        if (el.currentTime) {
            el.currentTime.textContent = now.toLocaleTimeString();
        }
    }

    // ---------- Payment history ----------

    async function loadPaymentHistory() {
        if (!el.paymentProofList) {
            return;
        }

        if (el.historyCount) {
            el.historyCount.textContent = "";
        }

        el.paymentProofList.innerHTML = "";
        el.paymentProofList.appendChild(makeTextMessage("Loading payment history..."));

        try {
            const response = await fetch("paymentDisplay.php", {
                credentials: "same-origin",
                headers: { "Accept": "application/json" }
            });

            let data = null;
            try {
                data = await response.json();
            } catch (parseError) {
                data = null;
            }

            if (!response.ok || !data || !data.success) {
                throw new Error(
                    (data && data.message) || "Unable to load payment history."
                );
            }

            const payments = Array.isArray(data.payments) ? data.payments : [];

            el.paymentProofList.innerHTML = "";

            if (el.historyCount) {
                el.historyCount.textContent = " (" + payments.length + ")";
            }

            if (payments.length === 0) {
                el.paymentProofList.appendChild(
                    makeTextMessage("No payment proofs uploaded yet.")
                );
                return;
            }

            payments.forEach(renderPaymentRecord);

        } catch (error) {
            const message = error instanceof TypeError
                ? "We couldn't reach the server. Check your connection and try again."
                : (error.message || "Unable to load payment history.");

            showHistoryError(message);
        }
    }

    function renderPaymentRecord(payment) {
        const record = document.createElement("div");
        record.className = "payment-record";

        const image = document.createElement("img");
        image.alt = "Proof of Payment";
        image.loading = "lazy";
        image.src = payment.image_url || "";

        const details = document.createElement("div");
        details.className = "payment-details";

        const date = document.createElement("p");
        date.textContent = "Date: " + (payment.date || "N/A");

        const time = document.createElement("p");
        time.textContent = "Time: " + (payment.time || "N/A");

        const status = payment.status || "Pending";
        const statusKey = String(status).toLowerCase().replace(/[^a-z0-9-]/g, "");
        const safeStatusKey = KNOWN_STATUSES.includes(statusKey) ? statusKey : "other";

        const statusLine = document.createElement("p");
        statusLine.textContent = "Status: ";

        const badge = document.createElement("span");
        badge.className = "status-badge status-" + safeStatusKey;
        badge.textContent = status;
        statusLine.appendChild(badge);

        details.appendChild(date);
        details.appendChild(time);
        details.appendChild(statusLine);

        image.addEventListener("error", function () {
            image.remove();
            record.insertBefore(
                makeTextMessage("Unable to display this payment image."),
                details
            );
        });

        record.appendChild(image);
        record.appendChild(details);
        el.paymentProofList.appendChild(record);
    }

    function showHistoryError(message) {
        if (!el.paymentProofList) {
            return;
        }

        if (el.historyCount) {
            el.historyCount.textContent = "";
        }

        el.paymentProofList.innerHTML = "";

        const container = document.createElement("div");
        container.className = "no-payments";

        const text = document.createElement("p");
        text.textContent = message;
        container.appendChild(text);

        const retry = document.createElement("button");
        retry.type = "button";
        retry.className = "btn btn-small";
        retry.textContent = "Try again";
        retry.addEventListener("click", loadPaymentHistory);
        container.appendChild(retry);

        el.paymentProofList.appendChild(container);
    }

    function makeTextMessage(message) {
        const p = document.createElement("p");
        p.className = "no-payments";
        p.textContent = message;
        return p;
    }
})();
