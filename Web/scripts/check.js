/**
 * The page of resources and schedules (check.php).
 *
 * The page lists every resource and every panel. This script shows one view
 * at a time, chosen by the address fragment, and filters, sorts and pages the
 * table of resources in the browser:
 *
 *   (none)                    every resource
 *   #schedule-{id}            a schedule and its resources
 *   #schedule-{id}-type-{id}  the resources of one type in a schedule
 *   #resource-{id}            one resource
 */
const CheckPage = (() => {
  const PAGE_SIZE = 25;

  // the space between the navigation bar and a panel scrolled to, in pixels
  const SCROLL_GAP = 16;
  const ROUTE = /^#?(schedule|resource)-(\d+)(?:-type-(\d+))?$/;

  /**
   * The view that an address fragment names.
   *
   * @param {string} hash
   * @returns {{view: 'all'} | {view: 'schedule', scheduleId: string, typeId: string|null} | {view: 'resource', resourceId: string}}
   */
  function parseRoute(hash) {
    const match = ROUTE.exec(hash || '');
    if (!match) {
      return { view: 'all' };
    }
    if (match[1] === 'resource') {
      return match[3] === undefined ? { view: 'resource', resourceId: match[2] } : { view: 'all' };
    }
    return { view: 'schedule', scheduleId: match[2], typeId: match[3] === undefined ? null : match[3] };
  }

  /**
   * Replaces each %s of a translated text with the next value.
   */
  function format(text, ...values) {
    let next = 0;
    return String(text).replace(/%s/g, () => (next < values.length ? String(values[next++]) : ''));
  }

  /**
   * A text as the search compares it: without accents, in lower case and
   * with one space for every run of spaces, so that "salon" finds "Salón".
   */
  function searchable(value) {
    return (value || '').normalize('NFD').replace(/\p{M}/gu, '').replace(/\s+/g, ' ').trim().toLowerCase();
  }

  /**
   * The data of a table row that the filters and the sort read.
   */
  function readRow(element, attributeIds) {
    const data = element.dataset;
    const attributes = {};
    attributeIds.forEach((id) => {
      attributes[id] = element.getAttribute(`data-attribute-${id}`) || '';
    });

    return {
      element,
      id: data.resourceId,
      scheduleId: data.scheduleId,
      typeId: data.typeId,
      groups: (data.groups || '').split(' ').filter((group) => group !== ''),
      capacity: data.capacity === '' || data.capacity === undefined ? null : Number(data.capacity),
      approval: data.approval === '1',
      name: data.name || '',
      location: data.location || '',
      typeName: data.typeName || '',
      next: data.next || '',
      search: searchable(data.search),
      attributes,
    };
  }

  /**
   * Whether a row passes every filter. An empty filter value lets every row
   * pass.
   */
  function matches(row, filters) {
    const isSet = (value) => value !== undefined && value !== '';
    const search = searchable(filters.search);
    if (search !== '' && !row.search.includes(search)) {
      return false;
    }
    if (isSet(filters.schedule) && row.scheduleId !== filters.schedule) {
      return false;
    }
    if (isSet(filters.type) && row.typeId !== filters.type) {
      return false;
    }
    if (isSet(filters.group) && !row.groups.includes(filters.group)) {
      return false;
    }
    if (isSet(filters.capacity) && (row.capacity === null || row.capacity < Number(filters.capacity))) {
      return false;
    }
    if (isSet(filters.approval) && row.approval !== (filters.approval === '1')) {
      return false;
    }

    return Object.entries(filters.attributes || {}).every(([id, filter]) => {
      const wanted = searchable(filter.value);
      if (wanted === '') {
        return true;
      }
      const value = searchable(row.attributes[id]);
      return filter.match === 'contains' ? value.includes(wanted) : value === wanted;
    });
  }

  function compareText(a, b) {
    return a.localeCompare(b, undefined, { numeric: true, sensitivity: 'base' });
  }

  /**
   * Orders rows by the chosen key, then by name. Rows without the value go
   * last.
   */
  function compareRows(sortKey) {
    const byName = (a, b) => compareText(a.name, b.name);
    const lastIfEmpty = (a, b, empty) => (empty(a) === empty(b) ? 0 : empty(a) ? 1 : -1);

    switch (sortKey) {
      case 'capacity':
        return (a, b) =>
          lastIfEmpty(a, b, (row) => row.capacity === null) || (a.capacity ?? 0) - (b.capacity ?? 0) || byName(a, b);
      case 'location':
        return (a, b) =>
          lastIfEmpty(a, b, (row) => row.location === '') || compareText(a.location, b.location) || byName(a, b);
      case 'type':
        return (a, b) =>
          lastIfEmpty(a, b, (row) => row.typeName === '') || compareText(a.typeName, b.typeName) || byName(a, b);
      case 'next':
        // the times are in UTC as YYYY-MM-DD HH:MM, so they order as text
        return (a, b) =>
          lastIfEmpty(a, b, (row) => row.next === '') ||
          (a.next < b.next ? -1 : a.next > b.next ? 1 : 0) ||
          byName(a, b);
      default:
        return byName;
    }
  }

  /**
   * The first and last positions (counted from 1) and the page shown, for a
   * page number that may be out of range.
   */
  function pageRange(total, page, size = PAGE_SIZE) {
    const pages = Math.max(1, Math.ceil(total / size));
    const current = Math.min(Math.max(1, page), pages);
    const first = total === 0 ? 0 : (current - 1) * size + 1;
    const last = Math.min(total, current * size);
    return { first, last, page: current, pages };
  }

  function init(root, win = window) {
    const doc = root.ownerDocument;
    const text = root.dataset;
    const form = root.querySelector('#check-filters');
    const controls = Array.from(form.querySelectorAll('[data-filter]'));
    const control = (name) => form.querySelector(`[data-filter="${name}"]`);
    const attributeControls = controls.filter((element) => element.dataset.filter === 'attribute');
    const attributeIds = attributeControls.map((element) => element.dataset.attributeId);
    const tbody = root.querySelector('.check-table tbody');
    const rows = tbody ? Array.from(tbody.rows).map((element) => readRow(element, attributeIds)) : [];
    const results = root.querySelector('#check-results');
    const resultsTitle = root.querySelector('#check-results-title');
    const resultsCount = root.querySelector('#check-results-count');
    const table = root.querySelector('.check-table');
    const pagination = root.querySelector('#check-pagination');
    const empty = root.querySelector('#check-empty');
    const chips = root.querySelector('#check-chips');
    const chipList = chips.querySelector('.check-chip-list');
    const sortSelect = root.querySelector('#check-sort');
    const moreToggle = root.querySelector('#check-more-toggle');
    const moreFilters = root.querySelector('#check-more-filters');
    const panels = Array.from(root.querySelectorAll('.check-panel'));
    let route = parseRoute(win.location.hash);
    let page = 1;

    function labelOf(element) {
      const label = form.querySelector(`label[for="${element.id}"]`);
      return label ? label.textContent.trim() : '';
    }

    function valueTextOf(element) {
      if (element.tagName === 'SELECT') {
        const option = element.options[element.selectedIndex];
        return option ? option.textContent.trim() : element.value;
      }
      return element.value.trim();
    }

    function currentFilters() {
      const attributes = {};
      attributeControls.forEach((element) => {
        attributes[element.dataset.attributeId] = { value: element.value, match: element.dataset.match };
      });
      const valueOf = (name) => (control(name) ? control(name).value : '');

      return {
        search: valueOf('search'),
        schedule: valueOf('schedule'),
        type: valueOf('type'),
        group: valueOf('group'),
        capacity: valueOf('capacity'),
        approval: valueOf('approval'),
        attributes,
      };
    }

    function setMoreFiltersOpen(open) {
      moreFilters.hidden = !open;
      moreToggle.setAttribute('aria-expanded', String(open));
      moreToggle.textContent = open ? text.textFewerFilters : text.textMoreFilters;
    }

    function renderChips() {
      const active = controls.filter((element) => element.value.trim() !== '');
      chipList.replaceChildren(
        ...active.map((element) => {
          const item = doc.createElement('li');
          const button = doc.createElement('button');
          const description = `${labelOf(element)}: ${valueTextOf(element)}`;
          button.type = 'button';
          button.className = 'btn btn-sm btn-outline-primary rounded-pill';
          button.textContent = `${description} ×`;
          button.setAttribute('aria-label', format(text.textRemoveFilter, description));
          button.addEventListener('click', () => {
            element.value = '';
            onFilterChange(element);
          });
          item.append(button);
          return item;
        })
      );
      chips.hidden = active.length === 0;
    }

    function renderTable() {
      const filters = currentFilters();
      const visible = rows.filter((row) => matches(row, filters)).sort(compareRows(sortSelect.value));
      const range = pageRange(visible.length, page);
      page = range.page;

      rows.forEach((row) => {
        row.element.hidden = true;
      });
      visible.forEach((row, index) => {
        tbody.append(row.element);
        row.element.hidden = index < range.first - 1 || index >= range.last;
      });

      resultsCount.textContent = format(text.textCount, visible.length);
      if (table) {
        table.closest('.table-responsive').hidden = visible.length === 0;
        table.querySelectorAll('.check-col-schedule').forEach((cell) => {
          cell.classList.toggle('d-none', route.view === 'schedule');
        });
      }
      empty.hidden = visible.length > 0 || rows.length === 0;
      if (pagination) {
        pagination.hidden = range.pages <= 1;
        pagination.querySelector('#check-range').textContent = format(
          text.textShowing,
          range.first,
          range.last,
          visible.length
        );
        pagination.querySelector('#check-page').textContent = format(text.textPage, range.page, range.pages);
        setPageButton(pagination.querySelector('[data-action="previous-page"]'), range.page > 1);
        setPageButton(pagination.querySelector('[data-action="next-page"]'), range.page < range.pages);
      }
    }

    function setPageButton(button, enabled) {
      button.disabled = !enabled;
      button.parentElement.classList.toggle('disabled', !enabled);
    }

    function resultsTitleText() {
      if (route.view !== 'schedule') {
        return text.textAllResources;
      }
      const schedule = control('schedule');
      const type = control('type');
      const scheduleName = schedule ? valueTextOf(schedule) : '';
      return type && type.value !== '' ? `${scheduleName} · ${valueTextOf(type)}` : scheduleName;
    }

    function hasOption(select, value) {
      return Boolean(select) && Array.from(select.options).some((option) => option.value === value);
    }

    function applyRoute() {
      route = parseRoute(win.location.hash);
      if (route.view === 'resource' && !root.querySelector(`#resource-${route.resourceId}`)) {
        route = { view: 'all' };
      }
      if (route.view === 'schedule' && !hasOption(control('schedule'), route.scheduleId)) {
        route = { view: 'all' };
      }

      if (route.view === 'schedule') {
        control('schedule').value = route.scheduleId;
        if (route.typeId !== null && hasOption(control('type'), route.typeId)) {
          control('type').value = route.typeId;
        }
      } else if (route.view === 'all' && control('schedule')) {
        control('schedule').value = '';
      }

      panels.forEach((panel) => {
        const shownSchedule = route.view === 'schedule' && panel.dataset.scheduleId === route.scheduleId;
        const shownResource = route.view === 'resource' && panel.dataset.resourceId === route.resourceId;
        panel.hidden = !(shownSchedule || shownResource);
      });
      results.hidden = route.view === 'resource';
      resultsTitle.textContent = resultsTitleText();
      markCurrentTreeItem();
      page = 1;
      renderChips();
      renderTable();
    }

    function markCurrentTreeItem() {
      // a schedule shown with a filter by type is still its schedule
      let current = '#';
      if (route.view === 'schedule') {
        current = `#schedule-${route.scheduleId}`;
      } else if (route.view === 'resource') {
        current = `#resource-${route.resourceId}`;
      }
      root.querySelectorAll('.check-tree-item').forEach((link) => {
        const isCurrent = link.getAttribute('href') === current;
        // bg-primary takes the colour of the theme, unlike the active list item
        link.classList.toggle('bg-primary', isCurrent);
        link.classList.toggle('text-white', isCurrent);
        if (isCurrent) {
          link.setAttribute('aria-current', 'true');
        } else {
          link.removeAttribute('aria-current');
        }
      });
    }

    // A route the filters set keeps the page where it is, by the filters.
    // It is the hash, not a flag, as one change of the hash is both a
    // popstate and a hashchange event.
    let hashFromFilters = null;

    function navigate(hash) {
      hashFromFilters = hash;
      if (win.location.hash === hash) {
        applyRoute();
        return;
      }
      if (hash === '') {
        win.history.pushState(null, '', win.location.pathname + win.location.search);
        applyRoute();
        return;
      }
      win.location.hash = hash;
    }

    // The navigation bar stays on top of the page: the panel shown goes
    // under it, not behind it, as the browser would put it.
    function scrollToPanel() {
      const panel = panels.find((candidate) => !candidate.hidden);
      if (!panel) {
        return;
      }
      const bar = doc.querySelector('.sticky-top');
      const offset = (bar ? bar.getBoundingClientRect().height : 0) + SCROLL_GAP;
      win.scrollTo({ top: panel.getBoundingClientRect().top + win.scrollY - offset });
    }

    function onRouteChange() {
      applyRoute();
      if (win.location.hash !== hashFromFilters) {
        hashFromFilters = null;
        scrollToPanel();
      }
    }

    function onFilterChange(element) {
      const name = element.dataset.filter;
      if (name === 'schedule') {
        navigate(element.value === '' ? '' : `#schedule-${element.value}`);
        return;
      }
      if (name === 'type' && route.view === 'schedule') {
        navigate(`#schedule-${route.scheduleId}${element.value === '' ? '' : `-type-${element.value}`}`);
        return;
      }
      if (route.view === 'resource') {
        navigate(
          control('schedule') && control('schedule').value !== '' ? `#schedule-${control('schedule').value}` : ''
        );
        return;
      }
      page = 1;
      resultsTitle.textContent = resultsTitleText();
      renderChips();
      renderTable();
    }

    function clearFilters() {
      controls.forEach((element) => {
        element.value = '';
      });
      navigate('');
    }

    form.addEventListener('submit', (event) => event.preventDefault());
    controls.forEach((element) => {
      const eventName = element.tagName === 'SELECT' ? 'change' : 'input';
      element.addEventListener(eventName, () => onFilterChange(element));
    });
    sortSelect.addEventListener('change', () => {
      page = 1;
      renderTable();
    });
    moreToggle.addEventListener('click', () => setMoreFiltersOpen(moreFilters.hidden));
    root
      .querySelectorAll('[data-action="clear-filters"]')
      .forEach((button) => button.addEventListener('click', clearFilters));
    if (pagination) {
      pagination.querySelector('[data-action="previous-page"]').addEventListener('click', () => {
        page -= 1;
        renderTable();
      });
      pagination.querySelector('[data-action="next-page"]').addEventListener('click', () => {
        page += 1;
        renderTable();
      });
    }
    root.querySelectorAll('.check-tree-toggle').forEach((button) => {
      const list = doc.getElementById(button.getAttribute('aria-controls'));
      button.addEventListener('click', () => {
        const open = button.getAttribute('aria-expanded') !== 'true';
        const icon = button.querySelector('.bi');
        button.setAttribute('aria-expanded', String(open));
        icon.classList.toggle('bi-chevron-down', open);
        icon.classList.toggle('bi-chevron-right', !open);
        list.hidden = !open;
      });
    });
    win.addEventListener('hashchange', onRouteChange);
    win.addEventListener('popstate', onRouteChange);

    setMoreFiltersOpen(controls.some((element) => moreFilters.contains(element) && element.value !== ''));
    applyRoute();
    scrollToPanel();
    // the browser goes to the element of the hash when the page has loaded
    win.addEventListener('load', scrollToPanel, { once: true });
  }

  return { parseRoute, format, searchable, readRow, matches, compareRows, pageRange, init };
})();

globalThis.CheckPage = CheckPage;

document.addEventListener('DOMContentLoaded', () => {
  const root = document.getElementById('page-check');
  if (root) {
    CheckPage.init(root);
  }
});
