(function () {
  "use strict";

  const APP_CONFIG = window.APP_CONFIG || { csrfToken: "", user: { role: "staff", display_name: "" } };

  const state = {
    settings: {
      shop_name: "MZ Computer Solutions",
      shop_tagline: "Sales and Services Retail Store",
      whatsapp_country_code: "+60",
      default_paper_size: "A5",
    },
    currentView: "jobs",
    currentJob: null,
    lookupTimer: null,
    searchTimer: null,
    toastTimer: null,
  };

  function $(id) {
    return document.getElementById(id);
  }

  function escapeHtml(str) {
    return String(str == null ? "" : str)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;")
      .replace(/'/g, "&#39;");
  }

  function statusClass(status) {
    return "status-" + String(status || "").replace(/\s+/g, "-");
  }

  function showToast(message, type = "info") {
    const el = $("toast");
    el.textContent = message;
    el.className = "toast " + type;
    if (state.toastTimer) clearTimeout(state.toastTimer);
    state.toastTimer = setTimeout(() => {
      el.classList.add("hidden");
    }, 3500);
  }

  async function api(url, options = {}) {
    const headers = {
      "Content-Type": "application/json",
      "X-CSRF-Token": APP_CONFIG.csrfToken || "",
      ...(options.headers || {}),
    };
    const res = await fetch(url, { ...options, headers });
    if (res.status === 401) {
      window.location.href = "login.php";
      throw new Error("Please sign in again.");
    }
    const data = await res.json().catch(() => ({}));
    if (!res.ok) {
      throw new Error(data.error || "Request failed");
    }
    return data;
  }

  function digitsOnly(str) {
    return String(str || "").replace(/\D+/g, "");
  }

  function formatWhatsAppNumber(phone) {
    const d = digitsOnly(phone);
    const cc = digitsOnly(state.settings.whatsapp_country_code || "+60") || "60";
    if (!d) return "";
    if (d.startsWith("00")) return d.slice(2);
    if (d.startsWith(cc) && d.length >= cc.length + 7) return d;
    if (d.startsWith("0")) return cc + d.slice(1);
    return cc + d;
  }

  function buildWhatsAppMessage(job, isReminder = false) {
    const shop = state.settings.shop_name || "MZ Computer Solutions";
    if (isReminder) {
      return `Hello ${job.client_name}, this is ${shop}. Just following up on your ${job.device_model} (Job ${job.job_code}) completed about a week ago. Is everything working well? Please let us know if you need any assistance.`;
    }
    return `Hello ${job.client_name}, update from ${shop} for your ${job.device_model} (Job ${job.job_code}): Current status is ${job.status}.`;
  }

  function waWebUrl(waPhone, text) {
    if (!waPhone) return "#";
    return `https://web.whatsapp.com/send?phone=${encodeURIComponent(waPhone)}&text=${encodeURIComponent(text || "")}`;
  }

  function waDesktopUrl(waPhone, text) {
    if (!waPhone) return "#";
    return `whatsapp://send?phone=${encodeURIComponent(waPhone)}&text=${encodeURIComponent(text || "")}`;
  }

  function getCheckedAccessories(containerId) {
    return Array.from(document.querySelectorAll(`#${containerId} input[type="checkbox"]:checked`)).map(
      (cb) => cb.value
    );
  }

  function setCheckedAccessories(containerId, values) {
    const set = new Set(Array.isArray(values) ? values : []);
    document.querySelectorAll(`#${containerId} input[type="checkbox"]`).forEach((cb) => {
      cb.checked = set.has(cb.value);
    });
  }

  function switchView(viewName) {
    state.currentView = viewName;
    document.querySelectorAll(".view").forEach((v) => v.classList.remove("active"));
    const target = $(`view-${viewName}`);
    if (target) target.classList.add("active");

    document.querySelectorAll(".tab-btn[data-view]").forEach((btn) => {
      btn.classList.toggle("active", btn.dataset.view === viewName);
    });

    if (viewName === "jobs") {
      loadJobs();
    } else if (viewName === "new-job") {
      loadTechnicians();
      $("new-cc-label").textContent = state.settings.whatsapp_country_code || "+60";
      updateNewWaPreview();
    } else if (viewName === "settings") {
      populateSettingsForm();
      if (APP_CONFIG.user && APP_CONFIG.user.role === "admin") {
        $("staff-admin-section").classList.remove("hidden");
        loadStaffUsers();
      }
    }
  }

  // ---------- SETTINGS ----------
  async function loadSettings() {
    const s = await api("api.php?action=settings");
    state.settings = s;
    $("topbar-shop-name").textContent = s.shop_name || "MZ Computer Solutions";
    $("topbar-shop-tagline").textContent = s.shop_tagline || "Repair Job Tracker";
    $("new-cc-label").textContent = s.whatsapp_country_code || "+60";
    if (state.currentView === "settings") {
      populateSettingsForm();
    }
  }

  function populateSettingsForm() {
    const s = state.settings;
    $("set-shop-name").value = s.shop_name || "";
    $("set-shop-tagline").value = s.shop_tagline || "";
    $("set-shop-phone").value = s.shop_phone || "";
    $("set-cc").value = s.whatsapp_country_code || "+60";
    $("set-paper-size").value = s.default_paper_size || "A5";
    $("set-shop-address").value = s.shop_address || "";
    $("set-remark-no-refund").value = s.remark_no_refund || "";
    $("set-remark-storage").value = s.remark_storage || "";
    $("set-remark-extra").value = s.remark_extra || "";
    renderImagePreview("preview-signature", s.shop_signature_file, "No signature uploaded");
    renderImagePreview("preview-stamp", s.shop_stamp_file, "No stamp uploaded");
  }

  function renderImagePreview(containerId, filename, emptyText) {
    const box = $(containerId);
    if (filename) {
      box.innerHTML = `<img src="api.php?action=media&file=${encodeURIComponent(filename)}" alt="${escapeHtml(emptyText)}" />`;
    } else {
      box.innerHTML = `<span class="muted">${escapeHtml(emptyText)}</span>`;
    }
  }

  async function saveSettings(event) {
    event.preventDefault();
    try {
      const payload = {
        shop_name: $("set-shop-name").value.trim(),
        shop_tagline: $("set-shop-tagline").value.trim(),
        shop_phone: $("set-shop-phone").value.trim(),
        whatsapp_country_code: $("set-cc").value.trim() || "+60",
        default_paper_size: $("set-paper-size").value,
        shop_address: $("set-shop-address").value.trim(),
        remark_no_refund: $("set-remark-no-refund").value.trim(),
        remark_storage: $("set-remark-storage").value.trim(),
        remark_extra: $("set-remark-extra").value.trim(),
      };
      const updated = await api("api.php?action=settings_save", {
        method: "POST",
        body: JSON.stringify(payload),
      });
      state.settings = updated;
      $("topbar-shop-name").textContent = updated.shop_name || "MZ Computer Solutions";
      $("topbar-shop-tagline").textContent = updated.shop_tagline || "Repair Job Tracker";
      $("new-cc-label").textContent = updated.whatsapp_country_code || "+60";
      showToast("Shop settings saved.", "success");
    } catch (err) {
      showToast(err.message, "error");
    }
  }

  function handleImageUpload(kind, fileInput) {
    const file = fileInput.files && fileInput.files[0];
    if (!file) return;
    if (file.size > 5 * 1024 * 1024) {
      showToast("Image must be smaller than 5 MB.", "error");
      fileInput.value = "";
      return;
    }
    const reader = new FileReader();
    reader.onload = async () => {
      try {
        const res = await api("api.php?action=settings_upload", {
          method: "POST",
          body: JSON.stringify({ kind, data_url: reader.result }),
        });
        state.settings = res.settings;
        populateSettingsForm();
        showToast(kind === "signature" ? "Shop signature uploaded." : "Shop stamp uploaded.", "success");
      } catch (err) {
        showToast(err.message, "error");
      } finally {
        fileInput.value = "";
      }
    };
    reader.readAsDataURL(file);
  }

  async function clearShopImage(kind) {
    try {
      const res = await api("api.php?action=settings_clear_image", {
        method: "POST",
        body: JSON.stringify({ kind }),
      });
      state.settings = res.settings;
      populateSettingsForm();
      showToast(`Cleared shop ${kind} from jobsheet.`, "info");
    } catch (err) {
      showToast(err.message, "error");
    }
  }

  // ---------- STAFF ACCOUNTS (ADMIN) ----------
  async function loadStaffUsers() {
    try {
      const data = await api("api.php?action=users");
      renderStaffUsers(data.users || []);
    } catch (err) {
      showToast(err.message, "error");
    }
  }

  function renderStaffUsers(users) {
    $("staff-tbody").innerHTML = users
      .map(
        (u) => `
          <tr>
            <td><strong>${escapeHtml(u.username)}</strong></td>
            <td>${escapeHtml(u.display_name)}</td>
            <td><span class="status-badge">${escapeHtml(u.role)}</span></td>
            <td>${escapeHtml(u.created_at)}</td>
            <td>
              <button type="button" class="btn btn-small btn-secondary" data-reset-user="${u.id}" data-reset-name="${escapeHtml(u.username)}">Reset Password</button>
            </td>
          </tr>
        `
      )
      .join("");
  }

  async function createStaffUser(event) {
    event.preventDefault();
    try {
      const payload = {
        username: $("staff-username").value.trim(),
        display_name: $("staff-display-name").value.trim(),
        password: $("staff-password").value,
        role: $("staff-role").value,
      };
      const data = await api("api.php?action=users_create", {
        method: "POST",
        body: JSON.stringify(payload),
      });
      renderStaffUsers(data.users || []);
      $("create-staff-form").reset();
      showToast("Staff account created.", "success");
    } catch (err) {
      showToast(err.message, "error");
    }
  }

  async function resetStaffPassword(userId, username) {
    const nextPass = window.prompt(`Enter a new password (min 8 characters) for ${username}:`);
    if (!nextPass) return;
    if (nextPass.length < 8) {
      showToast("Password must be at least 8 characters.", "error");
      return;
    }
    try {
      await api("api.php?action=users_reset_password", {
        method: "POST",
        body: JSON.stringify({ user_id: Number(userId), password: nextPass }),
      });
      showToast(`Password updated for ${username}.`, "success");
    } catch (err) {
      showToast(err.message, "error");
    }
  }

  // ---------- TECHNICIANS DATALIST ----------
  async function loadTechnicians() {
    try {
      const data = await api("api.php?action=technicians");
      $("tech-list").innerHTML = (data.technicians || [])
        .map((t) => `<option value="${escapeHtml(t)}"></option>`)
        .join("");
    } catch (_err) {
      // ignore
    }
  }

  // ---------- JOBS LIST ----------
  async function loadJobs() {
    const q = $("search-input").value.trim();
    const status = $("status-filter").value;
    const remindersOnly = $("reminders-only").checked ? "1" : "0";
    const params = new URLSearchParams({ action: "jobs" });
    if (q) params.set("q", q);
    if (status && status !== "All") params.set("status", status);
    if (remindersOnly === "1") params.set("reminders", "1");

    try {
      const data = await api("api.php?" + params.toString());
      const counts = data.status_counts || {};
      $("stat-total").textContent = data.total_count || 0;
      $("stat-registered").textContent = counts["Registered"] || 0;
      $("stat-working").textContent = counts["Working"] || 0;
      $("stat-waiting").textContent = counts["Waiting for Approval"] || 0;
      $("stat-ready").textContent = counts["Ready"] || 0;
      $("stat-done").textContent = counts["Done"] || 0;
      $("stat-reminders-due").textContent = data.reminder_due_count || 0;

      const tbody = $("jobs-tbody");
      const jobs = data.jobs || [];
      if (!jobs.length) {
        tbody.innerHTML = `<tr><td colspan="7" class="empty-cell">No matching jobs found. Click <strong>+ New Job</strong> to register one.</td></tr>`;
        return;
      }

      tbody.innerHTML = jobs
        .map((j) => {
          const msg = buildWhatsAppMessage(j, j.reminder_status === "due");
          const waHref = waWebUrl(j.whatsapp_phone, msg);
          let reminderHtml = `<span class="muted small">-</span>`;
          if (j.reminder_status === "due") {
            reminderHtml = `<span class="reminder-pill reminder-due">Due now</span><div class="cell-sub">${escapeHtml(j.reminder_due_at)}</div>`;
          } else if (j.reminder_status === "scheduled") {
            reminderHtml = `<span class="reminder-pill reminder-scheduled">Scheduled</span><div class="cell-sub">${escapeHtml(j.reminder_due_at)}</div>`;
          } else if (j.reminder_status === "reminded") {
            reminderHtml = `<span class="reminder-pill reminder-reminded">Reminded</span><div class="cell-sub">${escapeHtml(j.reminded_at)}</div>`;
          }

          return `
            <tr>
              <td>
                <button type="button" class="job-code-link" data-open-job="${j.id}">${escapeHtml(j.job_code)}</button>
                <div class="cell-sub">${escapeHtml(j.received_by ? "By: " + j.received_by : "")}</div>
              </td>
              <td>
                <strong>${escapeHtml(j.client_name)}</strong>
                <div class="cell-sub">${escapeHtml(j.phone)}</div>
              </td>
              <td>
                <strong>${escapeHtml(j.device_model)}</strong>
                <div class="cell-sub">${escapeHtml(j.serial_number || "No serial")}</div>
              </td>
              <td><span class="status-badge ${statusClass(j.status)}">${escapeHtml(j.status)}</span></td>
              <td>
                <div>${escapeHtml(j.registered_at)}</div>
                <div class="cell-sub">${j.customer_updated_at ? "Cust upd: " + escapeHtml(j.customer_updated_at) : "Not updated yet"}</div>
              </td>
              <td>${reminderHtml}</td>
              <td>
                <div class="row-actions">
                  <button type="button" class="btn btn-small btn-secondary" data-open-job="${j.id}">Open</button>
                  <a class="btn btn-small btn-secondary" href="print.php?id=${j.id}" target="_blank" rel="noopener">Print</a>
                  <a class="btn btn-small btn-wa" href="${escapeHtml(waHref)}" target="_blank" rel="noopener">WA</a>
                </div>
              </td>
            </tr>
          `;
        })
        .join("");
    } catch (err) {
      showToast(err.message, "error");
    }
  }

  // ---------- NEW JOB + LIVE AUTOFILL ----------
  function updateNewWaPreview() {
    const phone = $("new-phone").value.trim();
    const waPhone = formatWhatsAppNumber(phone);
    const name = $("new-client-name").value.trim() || "Customer";
    const model = $("new-device-model").value.trim() || "device";
    const text = `Hello ${name}, this is ${state.settings.shop_name || "MZ Computer Solutions"} regarding your ${model}.`;
    const webBtn = $("new-wa-web");
    const deskBtn = $("new-wa-desktop");

    if (digitsOnly(phone).length >= 6 && waPhone) {
      webBtn.href = waWebUrl(waPhone, text);
      deskBtn.href = waDesktopUrl(waPhone, text);
      webBtn.classList.remove("disabled");
      deskBtn.classList.remove("disabled");
    } else {
      webBtn.href = "#";
      deskBtn.href = "#";
      webBtn.classList.add("disabled");
      deskBtn.classList.add("disabled");
    }
  }

  function scheduleLookup() {
    if (state.lookupTimer) clearTimeout(state.lookupTimer);
    state.lookupTimer = setTimeout(runLookup, 280);
  }

  async function runLookup() {
    const phone = $("new-phone").value.trim();
    const serial = $("new-serial").value.trim();
    if (digitsOnly(phone).length < 6 && serial.length < 3) {
      $("customer-match-banner").classList.add("hidden");
      $("device-match-banner").classList.add("hidden");
      $("new-past-jobs-wrap").classList.add("hidden");
      return;
    }

    try {
      const qs = new URLSearchParams({ action: "lookup" });
      if (phone) qs.set("phone", phone);
      if (serial) qs.set("serial", serial);
      const data = await api("api.php?" + qs.toString());

      const custBanner = $("customer-match-banner");
      if (data.customer_match) {
        const cm = data.customer_match;
        custBanner.innerHTML = `Existing customer found: <strong>${escapeHtml(cm.client_name)}</strong> (${escapeHtml(cm.phone)}) — ${cm.job_count} previous job(s). Auto-filled client name. New job will start as <strong>Registered</strong>.`;
        custBanner.classList.remove("hidden");
        if (!$("new-client-name").value.trim()) {
          $("new-client-name").value = cm.client_name;
        }
      } else {
        custBanner.classList.add("hidden");
      }

      const devBanner = $("device-match-banner");
      if (data.device_match) {
        const dm = data.device_match;
        devBanner.innerHTML = `Existing device found: <strong>${escapeHtml(dm.device_model)}</strong> (S/N: ${escapeHtml(dm.serial_number)}) — ${dm.job_count} previous job(s). Auto-filled device model.`;
        devBanner.classList.remove("hidden");
        if (!$("new-device-model").value.trim()) {
          $("new-device-model").value = dm.device_model;
        }
        if (!$("new-client-name").value.trim() && dm.client_name) {
          $("new-client-name").value = dm.client_name;
        }
      } else {
        devBanner.classList.add("hidden");
      }

      renderPastJobsList("new-past-jobs-wrap", "new-past-jobs-list", data.past_jobs || []);
      updateNewWaPreview();
    } catch (_err) {
      // ignore
    }
  }

  function renderPastJobsList(wrapId, listId, pastJobs) {
    const wrap = $(wrapId);
    const list = $(listId);
    if (!pastJobs.length) {
      wrap.classList.add("hidden");
      list.innerHTML = "";
      return;
    }
    wrap.classList.remove("hidden");
    list.innerHTML = pastJobs
      .map(
        (pj) => `
          <div class="past-job-item">
            <div>
              <button type="button" class="job-code-link" data-open-job="${pj.id}">${escapeHtml(pj.job_code)}</button>
              — ${escapeHtml(pj.device_model)} (${escapeHtml(pj.serial_number || "No S/N")})
              <div class="cell-sub">${escapeHtml(pj.problem.slice(0, 90))}${pj.problem.length > 90 ? "..." : ""}</div>
            </div>
            <div>
              <span class="status-badge ${statusClass(pj.status)}">${escapeHtml(pj.status)}</span>
              <div class="cell-sub">${escapeHtml(pj.registered_at)}</div>
            </div>
          </div>
        `
      )
      .join("");
  }

  async function submitNewJob(event) {
    event.preventDefault();
    try {
      const payload = {
        client_name: $("new-client-name").value.trim(),
        phone: $("new-phone").value.trim(),
        device_model: $("new-device-model").value.trim(),
        serial_number: $("new-serial").value.trim(),
        accessories: getCheckedAccessories("new-accessories"),
        accessories_other: $("new-accessories-other").value.trim(),
        problem: $("new-problem").value.trim(),
        device_password: $("new-password").value,
        received_by: $("new-received-by").value.trim(),
        notes: $("new-notes").value.trim(),
      };
      const data = await api("api.php?action=job_create", {
        method: "POST",
        body: JSON.stringify(payload),
      });
      resetNewJobForm();
      showToast(`Job ${data.job.job_code} registered!`, "success");
      openJobDetail(data.job.id);
    } catch (err) {
      showToast(err.message, "error");
    }
  }

  function resetNewJobForm() {
    $("new-job-form").reset();
    $("new-received-by").value = (APP_CONFIG.user && APP_CONFIG.user.display_name) || "";
    $("customer-match-banner").classList.add("hidden");
    $("device-match-banner").classList.add("hidden");
    $("new-past-jobs-wrap").classList.add("hidden");
    updateNewWaPreview();
  }

  // ---------- JOB DETAIL ----------
  async function openJobDetail(jobId) {
    try {
      await loadTechnicians();
      const data = await api(`api.php?action=job_get&id=${encodeURIComponent(jobId)}`);
      state.currentJob = data.job;
      renderJobDetail(data);
      switchView("detail");
    } catch (err) {
      showToast(err.message, "error");
    }
  }

  function renderJobDetail(data) {
    const job = data.job;
    $("detail-job-code").textContent = job.job_code;
    const badge = $("detail-status-badge");
    badge.textContent = job.status;
    badge.className = "status-badge " + statusClass(job.status);
    $("detail-registered-meta").textContent = `Registered: ${job.registered_at}${job.received_by ? "  |  Received by: " + job.received_by : ""}`;

    $("edit-status").value = job.status;
    $("edit-status-note").value = "";
    $("edit-client-name").value = job.client_name;
    $("edit-phone").value = job.phone;
    $("edit-device-model").value = job.device_model;
    $("edit-serial").value = job.serial_number || "";
    setCheckedAccessories("edit-accessories", job.accessories || []);
    $("edit-accessories-other").value = job.accessories_other || "";
    $("edit-problem").value = job.problem;
    $("edit-password").value = job.device_password || "";
    $("edit-received-by").value = job.received_by || "";
    $("edit-notes").value = job.notes || "";

    const waMsg = buildWhatsAppMessage(job, false);
    const waRemMsg = buildWhatsAppMessage(job, true);
    $("detail-wa-number").textContent = "+" + job.whatsapp_phone;
    $("detail-wa-web").href = waWebUrl(job.whatsapp_phone, waMsg);
    $("detail-wa-desktop").href = waDesktopUrl(job.whatsapp_phone, waMsg);

    const waRemBtn = $("detail-wa-reminder");
    const markRemBtn = $("btn-mark-reminded");
    const remBanner = $("detail-reminder-banner");

    if (job.status === "Done" && job.reminder_due_at) {
      waRemBtn.href = waWebUrl(job.whatsapp_phone, waRemMsg);
      waRemBtn.classList.remove("hidden");
      if (job.reminder_status === "reminded") {
        markRemBtn.classList.add("hidden");
        remBanner.className = "reminder-banner reminded";
        remBanner.textContent = `1-week follow-up reminder completed on ${job.reminded_at}. (Due date was ${job.reminder_due_at}.)`;
      } else if (job.reminder_status === "due") {
        markRemBtn.classList.remove("hidden");
        remBanner.className = "reminder-banner due";
        remBanner.innerHTML = `<strong>1-Week Reminder Due!</strong> This job was marked Done on ${escapeHtml(job.done_at)}. Please follow up with the customer (due ${escapeHtml(job.reminder_due_at)}).`;
      } else {
        markRemBtn.classList.remove("hidden");
        remBanner.className = "reminder-banner";
        remBanner.innerHTML = `<strong>1-Week Reminder Scheduled:</strong> Follow up with the customer on <strong>${escapeHtml(job.reminder_due_at)}</strong>.`;
      }
    } else {
      waRemBtn.classList.add("hidden");
      markRemBtn.classList.add("hidden");
      remBanner.className = "reminder-banner hidden";
    }

    const tsRows = [
      ["Registered", job.registered_at, true],
      ["Working", job.working_at, true],
      ["Waiting for Approval", job.waiting_approval_at, false],
      ["Ready", job.ready_at, true],
      ["Done", job.done_at, true],
      ["Cancelled", job.cancelled_at, false],
      ["Disposal", job.disposal_at, false],
      ["Customer Updated", job.customer_updated_at, true],
      ["1-Week Reminder Due", job.reminder_due_at, false],
      ["Customer Reminded", job.reminded_at, false],
    ];
    $("detail-timestamps").innerHTML = tsRows
      .filter(([, val, always]) => always || Boolean(val))
      .map(([label, val]) => `<dt>${escapeHtml(label)}</dt><dd>${escapeHtml(val || "-")}</dd>`)
      .join("");

    const logs = [];
    (data.status_logs || []).forEach((l) => {
      logs.push({ time: l.created_at, title: `Status → ${l.status}`, note: l.note });
    });
    (data.update_logs || []).forEach((l) => {
      const label = l.kind === "reminder" ? "1-Week Reminder" : "Customer Updated";
      logs.push({ time: l.created_at, title: `${label} (${l.channel || "Manual"})`, note: l.note });
    });
    logs.sort((a, b) => (a.time < b.time ? 1 : -1));
    $("detail-logs").innerHTML = logs.length
      ? logs
          .map(
            (l) => `
              <div class="log-item">
                <div><strong>${escapeHtml(l.title)}</strong></div>
                <div>${escapeHtml(l.note || "")}</div>
                <div class="log-time">${escapeHtml(l.time)}</div>
              </div>
            `
          )
          .join("")
      : `<div class="muted small">No logs yet.</div>`;

    renderPastJobsList("detail-past-jobs-card", "detail-past-jobs-list", data.past_jobs || []);
  }

  async function saveJobChanges(event, forcedStatus = null) {
    if (event) event.preventDefault();
    if (!state.currentJob) return;
    try {
      const payload = {
        client_name: $("edit-client-name").value.trim(),
        phone: $("edit-phone").value.trim(),
        device_model: $("edit-device-model").value.trim(),
        serial_number: $("edit-serial").value.trim(),
        accessories: getCheckedAccessories("edit-accessories"),
        accessories_other: $("edit-accessories-other").value.trim(),
        problem: $("edit-problem").value.trim(),
        device_password: $("edit-password").value,
        received_by: $("edit-received-by").value.trim(),
        notes: $("edit-notes").value.trim(),
        status: forcedStatus || $("edit-status").value,
        status_note: $("edit-status-note").value.trim(),
      };
      await api(`api.php?action=job_update&id=${encodeURIComponent(state.currentJob.id)}`, {
        method: "POST",
        body: JSON.stringify(payload),
      });
      showToast(forcedStatus ? `Status updated to ${forcedStatus}.` : "Job updated.", "success");
      const refreshed = await api(`api.php?action=job_get&id=${encodeURIComponent(state.currentJob.id)}`);
      state.currentJob = refreshed.job;
      renderJobDetail(refreshed);
    } catch (err) {
      showToast(err.message, "error");
    }
  }

  async function markCustomerUpdated() {
    if (!state.currentJob) return;
    try {
      const note = $("customer-update-note").value.trim();
      await api(`api.php?action=job_customer_update&id=${encodeURIComponent(state.currentJob.id)}`, {
        method: "POST",
        body: JSON.stringify({ channel: "WhatsApp / Call", note }),
      });
      $("customer-update-note").value = "";
      showToast("Customer update timestamp recorded.", "success");
      const refreshed = await api(`api.php?action=job_get&id=${encodeURIComponent(state.currentJob.id)}`);
      state.currentJob = refreshed.job;
      renderJobDetail(refreshed);
    } catch (err) {
      showToast(err.message, "error");
    }
  }

  async function markCustomerReminded() {
    if (!state.currentJob) return;
    try {
      const note = $("customer-update-note").value.trim();
      await api(`api.php?action=job_mark_reminded&id=${encodeURIComponent(state.currentJob.id)}`, {
        method: "POST",
        body: JSON.stringify({ channel: "WhatsApp", note }),
      });
      $("customer-update-note").value = "";
      showToast("1-week reminder marked as sent.", "success");
      const refreshed = await api(`api.php?action=job_get&id=${encodeURIComponent(state.currentJob.id)}`);
      state.currentJob = refreshed.job;
      renderJobDetail(refreshed);
    } catch (err) {
      showToast(err.message, "error");
    }
  }

  function openPrintPage() {
    if (!state.currentJob) return;
    const size = state.settings.default_paper_size || "A5";
    window.open(`print.php?id=${state.currentJob.id}&size=${encodeURIComponent(size)}`, "_blank", "noopener");
  }

  function bindEvents() {
    document.querySelectorAll(".tab-btn[data-view]").forEach((btn) => {
      btn.addEventListener("click", () => switchView(btn.dataset.view));
    });
    document.querySelectorAll("[data-view-jump]").forEach((btn) => {
      btn.addEventListener("click", () => switchView(btn.dataset.viewJump));
    });
    $("btn-go-new-job").addEventListener("click", () => switchView("new-job"));

    $("search-input").addEventListener("input", () => {
      if (state.searchTimer) clearTimeout(state.searchTimer);
      state.searchTimer = setTimeout(loadJobs, 200);
    });
    $("status-filter").addEventListener("change", () => {
      $("reminders-only").checked = false;
      loadJobs();
    });
    $("reminders-only").addEventListener("change", loadJobs);

    document.querySelectorAll(".stat-card[data-filter]").forEach((card) => {
      card.addEventListener("click", () => {
        $("status-filter").value = card.dataset.filter;
        $("reminders-only").checked = false;
        loadJobs();
      });
    });
    $("stat-reminder-card").addEventListener("click", () => {
      $("status-filter").value = "Done";
      $("reminders-only").checked = true;
      loadJobs();
    });

    document.body.addEventListener("click", (e) => {
      const openBtn = e.target.closest("[data-open-job]");
      if (openBtn) {
        openJobDetail(openBtn.dataset.openJob);
      }
      const resetBtn = e.target.closest("[data-reset-user]");
      if (resetBtn) {
        resetStaffPassword(resetBtn.dataset.resetUser, resetBtn.dataset.resetName);
      }
    });

    $("new-phone").addEventListener("input", () => {
      updateNewWaPreview();
      scheduleLookup();
    });
    $("new-serial").addEventListener("input", scheduleLookup);
    $("new-client-name").addEventListener("input", updateNewWaPreview);
    $("new-device-model").addEventListener("input", updateNewWaPreview);
    $("new-job-form").addEventListener("submit", submitNewJob);
    $("btn-reset-new-job").addEventListener("click", resetNewJobForm);

    $("edit-job-form").addEventListener("submit", (e) => saveJobChanges(e, null));
    document.querySelectorAll("[data-quick-status]").forEach((btn) => {
      btn.addEventListener("click", () => saveJobChanges(null, btn.dataset.quickStatus));
    });
    $("btn-mark-updated").addEventListener("click", markCustomerUpdated);
    $("btn-mark-reminded").addEventListener("click", markCustomerReminded);
    $("btn-detail-print").addEventListener("click", openPrintPage);
    $("btn-detail-print-bottom").addEventListener("click", openPrintPage);

    $("settings-form").addEventListener("submit", saveSettings);
    $("upload-signature").addEventListener("change", (e) => handleImageUpload("signature", e.target));
    $("upload-stamp").addEventListener("change", (e) => handleImageUpload("stamp", e.target));
    $("clear-signature").addEventListener("click", () => clearShopImage("signature"));
    $("clear-stamp").addEventListener("click", () => clearShopImage("stamp"));

    const createStaffForm = $("create-staff-form");
    if (createStaffForm) {
      createStaffForm.addEventListener("submit", createStaffUser);
    }
  }

  async function init() {
    bindEvents();
    await loadSettings();
    await loadJobs();
  }

  init();
})();
