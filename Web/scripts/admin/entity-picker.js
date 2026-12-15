/**
 * EntityPicker
 *
 * Chooses several entities (resources, resource types or users) from a list
 * that can be long. It opens a native <dialog> with a search box, an
 * All / Selected / Not selected filter and a list of checkboxes; nothing
 * changes until the update button is pressed. It looks and behaves like the
 * "Add resources" dialog of the resource groups page (resource-groups.js).
 *
 * The markup is tpl/Admin/Attributes/entity_picker.tpl. Put the <dialog>
 * inside the Bootstrap modal element it is opened from: Bootstrap's focus trap
 * only lets focus move inside that element.
 *
 * An entity is { id: string, name: string }, with the name already decoded.
 */
class EntityPicker {
  /**
   * @param {HTMLDialogElement} dialog
   */
  constructor(dialog) {
    const part = (name) => dialog.querySelector(`[data-entity-picker="${name}"]`);

    this.dialog = dialog;
    this.title = part('title');
    this.search = part('search');
    this.searchLabel = part('search-label');
    this.count = part('count');
    this.list = part('list');
    this.message = part('message');
    this.applyButton = part('apply');
    this.filters = dialog.querySelectorAll('input.btn-check');
    this.messages = {
      selected: dialog.dataset.messageSelected,
      loading: dialog.dataset.messageLoading,
      loadError: dialog.dataset.messageLoadError,
      empty: dialog.dataset.messageEmpty,
    };

    /** The entities of the list, once loaded */
    this.items = [];
    /** Chosen entities the list does not hold: they stay chosen, with no row to untick them */
    this.missing = [];
    this.loaded = false;
    this.resolve = null;
    this.result = null;
    this.returnFocusTo = null;
    /** Tells the entities of the latest open() from those of an earlier one */
    this.request = 0;

    this.bindEvents();
  }

  bindEvents() {
    this.dialog.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') {
        // The <dialog> closes itself; stop the Bootstrap modal around it from closing too
        e.stopPropagation();
      }
    });

    // A click on the backdrop has the <dialog> itself as its target
    this.dialog.addEventListener('click', (e) => {
      if (e.target === this.dialog) {
        this.dialog.close();
      }
    });

    // Focus can only return to the page once the <dialog> has closed
    this.dialog.addEventListener('close', () => {
      const result = this.result;
      this.result = null;
      this.finish(result);
    });

    this.dialog.querySelectorAll('[data-entity-picker="cancel"]').forEach((button) => {
      button.addEventListener('click', () => this.dialog.close());
    });

    this.applyButton.addEventListener('click', () => {
      this.result = this.selection();
      this.dialog.close();
    });

    this.search.addEventListener('input', () => this.applyFilter());

    // Enter in the search box must not submit anything
    this.search.addEventListener('keydown', (e) => {
      if (e.key === 'Enter') {
        e.preventDefault();
      }
    });

    this.filters.forEach((filter) => filter.addEventListener('change', () => this.applyFilter()));

    // Ticking an entity only updates the count. The filter is applied again when the search or
    // the filter changes: a row that vanished as soon as it was ticked would be disorienting.
    this.list.addEventListener('change', () => this.updateCount());
  }

  /**
   * @param {Object} request
   * @param {string} request.title What is being chosen, e.g. "Applies To"
   * @param {string} request.searchText Label and placeholder of the search box
   * @param {boolean} [request.singleColumn] One entity per line, for long names such as users
   * @param {Promise<Array<{id: string, name: string}>>} request.items
   * @param {Array<{id: string, name: string}>} [request.selected]
   * @param {HTMLElement} [request.returnFocusTo] Focused again when the picker closes
   * @returns {Promise<Array<{id: string, name: string}>|null>} The chosen entities,
   *   or null when the picker is closed without updating
   */
  open({ title, searchText, singleColumn = false, items, selected = [], returnFocusTo = null }) {
    const request = ++this.request;

    this.title.textContent = title;
    this.searchLabel.textContent = searchText;
    this.search.placeholder = searchText;
    this.search.value = '';
    this.filters[0].checked = true;
    this.list.classList.toggle('selection-list-single', singleColumn);
    this.returnFocusTo = returnFocusTo;
    this.showLoading();

    this.dialog.showModal();
    this.search.focus();

    Promise.resolve(items).then(
      (loaded) => request === this.request && this.showItems(loaded, selected),
      () => request === this.request && this.setMessage(this.messages.loadError)
    );

    return new Promise((resolve) => {
      this.resolve = resolve;
    });
  }

  finish(result) {
    this.resolve?.(result);
    this.resolve = null;
    this.returnFocusTo?.focus();
    this.returnFocusTo = null;
  }

  showLoading() {
    this.items = [];
    this.missing = [];
    this.loaded = false;
    this.list.replaceChildren();
    this.list.setAttribute('aria-busy', 'true');
    this.applyButton.disabled = true;
    this.count.textContent = '';
    this.setMessage(this.messages.loading);
  }

  /**
   * @param {string|null} text The message below the list, or null for none
   */
  setMessage(text) {
    this.list.removeAttribute('aria-busy');
    this.message.textContent = text ?? '';
    this.message.classList.toggle('d-none', text === null);
  }

  showItems(items, selected) {
    const selectedIds = new Set(selected.map((entity) => String(entity.id)));
    const listedIds = new Set(items.map((item) => item.id));

    this.items = items;
    this.missing = selected.filter((entity) => !listedIds.has(String(entity.id)));
    this.loaded = true;

    // The same rows as the "Add resources" dialog of the resource groups page
    const rows = items.map((item) => {
      const checkbox = document.createElement('input');
      checkbox.type = 'checkbox';
      checkbox.className = 'form-check-input flex-shrink-0 mt-0';
      checkbox.value = item.id;
      checkbox.checked = selectedIds.has(item.id);

      const name = document.createElement('span');
      name.className = 'text-break';
      name.textContent = item.name;

      const row = document.createElement('label');
      row.className = 'd-flex align-items-center gap-2 px-2 py-1 rounded';
      row.dataset.search = EntityPicker.normalize(item.name);
      row.append(checkbox, name);
      return row;
    });

    this.list.replaceChildren(...rows);
    this.applyButton.disabled = false;
    this.applyFilter();
    this.updateCount();
  }

  /**
   * Shows the entities that match the search and the All / Selected / Not selected filter.
   */
  applyFilter() {
    if (!this.loaded) {
      // Keep the loading or error message
      return;
    }

    const term = EntityPicker.normalize(this.search.value);
    const filter = this.dialog.querySelector('input.btn-check:checked')?.value ?? 'all';
    let shown = 0;

    this.list.querySelectorAll('label').forEach((row) => {
      const checked = row.querySelector('input').checked;
      const matches =
        EntityPicker.matches(row.dataset.search, term) && (filter === 'all' || checked === (filter === 'selected'));
      // A class, not the hidden attribute: the d-flex of the row would override it
      row.classList.toggle('d-none', !matches);
      if (matches) {
        shown++;
      }
    });

    this.setMessage(shown > 0 ? null : this.messages.empty);
  }

  updateCount() {
    const chosen = this.checkedIds().size + this.missing.length;
    this.count.textContent = `${this.messages.selected}: ${chosen} / ${this.items.length}`;
  }

  checkedIds() {
    return new Set(Array.from(this.list.querySelectorAll('input:checked'), (checkbox) => checkbox.value));
  }

  /**
   * The chosen entities, in list order, then those the list does not hold.
   */
  selection() {
    const checked = this.checkedIds();
    return this.items.filter((item) => checked.has(item.id)).concat(this.missing);
  }

  /**
   * Lower case and without accents, so "jose" finds "José".
   */
  static normalize(text) {
    return String(text ?? '')
      .normalize('NFD')
      .replace(/[\u0300-\u036f]/g, '')
      .toLocaleLowerCase()
      .trim();
  }

  /**
   * True when the text holds every word of the search, in any order.
   * Both must already be normalized.
   */
  static matches(text, term) {
    return term
      .split(/\s+/)
      .filter((word) => word !== '')
      .every((word) => text.includes(word));
  }
}

/**
 * The field of a form that shows the chosen entities on its trigger button
 * and submits their ids as hidden inputs.
 */
class EntitySelectionField {
  /**
   * @param {Object} config
   * @param {HTMLButtonElement} config.button Opens the picker and shows the choice
   * @param {HTMLElement} config.inputs Receives one hidden input per chosen entity
   * @param {string} config.allText Shown when nothing is chosen
   */
  constructor({ button, inputs, allText }) {
    this.button = button;
    this.inputs = inputs;
    this.formName = inputs.dataset.formName;
    this.allText = allText;
    this.selection = [];
    this.set([]);
  }

  set(selection) {
    this.selection = selection;

    this.inputs.replaceChildren(
      ...selection.map((entity) => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = this.formName;
        input.value = entity.id;
        return input;
      })
    );

    this.showSummary();
  }

  clear() {
    this.set([]);
  }

  /**
   * One name per line. A comma, for screen readers only, keeps the names
   * apart when they are read as the button's name.
   */
  showSummary() {
    if (this.selection.length === 0) {
      this.button.textContent = this.allText;
      return;
    }

    this.button.replaceChildren(
      ...this.selection.map((entity, i) => {
        const line = document.createElement('span');
        line.className = 'd-block';
        line.textContent = entity.name;
        if (i < this.selection.length - 1) {
          const separator = document.createElement('span');
          separator.className = 'visually-hidden';
          separator.textContent = ',';
          line.append(separator);
        }
        return line;
      })
    );
  }
}
