<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_page_login();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Print Jobsheet — MZ Computer Solutions</title>
  <link rel="stylesheet" href="print.css" />
  <style id="dynamic-page-style"></style>
</head>
<body>
  <div class="print-toolbar no-print">
    <div class="toolbar-left">
      <strong>Jobsheet Preview</strong>
      <label>
        Paper Size:
        <select id="paper-size-select">
          <option value="A5">A5 (148 × 210 mm)</option>
          <option value="A4">A4 (210 × 297 mm)</option>
          <option value="Letter">Letter (8.5 × 11 in)</option>
          <option value="Statement">Half-Letter / Statement (5.5 × 8.5 in)</option>
        </select>
      </label>
      <span class="toolbar-hint">Ink-tank / DeskJet friendly layout (clean dark borders, low ink usage).</span>
    </div>
    <div class="toolbar-right">
      <button type="button" id="btn-print-now" class="btn-primary">Print Jobsheet</button>
      <button type="button" id="btn-close-tab" class="btn-secondary">Back / Close</button>
    </div>
  </div>

  <div id="print-error" class="print-error no-print hidden"></div>

  <article id="sheet" class="sheet size-A5">
    <header class="sheet-header">
      <div class="shop-info">
        <h1 id="p-shop-name">MZ Computer Solutions</h1>
        <p id="p-shop-tagline" class="tagline">Sales and Services Retail Store</p>
        <p id="p-shop-contact" class="contact"></p>
      </div>
      <div class="job-meta-box">
        <div class="doc-title">REPAIR JOBSHEET</div>
        <div class="job-code" id="p-job-code">MZ-0000-0000</div>
        <div class="job-status-line">Status: <strong id="p-status">Registered</strong></div>
      </div>
    </header>

    <section class="grid-two">
      <div class="box">
        <h2>Client Information</h2>
        <div class="kv"><span>Name</span><strong id="p-client-name">-</strong></div>
        <div class="kv"><span>Phone</span><strong id="p-phone">-</strong></div>
      </div>
      <div class="box">
        <h2>Device Information</h2>
        <div class="kv"><span>Model</span><strong id="p-device-model">-</strong></div>
        <div class="kv"><span>Serial No.</span><strong id="p-serial">-</strong></div>
      </div>
    </section>

    <section class="box">
      <h2>Accessories Received</h2>
      <p id="p-accessories" class="body-text">-</p>
    </section>

    <section class="box">
      <h2>Problem Reported</h2>
      <p id="p-problem" class="body-text preserve-lines">-</p>
      <div class="inline-meta-row">
        <div><strong>Device Password:</strong> <span id="p-password">-</span></div>
        <div><strong>Received By:</strong> <span id="p-received-by">-</span></div>
      </div>
    </section>

    <section class="box" id="p-notes-box">
      <h2>Notes</h2>
      <p id="p-notes" class="body-text preserve-lines">-</p>
    </section>

    <section class="box">
      <h2>Job Timestamps</h2>
      <div class="ts-grid" id="p-timestamps"></div>
    </section>

    <section class="box remarks-box">
      <h2>Important Remarks</h2>
      <ul id="p-remarks-list"></ul>
    </section>

    <section class="signatures-grid">
      <div class="sig-box">
        <div class="sig-title">Shop Signature &amp; Stamp</div>
        <div class="sig-area shop-sig-area">
          <img id="p-shop-signature" class="sig-img hidden" alt="Shop Signature" />
          <img id="p-shop-stamp" class="stamp-img hidden" alt="Shop Stamp" />
          <span id="p-shop-sig-placeholder" class="sig-placeholder">(No image uploaded in Shop Settings)</span>
        </div>
        <div class="sig-line">
          <span id="p-sig-shop-label">MZ Computer Solutions</span>
        </div>
      </div>

      <div class="sig-box">
        <div class="sig-title">Client Signature &amp; Stamp</div>
        <div class="sig-area client-sig-area"></div>
        <div class="sig-line">
          <span>Client Name &amp; Signature / Date</span>
        </div>
      </div>
    </section>

    <footer class="sheet-footer">
      <span id="p-printed-at">Printed: -</span>
      <span>Please keep this jobsheet for device collection.</span>
    </footer>
  </article>

  <script>
    (function () {
      const params = new URLSearchParams(window.location.search);
      const jobId = params.get("id");
      const sizeSelect = document.getElementById("paper-size-select");
      const sheet = document.getElementById("sheet");
      const dynamicPageStyle = document.getElementById("dynamic-page-style");

      const PAPER_CSS = {
        A5: "@page { size: A5 portrait; margin: 7mm; }",
        A4: "@page { size: A4 portrait; margin: 12mm; }",
        Letter: "@page { size: letter portrait; margin: 12mm; }",
        Statement: "@page { size: 5.5in 8.5in portrait; margin: 7mm; }",
      };

      function applyPaperSize(size) {
        const chosen = PAPER_CSS[size] ? size : "A5";
        sizeSelect.value = chosen;
        sheet.className = "sheet size-" + chosen;
        dynamicPageStyle.textContent = PAPER_CSS[chosen];
      }

      sizeSelect.addEventListener("change", () => applyPaperSize(sizeSelect.value));
      document.getElementById("btn-print-now").addEventListener("click", () => window.print());
      document.getElementById("btn-close-tab").addEventListener("click", () => {
        if (window.opener) {
          window.close();
        } else {
          window.location.href = "index.php";
        }
      });

      function showError(msg) {
        const el = document.getElementById("print-error");
        el.textContent = msg;
        el.classList.remove("hidden");
        sheet.classList.add("hidden");
      }

      function addTsItem(container, label, value) {
        const div = document.createElement("div");
        div.className = "ts-item";
        const strong = document.createElement("span");
        strong.className = "ts-label";
        strong.textContent = label + ":";
        const val = document.createElement("span");
        val.className = "ts-val";
        val.textContent = value || "-";
        div.appendChild(strong);
        div.appendChild(val);
        container.appendChild(div);
      }

      async function loadPrintData() {
        if (!jobId) {
          showError("Missing job ID in URL.");
          return;
        }
        try {
          const [settingsRes, jobRes] = await Promise.all([
            fetch("api.php?action=settings"),
            fetch("api.php?action=job_get&id=" + encodeURIComponent(jobId)),
          ]);
          if (settingsRes.status === 401 || jobRes.status === 401) {
            window.location.href = "login.php";
            return;
          }
          if (!jobRes.ok) {
            throw new Error("Could not load job record.");
          }
          const settings = await settingsRes.json();
          const data = await jobRes.json();
          const job = data.job;

          applyPaperSize(params.get("size") || settings.default_paper_size || "A5");
          document.title = "Jobsheet " + job.job_code + " — " + (settings.shop_name || "MZ Computer Solutions");

          document.getElementById("p-shop-name").textContent = settings.shop_name || "MZ Computer Solutions";
          document.getElementById("p-sig-shop-label").textContent = settings.shop_name || "MZ Computer Solutions";
          document.getElementById("p-shop-tagline").textContent = settings.shop_tagline || "";

          const contactParts = [];
          if (settings.shop_address) contactParts.push(settings.shop_address);
          if (settings.shop_phone) contactParts.push("Tel: " + settings.shop_phone);
          document.getElementById("p-shop-contact").textContent = contactParts.join("  |  ");

          document.getElementById("p-job-code").textContent = job.job_code;
          document.getElementById("p-status").textContent = job.status;
          document.getElementById("p-client-name").textContent = job.client_name;
          document.getElementById("p-phone").textContent = job.phone;
          document.getElementById("p-device-model").textContent = job.device_model;
          document.getElementById("p-serial").textContent = job.serial_number || "-";

          const acc = Array.isArray(job.accessories) ? [...job.accessories] : [];
          if (job.accessories_other) acc.push(job.accessories_other);
          document.getElementById("p-accessories").textContent = acc.length ? acc.join(", ") : "None / Device only";

          document.getElementById("p-problem").textContent = job.problem;
          document.getElementById("p-password").textContent = job.device_password ? job.device_password : "N/A";
          document.getElementById("p-received-by").textContent = job.received_by || "-";

          const notesBox = document.getElementById("p-notes-box");
          if (job.notes && job.notes.trim()) {
            document.getElementById("p-notes").textContent = job.notes;
          } else {
            notesBox.classList.add("hidden");
          }

          const tsWrap = document.getElementById("p-timestamps");
          tsWrap.innerHTML = "";
          addTsItem(tsWrap, "Registered", job.registered_at);
          addTsItem(tsWrap, "Working", job.working_at);
          if (job.waiting_approval_at) addTsItem(tsWrap, "Waiting Approval", job.waiting_approval_at);
          addTsItem(tsWrap, "Ready", job.ready_at);
          addTsItem(tsWrap, "Done", job.done_at);
          if (job.cancelled_at) addTsItem(tsWrap, "Cancelled", job.cancelled_at);
          if (job.disposal_at) addTsItem(tsWrap, "Disposal", job.disposal_at);
          addTsItem(tsWrap, "Customer Updated", job.customer_updated_at);
          if (job.reminder_due_at) {
            addTsItem(tsWrap, "1-Week Reminder", job.reminder_due_at + (job.reminded_at ? " (Sent)" : ""));
          }

          const remarksList = document.getElementById("p-remarks-list");
          remarksList.innerHTML = "";
          const remarkTexts = [
            settings.remark_no_refund || "No refund after payment is completed.",
            settings.remark_storage || "Completed devices are kept in the shop for up to 3 months only.",
          ];
          if (settings.remark_extra && settings.remark_extra.trim()) {
            remarkTexts.push(settings.remark_extra.trim());
          }
          remarkTexts.forEach((txt) => {
            const li = document.createElement("li");
            li.textContent = txt;
            remarksList.appendChild(li);
          });

          const sigImg = document.getElementById("p-shop-signature");
          const stampImg = document.getElementById("p-shop-stamp");
          const sigPlaceholder = document.getElementById("p-shop-sig-placeholder");
          let hasAnyImage = false;
          if (settings.shop_signature_file) {
            sigImg.src = "api.php?action=media&file=" + encodeURIComponent(settings.shop_signature_file);
            sigImg.classList.remove("hidden");
            hasAnyImage = true;
          }
          if (settings.shop_stamp_file) {
            stampImg.src = "api.php?action=media&file=" + encodeURIComponent(settings.shop_stamp_file);
            stampImg.classList.remove("hidden");
            hasAnyImage = true;
          }
          if (hasAnyImage) {
            sigPlaceholder.classList.add("hidden");
          }

          const now = new Date();
          const pad = (n) => String(n).padStart(2, "0");
          const printedStr =
            now.getFullYear() + "-" + pad(now.getMonth() + 1) + "-" + pad(now.getDate()) + " " +
            pad(now.getHours()) + ":" + pad(now.getMinutes()) + ":" + pad(now.getSeconds());
          document.getElementById("p-printed-at").textContent = "Printed: " + printedStr;
        } catch (err) {
          showError(err.message || "Failed to load print view.");
        }
      }

      loadPrintData();
    })();
  </script>
</body>
</html>
