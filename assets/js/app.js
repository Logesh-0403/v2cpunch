/**
 * VibeTrack – Frontend Core Application Scripts
 * file: assets/js/app.js
 */

document.addEventListener('DOMContentLoaded', () => {
  // ── Initialize Lucide Icons ────────────────────────────────────────────────
  if (window.lucide) {
    lucide.createIcons();
  }

  // ── Mobile Sidebar Toggle ──────────────────────────────────────────────────
  const sidebarToggle = document.getElementById('sidebarToggle');
  const sidebar = document.getElementById('sidebar');
  let backdrop = document.querySelector('.sidebar-backdrop');

  if (sidebar && !backdrop) {
    backdrop = document.createElement('div');
    backdrop.className = 'sidebar-backdrop';
    document.body.appendChild(backdrop);

    backdrop.addEventListener('click', () => {
      sidebar.classList.remove('show');
      backdrop.classList.remove('show');
    });
  }

  if (sidebarToggle && sidebar && backdrop) {
    sidebarToggle.addEventListener('click', () => {
      sidebar.classList.toggle('show');
      backdrop.classList.toggle('show');
    });
  }

  // ── Live Realtime Clock ───────────────────────────────────────────────────
  const liveClockEl = document.getElementById('liveClock');
  if (liveClockEl) {
    const updateClock = () => {
      const now = new Date();
      liveClockEl.textContent = now.toLocaleTimeString('en-US', {
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        hour12: true
      });
    };
    updateClock();
    setInterval(updateClock, 1000);
  }

  // ── Live Working Session Stopwatch ─────────────────────────────────────────
  const activeSessionTimerEl = document.getElementById('activeSessionTimer');
  if (activeSessionTimerEl) {
    const checkInTimestampStr = activeSessionTimerEl.dataset.startTime; // ISO / UTC format
    if (checkInTimestampStr) {
      const startTime = new Date(checkInTimestampStr).getTime();
      
      const updateTimer = () => {
        const now = Date.now();
        const diffMs = Math.max(0, now - startTime);
        
        const totalSeconds = Math.floor(diffMs / 1000);
        const hours = Math.floor(totalSeconds / 3600);
        const minutes = Math.floor((totalSeconds % 3600) / 60);
        const seconds = totalSeconds % 60;
        
        const pad = (n) => String(n).padStart(2, '0');
        activeSessionTimerEl.textContent = `${pad(hours)}:${pad(minutes)}:${pad(seconds)}`;
      };
      
      updateTimer();
      setInterval(updateTimer, 1000);
    }
  }

  // ── GSAP Entrance Animations ───────────────────────────────────────────────
  if (window.gsap) {
    gsap.from('.stat-card', {
      y: 12,
      stagger: 0.04,
      duration: 0.4,
      ease: 'power2.out',
      clearProps: 'transform'
    });

    gsap.from('.card-vt:not(.stat-card)', {
      y: 12,
      stagger: 0.06,
      duration: 0.4,
      ease: 'power2.out',
      delay: 0.1,
      clearProps: 'transform'
    });
  }
});

/**
 * Toast Notification Utility
 */
window.showToast = function (message, type = 'info') {
  let toastContainer = document.getElementById('vtToastContainer');
  if (!toastContainer) {
    toastContainer = document.createElement('div');
    toastContainer.id = 'vtToastContainer';
    toastContainer.style.position = 'fixed';
    toastContainer.style.top = '20px';
    toastContainer.style.right = '20px';
    toastContainer.style.zIndex = '9999';
    toastContainer.style.display = 'flex';
    toastContainer.style.flexDirection = 'column';
    toastContainer.style.gap = '10px';
    document.body.appendChild(toastContainer);
  }

  const toast = document.createElement('div');
  const bgColors = {
    success: '#16A34A',
    danger: '#DC2626',
    warning: '#F59E0B',
    info: '#4F46E5'
  };

  toast.style.background = '#FFFFFF';
  toast.style.borderLeft = `4px solid ${bgColors[type] || bgColors.info}`;
  toast.style.boxShadow = '0 10px 25px rgba(0,0,0,0.1)';
  toast.style.borderRadius = '8px';
  toast.style.padding = '12px 18px';
  toast.style.color = '#1E293B';
  toast.style.fontSize = '0.9rem';
  toast.style.fontWeight = '500';
  toast.style.maxWidth = '360px';
  toast.style.display = 'flex';
  toast.style.alignItems = 'center';
  toast.style.gap = '8px';
  toast.innerHTML = message;

  toastContainer.appendChild(toast);

  if (window.gsap) {
    gsap.from(toast, { x: 50, opacity: 0, duration: 0.3 });
  }

  setTimeout(() => {
    if (window.gsap) {
      gsap.to(toast, {
        opacity: 0,
        x: 50,
        duration: 0.3,
        onComplete: () => toast.remove()
      });
    } else {
      toast.remove();
    }
  }, 4000);
};

// ── Universal Table Sorting & Search Filter Engine ──────────────────────────
function parseCellValue(text, sortType = 'auto') {
  const clean = text.trim();
  if (!clean) return { type: 'empty', val: '' };

  if (sortType === 'number') {
    const num = parseFloat(clean.replace(/[^0-9.-]/g, ''));
    return { type: 'num', val: isNaN(num) ? 0 : num };
  }

  // Duration parser: e.g. "2h 30m", "45 mins", "1 Hour 15 Mins", "0 mins"
  const durMatch = clean.match(/(?:(\d+)\s*(?:h|hr|hour|hours))?\s*(?:(\d+)\s*(?:m|min|mins|minute|minutes))?/i);
  if (durMatch && (durMatch[1] !== undefined || durMatch[2] !== undefined) && /(?:h|m|min)/i.test(clean)) {
    const hours = parseInt(durMatch[1] || '0', 10);
    const mins = parseInt(durMatch[2] || '0', 10);
    return { type: 'num', val: (hours * 60) + mins };
  }

  // Time format (e.g. "01:30 PM", "11:45:20 AM")
  const timeMatch = clean.match(/^(\d{1,2}):(\d{2})(?::(\d{2}))?\s*(AM|PM)$/i);
  if (timeMatch) {
    let h = parseInt(timeMatch[1], 10);
    const m = parseInt(timeMatch[2], 10);
    const s = parseInt(timeMatch[3] || '0', 10);
    const meridiem = timeMatch[4].toUpperCase();
    if (meridiem === 'PM' && h < 12) h += 12;
    if (meridiem === 'AM' && h === 12) h = 0;
    return { type: 'num', val: (h * 3600) + (m * 60) + s };
  }

  // Pure numeric (integers, floats, counts)
  if (/^-?\d+(\.\d+)?$/.test(clean)) {
    return { type: 'num', val: parseFloat(clean) };
  }

  // Date parser
  const parsedDate = Date.parse(clean);
  if (!isNaN(parsedDate) && /[\/,-]/.test(clean)) {
    return { type: 'num', val: parsedDate };
  }

  // Default to text
  return { type: 'str', val: clean.toLowerCase() };
}

window.sortTable = function(table, colIndex, direction = 'asc', sortType = 'auto') {
  if (!table) return;
  const tbody = table.querySelector('tbody');
  if (!tbody) return;

  const rows = Array.from(tbody.querySelectorAll('tr')).filter(r => !r.querySelector('td[colspan]'));
  if (rows.length <= 1) return;

  rows.sort((rowA, rowB) => {
    const cellA = rowA.children[colIndex];
    const cellB = rowB.children[colIndex];
    if (!cellA || !cellB) return 0;

    const valA = cellA.dataset.sortVal ? parseCellValue(cellA.dataset.sortVal, sortType) : parseCellValue(cellA.textContent, sortType);
    const valB = cellB.dataset.sortVal ? parseCellValue(cellB.dataset.sortVal, sortType) : parseCellValue(cellB.textContent, sortType);

    let comparison = 0;
    if (valA.type === 'num' && valB.type === 'num') {
      comparison = valA.val - valB.val;
    } else {
      comparison = String(valA.val).localeCompare(String(valB.val), undefined, { numeric: true, sensitivity: 'base' });
    }

    return direction === 'asc' ? comparison : -comparison;
  });

  // Re-append rows in sorted order
  rows.forEach(r => tbody.appendChild(r));

  // Update header indicators
  const headers = table.querySelectorAll('thead th');
  headers.forEach((th, idx) => {
    if (th.classList.contains('sortable')) {
      th.removeAttribute('data-sort-dir');
      const icon = th.querySelector('.sort-icon');
      if (icon) icon.setAttribute('data-lucide', 'chevrons-up-down');
    }
  });

  const activeTh = headers[colIndex];
  if (activeTh && activeTh.classList.contains('sortable')) {
    activeTh.setAttribute('data-sort-dir', direction);
    const icon = activeTh.querySelector('.sort-icon');
    if (icon) icon.setAttribute('data-lucide', direction === 'asc' ? 'chevron-up' : 'chevron-down');
  }

  if (window.lucide) lucide.createIcons();
};

window.initTableSorting = function() {
  document.querySelectorAll('table.table-sortable, table.table-vt').forEach(table => {
    const headers = table.querySelectorAll('thead th.sortable');
    headers.forEach((th) => {
      // Ensure cursor pointer and sort icon
      th.style.cursor = 'pointer';
      th.style.userSelect = 'none';

      if (!th.querySelector('.sort-icon')) {
        const iconSpan = document.createElement('span');
        iconSpan.className = 'ms-1 d-inline-flex align-items-center text-muted';
        iconSpan.innerHTML = `<i data-lucide="chevrons-up-down" class="sort-icon" style="width: 14px; height: 14px;"></i>`;
        th.appendChild(iconSpan);
      }

      // Avoid double binding
      if (th._sortBound) return;
      th._sortBound = true;

      th.addEventListener('click', () => {
        const colIndex = Array.from(th.parentNode.children).indexOf(th);
        const currentDir = th.getAttribute('data-sort-dir');
        const newDir = currentDir === 'asc' ? 'desc' : 'asc';
        const sortType = th.getAttribute('data-sort-type') || 'auto';
        sortTable(table, colIndex, newDir, sortType);
      });
    });
  });

  // Connect dropdown selectors: <select class="table-sort-select" data-table="#tableId">
  document.querySelectorAll('.table-sort-select').forEach(sel => {
    if (sel._sortBound) return;
    sel._sortBound = true;

    sel.addEventListener('change', () => {
      const tableSelector = sel.getAttribute('data-table');
      const table = document.querySelector(tableSelector);
      if (!table || !sel.value) return;

      const [colIndexStr, dir, type] = sel.value.split(':');
      const colIndex = parseInt(colIndexStr, 10);
      const direction = dir || 'asc';
      const sortType = type || 'auto';
      sortTable(table, colIndex, direction, sortType);
    });
  });

  // Connect live search filters: <input class="table-search-input" data-table="#tableId">
  document.querySelectorAll('.table-search-input').forEach(input => {
    if (input._searchBound) return;
    input._searchBound = true;

    input.addEventListener('input', () => {
      const tableSelector = input.getAttribute('data-table');
      const table = document.querySelector(tableSelector);
      if (!table) return;

      const q = input.value.toLowerCase().trim();
      const rows = table.querySelectorAll('tbody tr:not(.empty-placeholder)');
      let matchCount = 0;

      rows.forEach(row => {
        const text = row.textContent.toLowerCase();
        const matches = text.includes(q);
        row.style.display = matches ? '' : 'none';
        if (matches) matchCount++;
      });

      // Show/hide empty search placeholder if needed
      let emptyMsg = table.querySelector('tbody tr.search-no-match');
      if (matchCount === 0 && rows.length > 0) {
        if (!emptyMsg) {
          emptyMsg = document.createElement('tr');
          emptyMsg.className = 'search-no-match';
          const colCount = table.querySelectorAll('thead th').length || 6;
          emptyMsg.innerHTML = `<td colspan="${colCount}" class="text-center text-muted py-4">No records matching "<strong>${input.value}</strong>"</td>`;
          table.querySelector('tbody').appendChild(emptyMsg);
        } else {
          emptyMsg.style.display = '';
          emptyMsg.querySelector('strong').textContent = input.value;
        }
      } else if (emptyMsg) {
        emptyMsg.style.display = 'none';
      }
    });
  });

  if (window.lucide) lucide.createIcons();
};

// Initialize table sorting and search on load
document.addEventListener('DOMContentLoaded', () => {
  initTableSorting();
});


