(function () {
  'use strict';

  var $ = function (selector, root) { return (root || document).querySelector(selector); };
  var $$ = function (selector, root) { return Array.prototype.slice.call((root || document).querySelectorAll(selector)); };
  var isMobileNav = function () { return window.matchMedia('(max-width: 64rem)').matches; };

  /* ---------- sidebar drawer ---------- */
  function initSidebar() {
    var sidebar = document.getElementById('sidebar');
    var overlay = document.getElementById('sidebarOverlay');
    var toggle = document.getElementById('navToggle');
    var close = document.getElementById('navClose');
    if (!sidebar || !toggle) return;
    var lastFocus = null;
    if (isMobileNav()) sidebar.setAttribute('aria-hidden', 'true');

    function openNav() {
      lastFocus = document.activeElement;
      sidebar.classList.add('is-open');
      sidebar.setAttribute('aria-hidden', 'false');
      if (overlay) overlay.classList.add('is-open');
      document.body.classList.add('nav-open');
      toggle.setAttribute('aria-expanded', 'true');
      var first = $('a, button', sidebar);
      if (first) first.focus();
    }

    function closeNav() {
      sidebar.classList.remove('is-open');
      if (isMobileNav()) sidebar.setAttribute('aria-hidden', 'true');
      if (overlay) overlay.classList.remove('is-open');
      document.body.classList.remove('nav-open');
      toggle.setAttribute('aria-expanded', 'false');
      if (lastFocus && typeof lastFocus.focus === 'function') lastFocus.focus();
    }

    toggle.addEventListener('click', function () {
      if (sidebar.classList.contains('is-open')) closeNav(); else openNav();
    });
    if (close) close.addEventListener('click', closeNav);
    if (overlay) overlay.addEventListener('click', closeNav);

    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape' && sidebar.classList.contains('is-open')) {
        closeNav();
        return;
      }
      if (event.key !== 'Tab' || !sidebar.classList.contains('is-open')) return;
      var focusables = $$('a[href], button:not([disabled])', sidebar).filter(function (el) {
        return el.offsetParent !== null;
      });
      if (!focusables.length) return;
      var first = focusables[0];
      var last = focusables[focusables.length - 1];
      if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
      } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
      }
    });

    $$('a', sidebar).forEach(function (link) {
      link.addEventListener('click', function () {
        if (isMobileNav()) closeNav();
      });
    });

    window.addEventListener('resize', function () {
      if (!isMobileNav()) {
        sidebar.removeAttribute('aria-hidden');
        sidebar.classList.remove('is-open');
        if (overlay) overlay.classList.remove('is-open');
        document.body.classList.remove('nav-open');
        toggle.setAttribute('aria-expanded', 'false');
      } else if (!sidebar.classList.contains('is-open')) {
        sidebar.setAttribute('aria-hidden', 'true');
      }
    });
  }

  /* ---------- dialogs ---------- */
  function openDialog(dialog) {
    if (!dialog || dialog.open) return;
    if (typeof dialog.showModal === 'function') dialog.showModal();
    else dialog.setAttribute('open', '');
    var field = $('input:not([type="hidden"]), select, textarea', dialog);
    if (field) field.focus();
  }

  function closeDialog(dialog) {
    if (!dialog) return;
    if (typeof dialog.close === 'function') dialog.close();
    else dialog.removeAttribute('open');
  }

  function initDialogs() {
    $$('[data-dialog-open]').forEach(function (trigger) {
      trigger.addEventListener('click', function () {
        var dialog = document.getElementById(trigger.dataset.dialogOpen);
        if (!dialog) return;

        Object.keys(trigger.dataset).forEach(function (key) {
          if (key === 'dialogOpen' || key === 'dialogTitle') return;
          var target = dialog.querySelector('[data-fill="' + key + '"]');
          if (!target) return;
          if (target instanceof HTMLInputElement || target instanceof HTMLSelectElement || target instanceof HTMLTextAreaElement) {
            target.value = trigger.dataset[key];
          } else {
            var value = trigger.dataset[key];
            var dateMatch = DATE_FULL_RE.exec(value);
            var info = dateMatch ? dateInfo(dateMatch) : null;
            target.textContent = info ? info.short : value;
            if (info) target.title = info.title;
          }
        });

        var title = dialog.querySelector('[data-dialog-title]');
        if (title && trigger.dataset.dialogTitle) title.textContent = trigger.dataset.dialogTitle;
        openDialog(dialog);
      });
    });

    $$('[data-dialog-close]').forEach(function (button) {
      button.addEventListener('click', function () {
        closeDialog(button.closest('dialog'));
      });
    });

    $$('dialog.dialog').forEach(function (dialog) {
      dialog.addEventListener('click', function (event) {
        if (event.target === dialog) closeDialog(dialog);
      });
      if (dialog.hasAttribute('data-auto-open')) openDialog(dialog);
    });
  }

  /* ---------- confirm destructive submits ---------- */
  function initConfirm() {
    var dialog = document.getElementById('confirmDialog');
    if (!dialog) return;
    var message = dialog.querySelector('[data-confirm-message]');
    var accept = dialog.querySelector('[data-confirm-accept]');
    var pending = null;
    var bypass = null;

    document.addEventListener('submit', function (event) {
      var form = event.target;
      if (!(form instanceof HTMLFormElement)) return;
      if (form === bypass) { bypass = null; return; }
      var text = form.getAttribute('data-confirm');
      if (!text) return;
      event.preventDefault();
      pending = form;
      if (message) message.textContent = text;
      if (typeof dialog.showModal === 'function') dialog.showModal();
      else dialog.setAttribute('open', '');
    });

    if (accept) {
      accept.addEventListener('click', function () {
        if (!pending) return;
        bypass = pending;
        pending.requestSubmit();
        pending = null;
        closeDialog(dialog);
      });
    }

    dialog.addEventListener('close', function () { pending = null; });
  }

  /* ---------- dropdown menus ---------- */
  function initMenus() {
    function closeAll() {
      $$('.menu-panel').forEach(function (panel) { panel.hidden = true; });
      $$('[data-menu-toggle]').forEach(function (toggle) {
        toggle.setAttribute('aria-expanded', 'false');
      });
    }

    function position(panel, toggle) {
      panel.classList.add('is-floating');
      var rect = toggle.getBoundingClientRect();
      var width = panel.offsetWidth;
      var height = panel.offsetHeight;
      var left = Math.max(8, Math.min(rect.right - width, window.innerWidth - width - 8));
      var top = rect.bottom + 4;
      if (top + height > window.innerHeight - 8) top = Math.max(8, rect.top - height - 4);
      panel.style.left = left + 'px';
      panel.style.top = top + 'px';
    }

    $$('[data-menu-toggle]').forEach(function (toggle) {
      toggle.addEventListener('click', function (event) {
        event.stopPropagation();
        var panel = toggle.nextElementSibling;
        if (!panel) return;
        var wasHidden = panel.hidden;
        closeAll();
        if (wasHidden) {
          panel.hidden = false;
          toggle.setAttribute('aria-expanded', 'true');
          position(panel, toggle);
        }
      });
    });

    $$('.menu-panel').forEach(function (panel) {
      panel.addEventListener('click', function (event) {
        event.stopPropagation();
        if (event.target.closest('button, a')) setTimeout(closeAll, 0);
      });
    });

    document.addEventListener('click', closeAll);
    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape') closeAll();
    });
    window.addEventListener('scroll', closeAll, true);
    window.addEventListener('resize', closeAll);
  }

  /* ---------- pager ---------- */
  function buildPager(pages, current, onChange) {
    var nav = document.createElement('nav');
    nav.className = 'pager';
    nav.setAttribute('aria-label', 'Pagination');

    function makeButton(label, target, options) {
      var button = document.createElement('button');
      options = options || {};
      button.type = 'button';
      button.textContent = label;
      if (options.label) button.setAttribute('aria-label', options.label);
      if (options.disabled) button.disabled = true;
      if (options.current) button.setAttribute('aria-current', 'page');
      button.addEventListener('click', function () { onChange(target); });
      return button;
    }

    nav.appendChild(makeButton('‹', current - 1, { disabled: current === 1, label: 'Previous page' }));
    var start = Math.max(1, current - 2);
    var end = Math.min(pages, start + 4);
    start = Math.max(1, end - 4);
    for (var i = start; i <= end; i++) {
      nav.appendChild(makeButton(String(i), i, { current: i === current, label: 'Page ' + i }));
    }
    nav.appendChild(makeButton('›', current + 1, { disabled: current === pages, label: 'Next page' }));
    return nav;
  }

  /* ---------- data tables: sort, filter, paginate ---------- */
  function initTables() {
    $$('table[data-table]').forEach(function (table) {
      var card = table.closest('[data-table-card]') || table.parentElement;
      var tbody = table.tBodies[0];
      if (!tbody) return;
      var allRows = Array.prototype.slice.call(tbody.rows).filter(function (row) {
        return !row.hasAttribute('data-empty-row');
      });
      if (!allRows.length) return;

      var pageSize = parseInt(table.dataset.pageSize || '10', 10);
      var search = card.querySelector('[data-table-search]');
      var filters = $$('[data-table-filter]', card);
      var footer = card.querySelector('[data-table-footer]');
      if (!footer) {
        footer = document.createElement('div');
        footer.className = 'table-footer';
        footer.setAttribute('data-table-footer', '');
        card.appendChild(footer);
      }

      var rows = allRows.slice();
      var page = 1;
      var sortColumn = -1;
      var sortDirection = 1;
      var emptyRow = null;

      function cellValue(row, column) {
        var cell = row.cells[column];
        if (!cell) return '';
        return cell.dataset.sortValue || cell.textContent.trim();
      }

      $$('th[data-sort]', table).forEach(function (th) {
        th.tabIndex = 0;
        th.title = 'Sort by ' + th.textContent.trim();

        function sortBy() {
          var column = th.cellIndex;
          if (sortColumn === column) sortDirection *= -1;
          else { sortColumn = column; sortDirection = 1; }

          $$('th', table).forEach(function (header) { header.removeAttribute('aria-sort'); });
          th.setAttribute('aria-sort', sortDirection === 1 ? 'ascending' : 'descending');

          var numeric = th.dataset.sort === 'num';
          rows.sort(function (a, b) {
            var av = cellValue(a, column);
            var bv = cellValue(b, column);
            if (numeric) {
              var an = parseFloat(av.replace(/[^\d.-]/g, '')) || 0;
              var bn = parseFloat(bv.replace(/[^\d.-]/g, '')) || 0;
              return (an - bn) * sortDirection;
            }
            return av.localeCompare(bv, undefined, { numeric: true }) * sortDirection;
          });
          page = 1;
          render();
        }

        th.addEventListener('click', sortBy);
        th.addEventListener('keydown', function (event) {
          if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            sortBy();
          }
        });
      });

      function matches(row) {
        var query = search ? search.value.trim().toLowerCase() : '';
        if (query && row.textContent.toLowerCase().indexOf(query) === -1) return false;
        for (var i = 0; i < filters.length; i++) {
          var filter = filters[i];
          var key = filter.dataset.tableFilter;
          if (key && filter.value && row.dataset[key] !== filter.value) return false;
        }
        return true;
      }

      function render() {
        var filtered = rows.filter(matches);
        var total = filtered.length;
        var pages = Math.max(1, Math.ceil(total / pageSize));
        if (page > pages) page = pages;
        var start = (page - 1) * pageSize;
        var visible = filtered.slice(start, start + pageSize);

        allRows.forEach(function (row) { row.hidden = true; });
        visible.forEach(function (row) {
          row.hidden = false;
          tbody.appendChild(row);
        });

        if (!emptyRow) {
          emptyRow = document.createElement('tr');
          emptyRow.setAttribute('data-empty-row', '');
          var cell = document.createElement('td');
          cell.colSpan = table.tHead && table.tHead.rows[0] ? table.tHead.rows[0].cells.length : 1;
          cell.className = 'table-empty';
          cell.textContent = 'No matching rows.';
          emptyRow.appendChild(cell);
        }
        tbody.appendChild(emptyRow);
        emptyRow.hidden = total !== 0;

        footer.innerHTML = '';
        var info = document.createElement('span');
        info.className = 'table-info';
        info.textContent = total
          ? 'Showing ' + (start + 1) + '-' + Math.min(start + pageSize, total) + ' of ' + total
          : 'No rows';
        footer.appendChild(info);
        if (pages > 1) {
          footer.appendChild(buildPager(pages, page, function (next) {
            page = next;
            render();
          }));
        }
      }

      if (search) search.addEventListener('input', function () { page = 1; render(); });
      filters.forEach(function (filter) {
        filter.addEventListener('change', function () { page = 1; render(); });
      });

      render();
    });
  }

  /* ---------- card lists: filter + paginate ---------- */
  function initCardLists() {
    $$('[data-card-list]').forEach(function (list) {
      var card = list.closest('[data-catalog-card]') || list.parentElement;
      var items = $$('[data-card-item]', list);
      if (!items.length) return;

      var pageSize = parseInt(list.dataset.pageSize || '12', 10);
      var search = card.querySelector('[data-card-search]');
      var chips = $$('[data-card-filter]', card);
      var footer = card.querySelector('[data-card-footer]');
      var category = '';
      var page = 1;
      var empty = null;

      chips.forEach(function (chip) {
        if (chip.getAttribute('aria-pressed') === 'true') category = chip.dataset.cardFilter || '';
        chip.addEventListener('click', function () {
          chips.forEach(function (other) { other.setAttribute('aria-pressed', 'false'); });
          chip.setAttribute('aria-pressed', 'true');
          category = chip.dataset.cardFilter || '';
          page = 1;
          render();
        });
      });

      function matches(item) {
        var query = search ? search.value.trim().toLowerCase() : '';
        if (query && item.textContent.toLowerCase().indexOf(query) === -1) return false;
        if (category && item.dataset.category !== category) return false;
        return true;
      }

      function render() {
        var filtered = items.filter(matches);
        var total = filtered.length;
        var pages = Math.max(1, Math.ceil(total / pageSize));
        if (page > pages) page = pages;
        var start = (page - 1) * pageSize;

        items.forEach(function (item) { item.hidden = true; });
        filtered.slice(start, start + pageSize).forEach(function (item) { item.hidden = false; });

        if (!empty) {
          empty = document.createElement('div');
          empty.className = 'empty';
          empty.innerHTML = '<p>No books match your filters.</p>';
          list.insertAdjacentElement('afterend', empty);
        }
        empty.hidden = total !== 0;

        if (!footer) return;
        footer.innerHTML = '';
        var info = document.createElement('span');
        info.className = 'table-info';
        info.textContent = total
          ? 'Showing ' + (start + 1) + '-' + Math.min(start + pageSize, total) + ' of ' + total
          : 'No books';
        footer.appendChild(info);
        if (pages > 1) {
          footer.appendChild(buildPager(pages, page, function (next) {
            page = next;
            render();
          }));
        }
      }

      if (search) search.addEventListener('input', function () { page = 1; render(); });
      render();
    });
  }

  /* ---------- collapsible chip filters ---------- */
  function initChipCollapse() {
    $$('[data-chips-toggle]').forEach(function (toggle) {
      var box = toggle.closest('[data-chips]');
      var extra = $$('[data-chip-extra]', box);
      if (!extra.length) return;
      toggle.hidden = false;
      toggle.addEventListener('click', function () {
        var show = toggle.getAttribute('aria-expanded') !== 'true';
        extra.forEach(function (chip) {
          // keep the active filter visible even when collapsed
          chip.hidden = !show && chip.getAttribute('aria-pressed') !== 'true';
        });
        toggle.setAttribute('aria-expanded', String(show));
        toggle.textContent = show ? 'Show less' : '+' + extra.length + ' more';
      });
    });
  }

  /* ---------- human-readable dates ---------- */
  var MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July',
    'August', 'September', 'October', 'November', 'December'];
  var MONTHS_SHORT = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul',
    'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
  var WEEKDAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
  var DATE_RE = /\b(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::(\d{2}))?)?\b/g;
  var DATE_FULL_RE = /^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::(\d{2}))?)?$/;

  function dateInfo(match) {
    var dt = new Date(+match[1], +match[2] - 1, +match[3], match[4] ? +match[4] : 0, match[5] ? +match[5] : 0);
    if (dt.getFullYear() !== +match[1] || dt.getMonth() !== +match[2] - 1 || dt.getDate() !== +match[3]) return null;
    var hasTime = match[4] !== undefined;
    var time = hasTime ? dt.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' }) : '';
    return {
      short: MONTHS_SHORT[dt.getMonth()] + ' ' + dt.getDate() + ', ' + dt.getFullYear() + (hasTime ? ', ' + time : ''),
      title: WEEKDAYS[dt.getDay()] + ', ' + MONTHS[dt.getMonth()] + ' ' + dt.getDate() + ', ' +
        dt.getFullYear() + (hasTime ? ' at ' + time : '')
    };
  }

  function humanizeTextNode(node) {
    var text = node.nodeValue;
    if (text.indexOf('-') === -1) return;
    var cell = node.parentElement ? node.parentElement.closest('td, th') : null;
    var wholeCell = cell ? cell.textContent.trim() : null;
    var frag = document.createDocumentFragment();
    var last = 0;
    var match;
    DATE_RE.lastIndex = 0;
    while ((match = DATE_RE.exec(text))) {
      var info = dateInfo(match);
      if (!info) continue;
      if (match.index > last) frag.appendChild(document.createTextNode(text.slice(last, match.index)));
      var el = document.createElement('time');
      el.className = 'date';
      el.dateTime = match[0].replace(' ', 'T');
      el.title = info.title;
      el.textContent = info.short;
      frag.appendChild(el);
      // keep date columns sorting chronologically
      if (wholeCell === match[0]) cell.dataset.sortValue = match[0];
      last = match.index + match[0].length;
    }
    if (!last) return;
    frag.appendChild(document.createTextNode(text.slice(last)));
    node.parentNode.replaceChild(frag, node);
  }

  function initDates() {
    var walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT, {
      acceptNode: function (node) {
        var parent = node.parentElement;
        if (parent && /^(SCRIPT|STYLE|NOSCRIPT|TEXTAREA)$/.test(parent.tagName)) {
          return NodeFilter.FILTER_REJECT;
        }
        return node.nodeValue.indexOf('-') !== -1 ? NodeFilter.FILTER_ACCEPT : NodeFilter.FILTER_SKIP;
      }
    });
    var nodes = [];
    while (walker.nextNode()) nodes.push(walker.currentNode);
    nodes.forEach(humanizeTextNode);
  }

  /* ---------- toasts ---------- */
  function initToasts() {
    $$('.toast').forEach(function (toast) {
      var close = $('[data-toast-close]', toast);
      var remove = function () {
        toast.classList.add('is-leaving');
        setTimeout(function () { toast.remove(); }, 200);
      };
      if (close) close.addEventListener('click', remove);
      setTimeout(remove, 5000);
    });
  }

  /* ---------- password visibility toggles ---------- */
  function initPasswordToggles() {
    $$('input[type="password"]').forEach(function (input) {
      var wrap = document.createElement('span');
      wrap.className = 'password-wrap';
      input.parentNode.insertBefore(wrap, input);
      wrap.appendChild(input);

      var button = document.createElement('button');
      button.type = 'button';
      button.className = 'icon-btn password-toggle';
      button.setAttribute('aria-label', 'Show password');
      button.setAttribute('aria-pressed', 'false');
      button.innerHTML = '<svg class="icon" aria-hidden="true"><use href="assets/icons.svg#i-eye"></use></svg>';
      wrap.appendChild(button);

      button.addEventListener('click', function () {
        var show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        button.setAttribute('aria-pressed', String(show));
        button.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        $('use', button).setAttribute('href', 'assets/icons.svg#i-' + (show ? 'eye-off' : 'eye'));
      });
    });
  }

  /* ---------- demo account chips ---------- */
  function initDemoAccounts() {
    $$('[data-fill-username]').forEach(function (chip) {
      chip.addEventListener('click', function () {
        var username = document.querySelector('input[name="username"]');
        var password = document.querySelector('input[name="password"]');
        if (username) username.value = chip.dataset.fillUsername;
        if (password) password.value = chip.dataset.fillPassword;
        if (username) username.focus();
      });
    });
  }

  initDates();
  initChipCollapse();
  initSidebar();
  initDialogs();
  initConfirm();
  initMenus();
  initTables();
  initCardLists();
  initToasts();
  initPasswordToggles();
  initDemoAccounts();
})();
