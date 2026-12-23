<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
$currentUser = require_page_login();
$csrfToken = get_csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>MZ Computer Solutions — Repair Job Tracker</title>
  <link rel="stylesheet" href="styles.css" />
</head>
<body>
  <header class="topbar">
    <div class="brand">
      <div class="brand-badge">MZ</div>
      <div>
        <h1 id="topbar-shop-name">MZ Computer Solutions</h1>
        <p id="topbar-shop-tagline">Repair Job Tracker</p>
      </div>
    </div>
    <nav class="nav-tabs" aria-label="Main navigation">
      <button type="button" class="tab-btn active" data-view="jobs">Jobs</button>
      <button type="button" class="tab-btn" data-view="new-job">+ New Job</button>
      <button type="button" class="tab-btn" data-view="settings">Shop Settings</button>
      <span class="user-pill" title="Signed in as <?php echo h((string) $currentUser['username']); ?>">
        <?php echo h((string) $currentUser['display_name']); ?> (<?php echo h((string) $currentUser['role']); ?>)
      </span>
      <a href="logout.php" class="tab-btn logout-link">Logout</a>
    </nav>
  </header>

  <main class="container">
    <div id="toast" class="toast hidden" role="status" aria-live="polite"></div>

    <!-- VIEW: JOBS LIST -->
    <section id="view-jobs" class="view active">
      <div class="stats-grid" id="stats-grid">
        <button type="button" class="stat-card" data-filter="All">
          <span class="stat-label">Total Jobs</span>
          <strong id="stat-total">0</strong>
        </button>
        <button type="button" class="stat-card" data-filter="Registered">
          <span class="stat-label">Registered</span>
          <strong id="stat-registered">0</strong>
        </button>
        <button type="button" class="stat-card" data-filter="Working">
          <span class="stat-label">Working</span>
          <strong id="stat-working">0</strong>
        </button>
        <button type="button" class="stat-card" data-filter="Waiting for Approval">
          <span class="stat-label">Waiting Approval</span>
          <strong id="stat-waiting">0</strong>
        </button>
        <button type="button" class="stat-card" data-filter="Ready">
          <span class="stat-label">Ready</span>
          <strong id="stat-ready">0</strong>
        </button>
        <button type="button" class="stat-card" data-filter="Done">
          <span class="stat-label">Done</span>
          <strong id="stat-done">0</strong>
        </button>
        <button type="button" class="stat-card stat-reminder" id="stat-reminder-card">
          <span class="stat-label">1-Week Reminders Due</span>
          <strong id="stat-reminders-due">0</strong>
        </button>
      </div>

      <div class="panel">
        <div class="toolbar">
          <input
            type="search"
            id="search-input"
            class="search-input"
            placeholder="Search by Job ID, client name, phone, device, serial number, or technician..."
          />
          <select id="status-filter" aria-label="Filter by status">
            <option value="All">All Statuses</option>
            <option value="Registered">Registered</option>
            <option value="Working">Working</option>
            <option value="Waiting for Approval">Waiting for Approval</option>
            <option value="Ready">Ready</option>
            <option value="Done">Done</option>
            <option value="Cancelled">Cancelled</option>
            <option value="Disposal">Disposal</option>
          </select>
          <label class="checkbox-inline">
            <input type="checkbox" id="reminders-only" />
            <span>1-week reminders only</span>
          </label>
          <button type="button" class="btn btn-primary" id="btn-go-new-job">+ New Job</button>
        </div>

        <div class="table-wrap">
          <table class="jobs-table">
            <thead>
              <tr>
                <th>Job ID</th>
                <th>Client &amp; Phone</th>
                <th>Device &amp; Serial</th>
                <th>Status</th>
                <th>Registered / Updated</th>
                <th>Reminder</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody id="jobs-tbody">
              <tr>
                <td colspan="7" class="empty-cell">Loading jobs...</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </section>

    <!-- VIEW: NEW JOB -->
    <section id="view-new-job" class="view">
      <div class="panel">
        <div class="panel-header">
          <div>
            <h2>Register New Repair Job</h2>
            <p class="muted">Staff intake form. Entering an existing phone number or serial number automatically fills saved info, and starts a new job with status <strong>Registered</strong>.</p>
          </div>
          <button type="button" class="btn btn-secondary" data-view-jump="jobs">Back to Jobs</button>
        </div>

        <form id="new-job-form" autocomplete="off">
          <div class="form-section">
            <h3>1. Client Information</h3>
            <div class="form-grid">
              <label>
                <span>Phone Number *</span>
                <input type="tel" id="new-phone" required placeholder="e.g. 012-3456789" />
                <small class="hint">Checks existing customer automatically. WhatsApp uses country code <strong id="new-cc-label">+60</strong>.</small>
              </label>
              <label>
                <span>Client Name *</span>
                <input type="text" id="new-client-name" required placeholder="e.g. Test Client Name" />
              </label>
            </div>
            <div id="customer-match-banner" class="match-banner hidden"></div>
            <div class="wa-preview-row" id="new-wa-row">
              <span class="muted">Quick WhatsApp check:</span>
              <a id="new-wa-web" href="#" target="_blank" rel="noopener" class="btn btn-small btn-wa disabled">WhatsApp Web</a>
              <a id="new-wa-desktop" href="#" class="btn btn-small btn-wa-outline disabled">WhatsApp Desktop</a>
            </div>
          </div>

          <div class="form-section">
            <h3>2. Device Information &amp; Accessories</h3>
            <div class="form-grid">
              <label>
                <span>Serial Number</span>
                <input type="text" id="new-serial" placeholder="e.g. SN-NB14-00123" />
                <small class="hint">Checks existing device history automatically.</small>
              </label>
              <label>
                <span>Device Model *</span>
                <input type="text" id="new-device-model" required placeholder="e.g. Nusa Book 14 (i5 / 16GB)" />
              </label>
            </div>
            <div id="device-match-banner" class="match-banner hidden"></div>

            <div class="accessories-block">
              <span class="field-label">Accessories Received</span>
              <div class="checkbox-group" id="new-accessories">
                <label class="chip-check"><input type="checkbox" value="Bag" /><span>Bag</span></label>
                <label class="chip-check"><input type="checkbox" value="Adapter / Charger" /><span>Adapter / Charger</span></label>
                <label class="chip-check"><input type="checkbox" value="Power Cord" /><span>Power Cord</span></label>
                <label class="chip-check"><input type="checkbox" value="Dongle" /><span>Dongle</span></label>
                <label class="chip-check"><input type="checkbox" value="Mouse" /><span>Mouse</span></label>
              </div>
              <label class="mt-sm">
                <span>Other Accessories (optional)</span>
                <input type="text" id="new-accessories-other" placeholder="e.g. USB hub, stylus, HDMI cable" />
              </label>
            </div>
          </div>

          <div class="form-section">
            <h3>3. Problem &amp; Intake Details</h3>
            <label>
              <span>Problem with the Device *</span>
              <textarea id="new-problem" rows="3" required placeholder="Describe the issue reported by the client..."></textarea>
            </label>
            <div class="form-grid mt-sm">
              <label>
                <span>Device Password (if available — shown visibly)</span>
                <input type="text" id="new-password" placeholder="e.g. 1234 / none" />
              </label>
              <label>
                <span>Received By (Technician)</span>
                <input type="text" id="new-received-by" list="tech-list" value="<?php echo h((string) $currentUser['display_name']); ?>" />
              </label>
            </div>
            <label class="mt-sm">
              <span>Internal Notes (optional)</span>
              <textarea id="new-notes" rows="2" placeholder="Any extra remarks about scratches, stickers, battery condition, etc."></textarea>
            </label>
          </div>

          <div id="new-past-jobs-wrap" class="past-jobs-box hidden">
            <h3>Previous Jobs for This Customer / Device</h3>
            <div id="new-past-jobs-list"></div>
          </div>

          <div class="form-actions">
            <button type="submit" class="btn btn-primary btn-lg">Save Job &amp; Open Record</button>
            <button type="button" class="btn btn-secondary" id="btn-reset-new-job">Clear Form</button>
          </div>
        </form>
      </div>
    </section>

    <!-- VIEW: JOB DETAIL -->
    <section id="view-detail" class="view">
      <div class="panel">
        <div class="panel-header">
          <div>
            <div class="detail-title-row">
              <h2 id="detail-job-code">MZ-0000-0000</h2>
              <span id="detail-status-badge" class="status-badge">Registered</span>
            </div>
            <p class="muted" id="detail-registered-meta">Registered: -</p>
          </div>
          <div class="header-actions">
            <button type="button" class="btn btn-primary" id="btn-detail-print">Print / Reprint Jobsheet</button>
            <button type="button" class="btn btn-secondary" data-view-jump="jobs">Back to Jobs</button>
          </div>
        </div>

        <div id="detail-reminder-banner" class="reminder-banner hidden"></div>

        <div class="detail-grid">
          <div class="detail-main">
            <form id="edit-job-form" autocomplete="off">
              <div class="form-section">
                <h3>Status &amp; Quick Updates</h3>
                <div class="form-grid">
                  <label>
                    <span>Current Status</span>
                    <select id="edit-status">
                      <option value="Registered">Registered</option>
                      <option value="Working">Working</option>
                      <option value="Waiting for Approval">Waiting for Approval</option>
                      <option value="Ready">Ready</option>
                      <option value="Done">Done</option>
                      <option value="Cancelled">Cancelled</option>
                      <option value="Disposal">Disposal</option>
                    </select>
                  </label>
                  <label>
                    <span>Status Note (optional)</span>
                    <input type="text" id="edit-status-note" placeholder="e.g. Testing motherboard, ready to pick up" />
                  </label>
                </div>
                <div class="quick-status-buttons">
                  <button type="button" class="btn btn-small btn-secondary" data-quick-status="Working">Mark Working</button>
                  <button type="button" class="btn btn-small btn-secondary" data-quick-status="Waiting for Approval">Waiting for Approval</button>
                  <button type="button" class="btn btn-small btn-secondary" data-quick-status="Ready">Mark Ready</button>
                  <button type="button" class="btn btn-small btn-secondary" data-quick-status="Done">Mark Done</button>
                  <button type="button" class="btn btn-small btn-secondary" data-quick-status="Cancelled">Cancelled</button>
                  <button type="button" class="btn btn-small btn-secondary" data-quick-status="Disposal">Disposal</button>
                </div>
              </div>

              <div class="form-section">
                <h3>Client &amp; Device Details</h3>
                <div class="form-grid">
                  <label>
                    <span>Client Name *</span>
                    <input type="text" id="edit-client-name" required />
                  </label>
                  <label>
                    <span>Phone Number *</span>
                    <input type="tel" id="edit-phone" required />
                  </label>
                  <label>
                    <span>Device Model *</span>
                    <input type="text" id="edit-device-model" required />
                  </label>
                  <label>
                    <span>Serial Number</span>
                    <input type="text" id="edit-serial" />
                  </label>
                </div>

                <div class="accessories-block">
                  <span class="field-label">Accessories Received</span>
                  <div class="checkbox-group" id="edit-accessories">
                    <label class="chip-check"><input type="checkbox" value="Bag" /><span>Bag</span></label>
                    <label class="chip-check"><input type="checkbox" value="Adapter / Charger" /><span>Adapter / Charger</span></label>
                    <label class="chip-check"><input type="checkbox" value="Power Cord" /><span>Power Cord</span></label>
                    <label class="chip-check"><input type="checkbox" value="Dongle" /><span>Dongle</span></label>
                    <label class="chip-check"><input type="checkbox" value="Mouse" /><span>Mouse</span></label>
                  </div>
                  <label class="mt-sm">
                    <span>Other Accessories</span>
                    <input type="text" id="edit-accessories-other" />
                  </label>
                </div>

                <label class="mt-sm">
                  <span>Problem Description *</span>
                  <textarea id="edit-problem" rows="3" required></textarea>
                </label>

                <div class="form-grid mt-sm">
                  <label>
                    <span>Device Password (visible)</span>
                    <input type="text" id="edit-password" />
                  </label>
                  <label>
                    <span>Received By (Technician)</span>
                    <input type="text" id="edit-received-by" list="tech-list" />
                  </label>
                </div>

                <label class="mt-sm">
                  <span>Notes / Remarks</span>
                  <textarea id="edit-notes" rows="2"></textarea>
                </label>
              </div>

              <div class="form-actions">
                <button type="submit" class="btn btn-primary">Save Changes</button>
                <button type="button" class="btn btn-secondary" id="btn-detail-print-bottom">Print Jobsheet</button>
              </div>
            </form>
          </div>

          <aside class="detail-side">
            <div class="side-card">
              <h3>WhatsApp Customer</h3>
              <p class="muted small">Opens chat with a ready-made status message for <strong id="detail-wa-number">-</strong>.</p>
              <div class="stack-btns">
                <a id="detail-wa-web" href="#" target="_blank" rel="noopener" class="btn btn-wa">WhatsApp Web (Status)</a>
                <a id="detail-wa-desktop" href="#" class="btn btn-wa-outline">WhatsApp Desktop (Status)</a>
                <a id="detail-wa-reminder" href="#" target="_blank" rel="noopener" class="btn btn-small btn-secondary hidden">WhatsApp 1-Week Follow-Up</a>
              </div>
            </div>

            <div class="side-card">
              <h3>Customer Update &amp; Reminder</h3>
              <label class="small-label">
                <span>Update note (optional)</span>
                <input type="text" id="customer-update-note" placeholder="e.g. Informed ready for pickup" />
              </label>
              <div class="stack-btns mt-sm">
                <button type="button" class="btn btn-secondary" id="btn-mark-updated">Mark Customer Updated</button>
                <button type="button" class="btn btn-secondary hidden" id="btn-mark-reminded">Mark 1-Week Reminded</button>
              </div>
            </div>

            <div class="side-card">
              <h3>Key Timestamps</h3>
              <dl class="timestamps-list" id="detail-timestamps"></dl>
            </div>

            <div class="side-card">
              <h3>History Log</h3>
              <div id="detail-logs" class="history-log"></div>
            </div>

            <div class="side-card hidden" id="detail-past-jobs-card">
              <h3>Other Jobs (Same Client / Device)</h3>
              <div id="detail-past-jobs-list"></div>
            </div>
          </aside>
        </div>
      </div>
    </section>

    <!-- VIEW: SHOP SETTINGS -->
    <section id="view-settings" class="view">
      <div class="panel">
        <div class="panel-header">
          <div>
            <h2>Shop Settings, Signature / Stamp &amp; Staff Accounts</h2>
            <p class="muted">Used on the printable jobsheet and WhatsApp links. Uploaded images are protected behind staff login.</p>
          </div>
          <button type="button" class="btn btn-secondary" data-view-jump="jobs">Back to Jobs</button>
        </div>

        <form id="settings-form" autocomplete="off">
          <div class="form-section">
            <h3>Shop Details</h3>
            <div class="form-grid">
              <label>
                <span>Shop Name</span>
                <input type="text" id="set-shop-name" required />
              </label>
              <label>
                <span>Tagline</span>
                <input type="text" id="set-shop-tagline" />
              </label>
              <label>
                <span>Shop Phone</span>
                <input type="text" id="set-shop-phone" placeholder="e.g. 012-0000000" />
              </label>
              <label>
                <span>WhatsApp Country Code</span>
                <input type="text" id="set-cc" placeholder="+60" />
              </label>
              <label>
                <span>Default Print Paper Size</span>
                <select id="set-paper-size">
                  <option value="A5">A5 (Default — Ink-Tank / DeskJet)</option>
                  <option value="A4">A4</option>
                  <option value="Letter">Letter</option>
                  <option value="Statement">Half-Letter / Statement</option>
                </select>
              </label>
            </div>
            <label class="mt-sm">
              <span>Shop Address</span>
              <textarea id="set-shop-address" rows="2" placeholder="Street address, city, postcode"></textarea>
            </label>
          </div>

          <div class="form-section">
            <h3>Jobsheet Remarks (Printed at Bottom)</h3>
            <label>
              <span>Remark 1 (No Refund)</span>
              <textarea id="set-remark-no-refund" rows="2"></textarea>
            </label>
            <label class="mt-sm">
              <span>Remark 2 (3-Month Storage Limit)</span>
              <textarea id="set-remark-storage" rows="2"></textarea>
            </label>
            <label class="mt-sm">
              <span>Extra Remark (optional)</span>
              <textarea id="set-remark-extra" rows="2" placeholder="Optional additional note"></textarea>
            </label>
          </div>

          <div class="form-actions">
            <button type="submit" class="btn btn-primary">Save Shop Settings</button>
          </div>
        </form>

        <div class="form-section mt-lg">
          <h3>Shop Digital Signature &amp; Stamp Images</h3>
          <p class="muted small">These appear on the <strong>Shop</strong> side of the printed jobsheet. The <strong>Client</strong> side always stays blank for manual signing/stamping on paper.</p>
          <div class="upload-grid">
            <div class="upload-card">
              <h4>Shop Digital Signature</h4>
              <div class="image-preview" id="preview-signature">
                <span class="muted">No signature uploaded</span>
              </div>
              <div class="upload-controls">
                <input type="file" id="upload-signature" accept="image/png,image/jpeg,image/webp,image/gif" />
                <button type="button" class="btn btn-small btn-secondary" id="clear-signature">Clear</button>
              </div>
            </div>

            <div class="upload-card">
              <h4>Shop Stamp Image</h4>
              <div class="image-preview" id="preview-stamp">
                <span class="muted">No stamp uploaded</span>
              </div>
              <div class="upload-controls">
                <input type="file" id="upload-stamp" accept="image/png,image/jpeg,image/webp,image/gif" />
                <button type="button" class="btn btn-small btn-secondary" id="clear-stamp">Clear</button>
              </div>
            </div>
          </div>
        </div>

        <div id="staff-admin-section" class="form-section mt-lg hidden">
          <h3>Staff Accounts (Admin Only)</h3>
          <p class="muted small">Add technician or counter staff accounts so each person signs in with their own login.</p>
          <div class="table-wrap mt-sm">
            <table class="jobs-table">
              <thead>
                <tr>
                  <th>Username</th>
                  <th>Display Name</th>
                  <th>Role</th>
                  <th>Created</th>
                  <th>Reset Password</th>
                </tr>
              </thead>
              <tbody id="staff-tbody"></tbody>
            </table>
          </div>

          <form id="create-staff-form" class="mt-sm" autocomplete="off">
            <div class="form-grid">
              <label>
                <span>New Username *</span>
                <input type="text" id="staff-username" required placeholder="e.g. tech_amir" />
              </label>
              <label>
                <span>Display Name *</span>
                <input type="text" id="staff-display-name" required placeholder="e.g. Amir" />
              </label>
              <label>
                <span>Password (min 8 chars) *</span>
                <input type="password" id="staff-password" required minlength="8" />
              </label>
              <label>
                <span>Role</span>
                <select id="staff-role">
                  <option value="staff">Staff</option>
                  <option value="admin">Admin</option>
                </select>
              </label>
            </div>
            <div class="form-actions">
              <button type="submit" class="btn btn-primary">+ Add Staff Account</button>
            </div>
          </form>
        </div>
      </div>
    </section>
  </main>

  <datalist id="tech-list"></datalist>

  <script>
    window.APP_CONFIG = <?php echo json_encode([
        'csrfToken' => $csrfToken,
        'user' => $currentUser,
    ], JSON_UNESCAPED_UNICODE); ?>;
  </script>
  <script src="app.js"></script>
</body>
</html>
