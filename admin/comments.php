<?php
/**
 * VibeTrack – Check-In Funny Comments Management
 * file: admin/comments.php
 *
 * Dedicated Admin Management for Check-In Funny Comments across:
 * 1. On-Time Entry (on_time)
 * 2. Slightly Late Entry (slightly_late)
 * 3. Very Late Entry (very_late)
 */
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/CommentEngine.php';
requireAdmin();

$pageTitle = 'Check-In Funny Comments';
$activeNav = 'comments.php';

$db = getDB();

// Fetch all comments with author details
$stmt = $db->query(
    "SELECT c.*, a.full_name AS author_name 
     FROM comments c
     LEFT JOIN admins a ON a.id = c.created_by
     ORDER BY c.id DESC"
);
$allComments = $stmt->fetchAll();

// Count per category
$counts = ['on_time' => 0, 'slightly_late' => 0, 'very_late' => 0];
foreach ($allComments as $c) {
    if (isset($counts[$c['category']])) {
        $counts[$c['category']]++;
    }
}

require_once dirname(__DIR__) . '/includes/header.php';
require_once dirname(__DIR__) . '/includes/sidebar.php';
?>

<!-- Include SheetJS for instant client-side Excel preview -->
<script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js"></script>

<!-- Header -->
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
  <div>
    <h2 class="mb-1">Check-In Funny Comments</h2>
    <p class="text-muted m-0">Add, edit, delete, activate, deactivate, or bulk upload comments for team check-in scans.</p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <button class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#bulkUploadCommentModal">
      <i data-lucide="file-spreadsheet"></i>
      <span>Bulk Upload</span>
    </button>
    <button class="btn btn-primary-vt" data-bs-toggle="modal" data-bs-target="#addCommentModal">
      <i data-lucide="plus-circle"></i>
      <span>Add New Comment</span>
    </button>
  </div>
</div>

<!-- Controls Toolbar: Filters + Sorting -->
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
  <!-- Category Filter Pills -->
  <div class="d-flex flex-wrap gap-2" id="categoryFilters">
    <button class="btn btn-sm btn-primary filter-btn active" data-cat="all">
      All (<?= count($allComments) ?>)
    </button>
    <button class="btn btn-sm btn-outline-success filter-btn" data-cat="on_time">
      <i data-lucide="check-circle" style="width: 14px; height: 14px;"></i>
      On-Time Entry (<?= $counts['on_time'] ?>)
    </button>
    <button class="btn btn-sm btn-outline-warning filter-btn" data-cat="slightly_late">
      <i data-lucide="clock" style="width: 14px; height: 14px;"></i>
      Slightly Late Entry (<?= $counts['slightly_late'] ?>)
    </button>
    <button class="btn btn-sm btn-outline-danger filter-btn" data-cat="very_late">
      <i data-lucide="alert-circle" style="width: 14px; height: 14px;"></i>
      Very Late Entry (<?= $counts['very_late'] ?>)
    </button>
  </div>

  <!-- Sorting & Bulk Delete Controls -->
  <div class="d-flex flex-wrap align-items-center gap-2">
    <button type="button" class="btn btn-sm btn-danger d-none" id="btnBulkDeleteComments">
      <i data-lucide="trash-2" style="width: 14px; height: 14px;"></i>
      <span>Delete Selected (<span id="selectedCommentsCount">0</span>)</span>
    </button>
    <label class="text-muted small text-nowrap mb-0"><i data-lucide="arrow-down-up" style="width: 14px; height: 14px;"></i> Sort By:</label>
    <select class="form-select form-select-sm" id="commentSortSelect" style="width: 190px;">
      <option value="newest" selected>Newest First</option>
      <option value="oldest">Oldest First</option>
      <option value="quote_asc">Quote (A → Z)</option>
      <option value="quote_desc">Quote (Z → A)</option>
      <option value="category">Category</option>
      <option value="status">Status (Active first)</option>
    </select>
  </div>
</div>

<!-- Comments Table Card -->
<div class="card-vt">
  <div class="table-responsive">
    <table class="table-vt table-sortable" id="commentsTable">
      <thead>
        <tr>
          <th style="width: 38px;">
            <input type="checkbox" class="form-check-input" id="selectAllComments" aria-label="Select all visible comments">
          </th>
          <th class="sortable" data-sort="text" style="width: 44%; cursor: pointer;">
            Comment Quote <i data-lucide="arrow-up-down" class="sort-icon text-muted" style="width: 14px; height: 14px;"></i>
          </th>
          <th class="sortable" data-sort="text" style="cursor: pointer;">
            Category <i data-lucide="arrow-up-down" class="sort-icon text-muted" style="width: 14px; height: 14px;"></i>
          </th>
          <th class="sortable" data-sort="text" style="cursor: pointer;">
            Status <i data-lucide="arrow-up-down" class="sort-icon text-muted" style="width: 14px; height: 14px;"></i>
          </th>
          <th>Added By</th>
          <th class="text-end">Actions</th>
        </tr>
      </thead>
      <tbody id="commentsTableBody">
        <?php if (empty($allComments)): ?>
          <tr id="emptyRow">
            <td colspan="6" class="text-center text-muted py-5">
              <i data-lucide="message-square-plus" style="width: 40px; height: 40px; opacity: 0.35;" class="mb-2"></i>
              <div class="fw-semibold">No comments added yet.</div>
              <p class="text-muted mb-0" style="font-size: 0.85rem;">All three categories are currently empty. Click <strong>Add New Comment</strong> or <strong>Bulk Upload</strong> to add your quotes.</p>
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($allComments as $c): ?>
            <?php
              $catConfig = [
                'on_time' => [
                  'label' => 'On-Time Entry',
                  'class' => 'bg-success-subtle text-success border border-success-subtle'
                ],
                'slightly_late' => [
                  'label' => 'Slightly Late Entry',
                  'class' => 'bg-warning-subtle text-warning border border-warning-subtle'
                ],
                'very_late' => [
                  'label' => 'Very Late Entry',
                  'class' => 'bg-danger-subtle text-danger border border-danger-subtle'
                ]
              ];
              $cfg = $catConfig[$c['category']] ?? ['label' => htmlspecialchars($c['category']), 'class' => 'bg-light text-dark'];
            ?>
            <tr class="comment-row" data-id="<?= $c['id'] ?>" data-category="<?= htmlspecialchars($c['category']) ?>" data-quote="<?= htmlspecialchars(strtolower($c['content']), ENT_QUOTES) ?>" data-active="<?= $c['is_active'] ?>">
              <td>
                <input type="checkbox" class="form-check-input comment-checkbox" value="<?= $c['id'] ?>" aria-label="Select comment">
              </td>
              <td>
                <span class="fw-semibold text-dark fs-6 quote-text">"<?= htmlspecialchars($c['content']) ?>"</span>
              </td>
              <td>
                <span class="badge <?= $cfg['class'] ?>"><?= $cfg['label'] ?></span>
              </td>
              <td>
                <?php if ($c['is_active']): ?>
                  <span class="badge bg-success-subtle text-success">Active</span>
                <?php else: ?>
                  <span class="badge bg-secondary-subtle text-secondary">Inactive</span>
                <?php endif; ?>
              </td>
              <td class="text-muted" style="font-size: 0.85rem;">
                <?= htmlspecialchars($c['author_name'] ?? 'Admin') ?>
              </td>
              <td class="text-end">
                <!-- Toggle Active Button -->
                <button class="btn btn-sm btn-light border toggle-btn" 
                        data-id="<?= $c['id'] ?>" 
                        data-active="<?= $c['is_active'] ? '0' : '1' ?>" 
                        title="<?= $c['is_active'] ? 'Deactivate' : 'Activate' ?>">
                  <i data-lucide="<?= $c['is_active'] ? 'eye-off' : 'eye' ?>" style="width: 14px; height: 14px;"></i>
                </button>
                <!-- Edit Button -->
                <button class="btn btn-sm btn-light border edit-btn ms-1" 
                        data-id="<?= $c['id'] ?>"
                        data-content="<?= htmlspecialchars($c['content'], ENT_QUOTES) ?>"
                        data-category="<?= $c['category'] ?>"
                        data-active="<?= $c['is_active'] ?>"
                        title="Edit">
                  <i data-lucide="edit-2" style="width: 14px; height: 14px;"></i>
                </button>
                <!-- Delete Button -->
                <button class="btn btn-sm btn-light border text-danger delete-btn ms-1" data-id="<?= $c['id'] ?>" title="Delete">
                  <i data-lucide="trash-2" style="width: 14px; height: 14px;"></i>
                </button>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Modal: Add Single Comment -->
<div class="modal fade" id="addCommentModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content rounded-4 border-0 shadow">
      <div class="modal-header border-0 pb-0">
        <h5 class="modal-title fw-bold">Add Check-In Funny Comment</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <form id="addCommentForm">
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label text-muted" style="font-size: 0.85rem;">Comment Text *</label>
            <textarea name="content" class="form-control" rows="3" placeholder="Enter your funny quote here..." required></textarea>
          </div>
          <div class="mb-3">
            <label class="form-label text-muted" style="font-size: 0.85rem;">Category *</label>
            <select name="category" class="form-select" required>
              <option value="on_time" selected>On-Time Entry</option>
              <option value="slightly_late">Slightly Late Entry</option>
              <option value="very_late">Very Late Entry</option>
            </select>
            <small class="text-muted" style="font-size: 0.75rem;">Determined automatically when members scan their check-in QR.</small>
          </div>
          <div class="form-check form-switch">
            <input class="form-check-input" type="checkbox" name="is_active" value="1" id="addActive" checked>
            <label class="form-check-label" for="addActive">Active (Eligible for random display on check-in)</label>
          </div>
        </div>
        <div class="modal-footer border-0 pt-0">
          <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary-vt">Save Comment</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Modal: Edit Comment -->
<div class="modal fade" id="editCommentModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content rounded-4 border-0 shadow">
      <div class="modal-header border-0 pb-0">
        <h5 class="modal-title fw-bold">Edit Comment</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <form id="editCommentForm">
        <input type="hidden" name="id" id="editId">
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label text-muted" style="font-size: 0.85rem;">Comment Text *</label>
            <textarea name="content" id="editContent" class="form-control" rows="3" required></textarea>
          </div>
          <div class="mb-3">
            <label class="form-label text-muted" style="font-size: 0.85rem;">Category *</label>
            <select name="category" id="editCategory" class="form-select" required>
              <option value="on_time">On-Time Entry</option>
              <option value="slightly_late">Slightly Late Entry</option>
              <option value="very_late">Very Late Entry</option>
            </select>
          </div>
          <div class="form-check form-switch">
            <input class="form-check-input" type="checkbox" name="is_active" value="1" id="editActive">
            <label class="form-check-label" for="editActive">Active</label>
          </div>
        </div>
        <div class="modal-footer border-0 pt-0">
          <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary-vt">Update Comment</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Modal: Bulk Upload Comments -->
<div class="modal fade" id="bulkUploadCommentModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content rounded-4 border-0 shadow">
      <div class="modal-header border-0 pb-0 d-flex justify-content-between align-items-center">
        <div>
          <h5 class="modal-title fw-bold">Bulk Upload Funny Comments</h5>
          <p class="text-muted mb-0 small">Import multiple comments via Excel (.xlsx / .xls / .csv) into the 3 categories.</p>
        </div>
        <a href="<?= BASE_URL ?>/api/comments-import.php?action=template" class="btn btn-sm btn-outline-primary">
          <i data-lucide="download" style="width: 14px; height: 14px;"></i> Download Template
        </a>
      </div>
      <form id="bulkCommentForm" enctype="multipart/form-data">
        <?= csrfField() ?>
        <div class="modal-body">
          <!-- Drag & Drop Zone -->
          <div id="commentDropZone" class="border-2 border-dashed rounded-4 p-4 text-center mb-3" style="border: 2px dashed #CBD5E1; cursor: pointer; transition: all 0.2s;">
            <input type="file" id="commentExcelInput" name="excel_file" accept=".xlsx, .xls, .csv" class="d-none">
            <i data-lucide="upload-cloud" style="width: 40px; height: 40px; color: var(--primary);" class="mb-2"></i>
            <h6 class="fw-semibold mb-1">Click to select or drag Excel file here</h6>
            <p class="text-muted mb-0 small">Expected Columns: <strong>Comment</strong>, <strong>Category</strong> (On-Time Entry / Slightly Late Entry / Very Late Entry), <strong>Status</strong></p>
            <div id="commentFileNameBadge" class="mt-2 badge bg-primary-light text-primary px-3 py-2 d-none"></div>
          </div>

          <!-- Client-side SheetJS Preview -->
          <div id="commentPreviewWrapper" class="d-none">
            <h6 class="fw-semibold small text-muted mb-2">File Preview (<span id="commentPreviewCount">0</span> rows detected)</h6>
            <div class="table-responsive" style="max-height: 220px; overflow-y: auto;">
              <table class="table-vt table-sm" id="commentPreviewTable">
                <thead></thead>
                <tbody></tbody>
              </table>
            </div>
          </div>
        </div>
        <div class="modal-footer border-0 pt-0">
          <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary-vt" id="btnSubmitCommentUpload" disabled>
            <i data-lucide="check"></i> <span>Upload & Import Comments</span>
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
// Filter category buttons
document.querySelectorAll('.filter-btn').forEach(btn => {
  btn.addEventListener('click', () => {
    document.querySelectorAll('.filter-btn').forEach(b => {
      b.classList.remove('btn-primary', 'active');
      b.classList.add('btn-outline-secondary', 'btn-outline-success', 'btn-outline-warning', 'btn-outline-danger');
    });
    btn.classList.add('btn-primary', 'active');

    const cat = btn.dataset.cat;
    let visibleCount = 0;
    document.querySelectorAll('.comment-row').forEach(row => {
      if (cat === 'all' || row.dataset.category === cat) {
        row.style.display = '';
        visibleCount++;
      } else {
        row.style.display = 'none';
      }
    });

    const emptyRow = document.getElementById('emptyRow');
    if (emptyRow) {
      emptyRow.style.display = (visibleCount === 0) ? '' : 'none';
    }
  });
});

// Dropdown Sorting Handler
document.getElementById('commentSortSelect').addEventListener('change', function () {
  const sortBy = this.value;
  const tbody = document.getElementById('commentsTableBody');
  const rows = Array.from(tbody.querySelectorAll('.comment-row'));

  rows.sort((a, b) => {
    if (sortBy === 'newest') return parseInt(b.dataset.id) - parseInt(a.dataset.id);
    if (sortBy === 'oldest') return parseInt(a.dataset.id) - parseInt(b.dataset.id);
    if (sortBy === 'quote_asc') return a.dataset.quote.localeCompare(b.dataset.quote);
    if (sortBy === 'quote_desc') return b.dataset.quote.localeCompare(a.dataset.quote);
    if (sortBy === 'category') return a.dataset.category.localeCompare(b.dataset.category);
    if (sortBy === 'status') return parseInt(b.dataset.active) - parseInt(a.dataset.active);
    return 0;
  });

  rows.forEach(r => tbody.appendChild(r));
});

// Add comment submission
document.getElementById('addCommentForm').addEventListener('submit', async function (e) {
  e.preventDefault();
  const formData = new FormData(this);
  formData.append('<?= CSRF_TOKEN_NAME ?>', '<?= csrfToken() ?>');

  try {
    const res = await fetch('<?= BASE_URL ?>/api/comments.php', {
      method: 'POST',
      body: formData
    });
    const result = await res.json();
    if (result.success) {
      showToast(result.message, 'success');
      setTimeout(() => location.reload(), 700);
    } else {
      showToast(result.message, 'danger');
    }
  } catch (err) {
    showToast('Failed to save comment.', 'danger');
  }
});

// Edit button click
document.querySelectorAll('.edit-btn').forEach(btn => {
  btn.addEventListener('click', () => {
    document.getElementById('editId').value = btn.dataset.id;
    document.getElementById('editContent').value = btn.dataset.content;
    document.getElementById('editCategory').value = btn.dataset.category;
    document.getElementById('editActive').checked = (btn.dataset.active === '1');
    new bootstrap.Modal(document.getElementById('editCommentModal')).show();
  });
});

// Update comment submission
document.getElementById('editCommentForm').addEventListener('submit', async function (e) {
  e.preventDefault();
  const payload = {
    id: document.getElementById('editId').value,
    content: document.getElementById('editContent').value,
    category: document.getElementById('editCategory').value,
    is_active: document.getElementById('editActive').checked ? 1 : 0
  };

  try {
    const res = await fetch('<?= BASE_URL ?>/api/comments.php', {
      method: 'PUT',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': '<?= csrfToken() ?>'
      },
      body: JSON.stringify(payload)
    });
    const result = await res.json();
    if (result.success) {
      showToast(result.message, 'success');
      setTimeout(() => location.reload(), 700);
    } else {
      showToast(result.message, 'danger');
    }
  } catch (err) {
    showToast('Failed to update comment.', 'danger');
  }
});

// Toggle activate/deactivate
document.querySelectorAll('.toggle-btn').forEach(btn => {
  btn.addEventListener('click', async () => {
    const id = btn.dataset.id;
    const is_active = btn.dataset.active;

    try {
      const res = await fetch('<?= BASE_URL ?>/api/comments.php', {
        method: 'PUT',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': '<?= csrfToken() ?>'
        },
        body: JSON.stringify({ id, action: 'toggle_status', is_active })
      });
      const result = await res.json();
      if (result.success) {
        showToast(result.message, 'success');
        setTimeout(() => location.reload(), 700);
      } else {
        showToast(result.message, 'danger');
      }
    } catch (err) {
      showToast('Failed to toggle comment status.', 'danger');
    }
  });
});

// Delete comment
document.querySelectorAll('.delete-btn').forEach(btn => {
  btn.addEventListener('click', async () => {
    if (!confirm('Are you sure you want to delete this comment?')) return;
    const commentId = btn.dataset.id;

    try {
      const res = await fetch('<?= BASE_URL ?>/api/comments.php', {
        method: 'DELETE',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': '<?= csrfToken() ?>'
        },
        body: JSON.stringify({ id: commentId })
      });
      const result = await res.json();
      if (result.success) {
        showToast('Comment deleted', 'success');
        btn.closest('tr').remove();
        updateBulkDeleteUI();
      } else {
        showToast(result.message, 'danger');
      }
    } catch (err) {
      showToast('Failed to delete comment.', 'danger');
    }
  });
});

// ── Bulk Select & Delete Comments ───────────────────────────────────────────
const selectAllCommentsEl = document.getElementById('selectAllComments');
const btnBulkDeleteComments = document.getElementById('btnBulkDeleteComments');
const selectedCommentsCountEl = document.getElementById('selectedCommentsCount');

function updateBulkDeleteUI() {
  const checkedBoxes = Array.from(document.querySelectorAll('.comment-checkbox:checked'));
  const visibleCheckboxes = Array.from(document.querySelectorAll('.comment-row'))
    .filter(r => r.style.display !== 'none')
    .map(r => r.querySelector('.comment-checkbox'))
    .filter(Boolean);

  if (selectedCommentsCountEl) {
    selectedCommentsCountEl.textContent = checkedBoxes.length;
  }
  if (btnBulkDeleteComments) {
    btnBulkDeleteComments.classList.toggle('d-none', checkedBoxes.length === 0);
  }
  if (selectAllCommentsEl) {
    const visibleChecked = visibleCheckboxes.filter(cb => cb.checked).length;
    selectAllCommentsEl.checked = visibleCheckboxes.length > 0 && visibleChecked === visibleCheckboxes.length;
    selectAllCommentsEl.indeterminate = visibleChecked > 0 && visibleChecked < visibleCheckboxes.length;
  }
}

if (selectAllCommentsEl) {
  selectAllCommentsEl.addEventListener('change', () => {
    const isChecked = selectAllCommentsEl.checked;
    document.querySelectorAll('.comment-row').forEach(row => {
      if (row.style.display !== 'none') {
        const cb = row.querySelector('.comment-checkbox');
        if (cb) cb.checked = isChecked;
      }
    });
    updateBulkDeleteUI();
  });
}

document.querySelectorAll('.comment-checkbox').forEach(cb => {
  cb.addEventListener('change', updateBulkDeleteUI);
});

document.querySelectorAll('.filter-btn').forEach(btn => {
  btn.addEventListener('click', () => {
    document.querySelectorAll('.comment-row').forEach(row => {
      if (row.style.display === 'none') {
        const cb = row.querySelector('.comment-checkbox');
        if (cb) cb.checked = false;
      }
    });
    setTimeout(updateBulkDeleteUI, 0);
  });
});

if (btnBulkDeleteComments) {
  btnBulkDeleteComments.addEventListener('click', async () => {
    const ids = Array.from(document.querySelectorAll('.comment-checkbox:checked')).map(cb => parseInt(cb.value, 10)).filter(Boolean);
    if (ids.length === 0) return;
    if (!confirm(`Are you sure you want to delete ${ids.length} selected comment(s)?`)) return;

    btnBulkDeleteComments.disabled = true;
    try {
      const res = await fetch('<?= BASE_URL ?>/api/comments.php', {
        method: 'DELETE',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-Token': '<?= csrfToken() ?>'
        },
        body: JSON.stringify({ ids })
      });
      const result = await res.json();
      if (result.success) {
        showToast(result.message, 'success');
        setTimeout(() => location.reload(), 600);
      } else {
        showToast(result.message || 'Bulk delete failed.', 'danger');
      }
    } catch (err) {
      showToast('Failed to delete selected comments.', 'danger');
    } finally {
      btnBulkDeleteComments.disabled = false;
    }
  });
}

// ── Bulk Upload Drag & Drop & SheetJS Preview ──────────────────────────────
const commentDropZone = document.getElementById('commentDropZone');
const commentFileInput = document.getElementById('commentExcelInput');
const commentFileNameBadge = document.getElementById('commentFileNameBadge');
const btnSubmitUpload = document.getElementById('btnSubmitCommentUpload');
const previewWrap = document.getElementById('commentPreviewWrapper');

commentDropZone.addEventListener('click', () => commentFileInput.click());

['dragenter', 'dragover'].forEach(name => {
  commentDropZone.addEventListener(name, (e) => {
    e.preventDefault();
    commentDropZone.style.borderColor = 'var(--primary)';
    commentDropZone.style.background = 'var(--primary-light)';
  });
});

['dragleave', 'drop'].forEach(name => {
  commentDropZone.addEventListener(name, (e) => {
    e.preventDefault();
    commentDropZone.style.borderColor = '#CBD5E1';
    commentDropZone.style.background = '#FFFFFF';
  });
});

commentDropZone.addEventListener('drop', (e) => {
  const files = e.dataTransfer.files;
  if (files.length) {
    commentFileInput.files = files;
    handleCommentFileSelected(files[0]);
  }
});

commentFileInput.addEventListener('change', () => {
  if (commentFileInput.files.length) {
    handleCommentFileSelected(commentFileInput.files[0]);
  }
});

function handleCommentFileSelected(file) {
  commentFileNameBadge.textContent = `📄 ${file.name} (${(file.size / 1024).toFixed(1)} KB)`;
  commentFileNameBadge.classList.remove('d-none');
  btnSubmitUpload.disabled = false;

  const reader = new FileReader();
  reader.onload = (e) => {
    try {
      const data = new Uint8Array(e.target.result);
      const workbook = XLSX.read(data, { type: 'array' });
      const sheetName = workbook.SheetNames[0];
      const worksheet = workbook.Sheets[sheetName];
      const jsonData = XLSX.utils.sheet_to_json(worksheet, { header: 1 });

      if (jsonData.length > 1) {
        const header = jsonData[0];
        const rows = jsonData.slice(1, 11);
        const thead = document.querySelector('#commentPreviewTable thead');
        const tbody = document.querySelector('#commentPreviewTable tbody');

        thead.innerHTML = `<tr>${header.map(h => `<th>${h || ''}</th>`).join('')}</tr>`;
        tbody.innerHTML = rows.map(r => `<tr>${r.map(c => `<td>${c || ''}</td>`).join('')}</tr>`).join('');

        document.getElementById('commentPreviewCount').textContent = jsonData.length - 1;
        previewWrap.classList.remove('d-none');
      }
    } catch (err) {
      console.error('SheetJS parse error:', err);
    }
  };
  reader.readAsArrayBuffer(file);
}

// Bulk Upload Form Submission
document.getElementById('bulkCommentForm').addEventListener('submit', async function (e) {
  e.preventDefault();
  btnSubmitUpload.disabled = true;
  btnSubmitUpload.innerHTML = '<span>Uploading comments...</span>';

  const formData = new FormData(this);

  try {
    const res = await fetch('<?= BASE_URL ?>/api/comments-import.php', {
      method: 'POST',
      body: formData
    });
    const result = await res.json();
    if (result.success) {
      alert(`Success! ${result.message}`);
      location.reload();
    } else {
      showToast(result.message || 'Import failed', 'danger');
      if (result.data && result.data.errors) {
        alert(result.data.errors.join('\n'));
      }
    }
  } catch (err) {
    showToast('Failed to upload file.', 'danger');
  } finally {
    btnSubmitUpload.disabled = false;
    btnSubmitUpload.innerHTML = '<i data-lucide="check"></i> <span>Upload & Import Comments</span>';
    if (window.lucide) lucide.createIcons();
  }
});
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
