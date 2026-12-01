function ResourceGroupManagement(opts) {
  var options = opts;

  var elements = {
    groupDiv: $('#group-tree'),
    deleteResource: $('.remove-resource'),

    addGroupButton: $('#btnAddGroup'),
    addGroupForm: $('#addGroupForm'),

    activeId: $('#activeId'),

    renameForm: $('#renameForm'),
    renameDialog: document.getElementById('renameDialog'),
    newName: $('#editName'),

    deleteForm: $('#deleteForm'),
    deleteDialog: document.getElementById('deleteDialog'),

    addChildForm: $('#addChildForm'),
    addChildDialog: document.getElementById('addChildDialog'),

    groupResourcesDialog: document.getElementById('groupResourcesDialog'),
    groupResourcesForm: document.getElementById('groupResourcesForm'),
    groupResourcesSearch: document.getElementById('groupResourcesSearch'),
    groupResourcesList: document.getElementById('groupResourcesList'),
    groupResourcesEmpty: document.getElementById('groupResourcesEmpty'),

    moveGroupDialog: document.getElementById('moveGroupDialog'),
    moveGroupForm: document.getElementById('moveGroupForm'),
    moveGroupParent: document.getElementById('moveGroupParent'),
  };

  // Case and accent insensitive, so "camara" finds "Cámara".
  var normalizeSearchText = function (text) {
    return text
      .normalize('NFD')
      .replace(/[\u0300-\u036f]/g, '')
      .toLowerCase()
      .trim();
  };

  ResourceGroupManagement.prototype.init = function (groups) {
    $('.save').click(function () {
      $(this).closest('form').submit();
    });

    wireUpTree(groups);

    ConfigureAsyncForm(elements.addGroupForm, defaultSubmitCallback(elements.addGroupForm), onGroupAdded, null, {
      onBeforeSubmit: onBeforeAddGroup,
    });
    ConfigureAsyncForm(elements.renameForm, defaultSubmitCallback(elements.renameForm), hideDialogs, null, {
      onBeforeSubmit: onBeforeRename,
    });
    ConfigureAsyncForm(elements.deleteForm, defaultSubmitCallback(elements.deleteForm), hideDialogs, null, {
      onBeforeSubmit: onBeforeDelete,
    });
    ConfigureAsyncForm(elements.addChildForm, defaultSubmitCallback(elements.addChildForm), onChildGroupAdded, null, {
      onBeforeSubmit: onBeforeAddGroup,
    });

    wireUpGroupResourcesDialog();
    wireUpMoveGroupDialog();
    wireUpDialogFocus();
  };

  function wireUpTree(groups) {
    elements.groupDiv.tree({
      data: decodeNames(groups),
      saveState: false,
      // Groups and resources are managed from each group's actions menu, which works the same with
      // a mouse, a finger, the keyboard and a screen reader. Dragging is not used.
      dragAndDrop: false,
      selectable: false,
      autoOpen: true,
      // jqTree's default arrows are the characters ▼ and ►, and most fonts draw ► flatter than ▼.
      // A matching pair of Bootstrap Icons keeps both the same size. jqTree clones these elements.
      openedIcon: createToggleIcon('bi-caret-down-fill'),
      closedIcon: createToggleIcon('bi-caret-right-fill'),

      onCreateLi: function (node, $li) {
        $li.attr('node-id', node.id);

        var row = $li[0].querySelector('.jqtree-element');
        var title = row.querySelector('.jqtree-title');
        row.classList.add('align-items-center', 'rounded', 'px-1');
        title.classList.add('lh-base');

        if (node.type == 'resource') {
          $li.addClass('group-resource');
          title.classList.add('text-body');
          title.after(createRemoveResourceButton(node));
        } else {
          title.classList.add('fw-semibold');
          title.after(createGroupMenu(node));
          title.after(createGroupCount());
        }

        scheduleSummaryRefresh();
      },
    });

    elements.groupDiv.on('click', '.remove-resource', function () {
      removeResource(elements.groupDiv.tree('getNodeByHtmlElement', this));
    });

    wireUpResourceSearch();
    refreshSummaries();

    elements.addGroupButton.click(function (e) {
      e.preventDefault();
      elements.addGroupForm.submit();
    });
  }

  function createToggleIcon(iconClass) {
    var icon = document.createElement('i');
    icon.className = 'bi ' + iconClass;
    icon.setAttribute('aria-hidden', 'true');
    return icon;
  }

  function createGroupCount() {
    var count = document.createElement('span');
    count.className = 'group-count badge rounded-pill bg-primary text-white ms-2';
    return count;
  }

  var summaryRefreshPending = false;

  /**
   * jqTree recreates list items whenever nodes are added, moved or removed, so the counters are
   * refreshed once after each batch of changes instead of from every place that changes the tree.
   */
  function scheduleSummaryRefresh() {
    if (summaryRefreshPending) {
      return;
    }
    summaryRefreshPending = true;
    setTimeout(function () {
      summaryRefreshPending = false;
      refreshSummaries();
    }, 0);
  }

  /**
   * Shows how many resources each group holds (including subgroups) and, in the resource list,
   * which groups each resource belongs to. Resources outside every group cannot be reserved
   * when resource groups are in use, so they are flagged.
   */
  function refreshSummaries() {
    var root = elements.groupDiv.tree('getTree');
    if (!root) {
      return;
    }

    var groupsByResource = {};

    var countResources = function (groupNode) {
      var total = 0;
      groupNode.children.forEach(function (child) {
        if (child.type == 'resource') {
          total++;
          (groupsByResource[child.resource_id] = groupsByResource[child.resource_id] || []).push(groupNode.name);
        } else {
          total += countResources(child);
        }
      });

      if (groupNode.element) {
        var count = groupNode.element.querySelector(':scope > .jqtree-element .group-count');
        if (count) {
          count.textContent = total;
          count.title = options.resourcesText + ': ' + total;
        }
      }

      return total;
    };

    root.children.forEach(countResources);

    document.querySelectorAll('#resource-list-items .resource-item').forEach(function (item) {
      var groupNames = groupsByResource[item.getAttribute('resource-id')] || [];
      var badge = item.querySelector('.resource-group-count');
      if (groupNames.length) {
        badge.className = 'resource-group-count small text-body-secondary';
        badge.textContent = options.groupsText + ': ' + groupNames.length;
        badge.title = groupNames.join(', ');
      } else {
        badge.className = 'resource-group-count badge text-warning-emphasis bg-warning-subtle';
        badge.textContent = options.notInAnyGroupText;
        badge.title = '';
      }
    });
  }

  function wireUpResourceSearch() {
    var search = document.getElementById('resource-search');
    var items = document.querySelectorAll('#resource-list-items .resource-item');
    var empty = document.getElementById('resource-search-empty');
    var counter = document.getElementById('resource-list-count');

    var names = Array.prototype.map.call(items, function (item) {
      return normalizeSearchText(item.querySelector('.resource-name').textContent);
    });

    var applyFilter = function () {
      var term = normalizeSearchText(search.value);
      var shown = 0;
      items.forEach(function (item, index) {
        var matches = term === '' || names[index].indexOf(term) !== -1;
        item.classList.toggle('d-none', !matches);
        if (matches) {
          shown++;
        }
      });

      empty.classList.toggle('d-none', shown > 0 || items.length === 0);
      counter.textContent = term === '' ? items.length : shown + ' / ' + items.length;
    };

    search.addEventListener('input', applyFilter);
    search.addEventListener('keydown', function (e) {
      // Enter must not submit anything on this page; Escape clears the search.
      if (e.key === 'Enter') {
        e.preventDefault();
      }
      if (e.key === 'Escape' && search.value !== '') {
        search.value = '';
        applyFilter();
      }
    });

    applyFilter();
  }

  /**
   * "Add resources" dialog: lists every resource with a checkbox, checked when it is already in
   * the group. Works the same with a mouse, a finger, the keyboard and a screen reader, and lets
   * several resources be added to or removed from the group at once.
   */
  function wireUpGroupResourcesDialog() {
    elements.groupResourcesSearch.addEventListener('input', filterGroupResources);
    elements.groupResourcesSearch.addEventListener('keydown', function (e) {
      // Enter must not save the dialog while searching.
      if (e.key === 'Enter') {
        e.preventDefault();
      }
    });

    elements.groupResourcesDialog.addEventListener('shown.bs.modal', function () {
      elements.groupResourcesSearch.focus();
    });

    elements.groupResourcesForm.addEventListener('submit', function (e) {
      e.preventDefault();
      saveGroupResources();
      setDialogVisible(elements.groupResourcesDialog, false);
    });
  }

  function getGroupResourceNodes(groupNode) {
    var nodes = {};
    groupNode.children.forEach(function (child) {
      if (child.type == 'resource') {
        nodes[child.resource_id] = child;
      }
    });
    return nodes;
  }

  var groupResourcesNode = null;

  function showGroupResources(node) {
    groupResourcesNode = node;
    elements.groupResourcesSearch.value = '';

    var inGroup = getGroupResourceNodes(node);
    var list = elements.groupResourcesList;
    list.replaceChildren();

    document.querySelectorAll('#resource-list-items .resource-item').forEach(function (item) {
      var resourceId = item.getAttribute('resource-id');
      var name = item.querySelector('.resource-name').textContent.trim();

      var checkbox = document.createElement('input');
      checkbox.type = 'checkbox';
      checkbox.className = 'form-check-input flex-shrink-0 mt-0';
      checkbox.value = resourceId;
      checkbox.checked = Object.prototype.hasOwnProperty.call(inGroup, resourceId);

      var label = document.createElement('span');
      label.textContent = name;

      var row = document.createElement('label');
      row.className = 'list-group-item list-group-item-action d-flex align-items-center gap-2';
      row.setAttribute('data-search', normalizeSearchText(name));
      row.append(checkbox, label);
      list.append(row);
    });

    filterGroupResources();
    openGroupDialog(elements.groupResourcesDialog, node);
  }

  function filterGroupResources() {
    var term = normalizeSearchText(elements.groupResourcesSearch.value);
    var shown = 0;
    elements.groupResourcesList.querySelectorAll('label').forEach(function (row) {
      var matches = term === '' || row.getAttribute('data-search').indexOf(term) !== -1;
      row.classList.toggle('d-none', !matches);
      if (matches) {
        shown++;
      }
    });
    elements.groupResourcesEmpty.classList.toggle('d-none', shown > 0);
  }

  function saveGroupResources() {
    var groupNode = groupResourcesNode;
    groupResourcesNode = null;
    if (!groupNode) {
      return;
    }

    var inGroup = getGroupResourceNodes(groupNode);
    elements.groupResourcesList.querySelectorAll('input[type=checkbox]').forEach(function (checkbox) {
      var resourceId = checkbox.value;
      var resourceNode = inGroup[resourceId];

      if (checkbox.checked && !resourceNode) {
        addResource(groupNode, $('#resource-list-items .resource-item[resource-id="' + resourceId + '"]'));
      } else if (!checkbox.checked && resourceNode) {
        removeResource(resourceNode);
      }
    });
  }

  /**
   * "Move" dialog: picks the group's new parent (or the top level) from a list. There is no
   * position to choose: the server only stores each group's parent, not its order among siblings.
   */
  function wireUpMoveGroupDialog() {
    elements.moveGroupForm.addEventListener('submit', function (e) {
      e.preventDefault();
      saveMoveGroup();
      setDialogVisible(elements.moveGroupDialog, false);
    });
  }

  var moveGroupNode = null;
  // Candidate parents by <option> value; null is the top level.
  var moveGroupTargets = [];

  function showMoveGroup(node) {
    moveGroupNode = node;
    moveGroupTargets = [null];

    var select = elements.moveGroupParent;
    select.replaceChildren(new Option(options.topLevelText, '0'));

    var addOptions = function (parent, depth) {
      parent.children.forEach(function (child) {
        // A group cannot be moved into itself or into one of its own subgroups.
        if (child.type == 'resource' || child === node) {
          return;
        }

        moveGroupTargets.push(child);
        var indent = '  '.repeat(depth);
        select.append(new Option(indent + child.name, String(moveGroupTargets.length - 1)));
        addOptions(child, depth + 1);
      });
    };
    addOptions(elements.groupDiv.tree('getTree'), 0);

    var currentParent = node.parent && node.parent.parent ? node.parent : null;
    select.value = String(Math.max(0, moveGroupTargets.indexOf(currentParent)));

    openGroupDialog(elements.moveGroupDialog, node);
  }

  function saveMoveGroup() {
    var node = moveGroupNode;
    var target = moveGroupTargets[Number(elements.moveGroupParent.value)];
    moveGroupNode = null;
    moveGroupTargets = [];

    var previousParent = node ? node.parent : null;
    var currentParent = previousParent && previousParent.parent ? previousParent : null;
    if (!node || target === undefined || target === currentParent) {
      return;
    }

    if (target) {
      elements.groupDiv.tree('moveNode', node, target, 'inside');
      elements.groupDiv.tree('openNode', target, false);
    } else {
      // To the top level: after the last top-level group (the moved one is not among them).
      var topLevel = elements.groupDiv.tree('getTree').children;
      elements.groupDiv.tree('moveNode', node, topLevel[topLevel.length - 1], 'after');
    }

    PerformAsyncPost(
      getMoveNodeUrl(target ? target.id : null, node.id, previousParent.id, node.type, opts.actions.moveNode),
      {
        done: function (data) {},
      }
    );
  }

  function createRemoveResourceButton(node) {
    var button = document.createElement('button');
    button.type = 'button';
    button.className = 'remove-resource btn btn-sm btn-link link-danger py-0 px-1 ms-1';
    button.setAttribute('aria-label', options.removeText + ': ' + node.name);
    button.title = options.removeText;

    var icon = document.createElement('i');
    icon.className = 'bi bi-x-lg';
    icon.setAttribute('aria-hidden', 'true');
    button.append(icon);

    return button;
  }

  function createGroupMenu(node) {
    var menu = document.createElement('div');
    menu.className = 'dropdown d-inline-block group-menu ms-1';

    var button = document.createElement('button');
    button.type = 'button';
    button.className = 'btn btn-sm btn-link link-primary py-0 px-1';
    button.setAttribute('data-bs-toggle', 'dropdown');
    button.setAttribute('aria-expanded', 'false');
    button.setAttribute('aria-label', options.actionsText);
    button.title = options.actionsText;

    var buttonIcon = document.createElement('i');
    buttonIcon.className = 'bi bi-pencil-square';
    buttonIcon.setAttribute('aria-hidden', 'true');
    button.append(buttonIcon);

    var list = document.createElement('ul');
    list.className = 'dropdown-menu';

    [
      { icon: 'bi-box-arrow-in-down-right', text: options.addResourcesText, handler: showGroupResources },
      { icon: 'bi-plus-lg', text: options.addChildText, handler: showAddChild },
      { icon: 'bi-pencil', text: options.renameText, handler: showRename },
      { icon: 'bi-arrows-move', text: options.moveText, handler: showMoveGroup },
      { divider: true },
      { icon: 'bi-trash3', text: options.deleteText, handler: showDelete, className: 'text-danger' },
    ].forEach(function (item) {
      var listItem = document.createElement('li');
      if (item.divider) {
        var divider = document.createElement('hr');
        divider.className = 'dropdown-divider';
        listItem.append(divider);
        list.append(listItem);
        return;
      }

      var link = document.createElement('a');
      link.className = 'dropdown-item ' + (item.className || '');
      link.href = '#';
      link.addEventListener('click', function (e) {
        e.preventDefault();
        item.handler(node);
      });

      var icon = document.createElement('i');
      icon.className = 'bi me-2 ' + item.icon;
      icon.setAttribute('aria-hidden', 'true');

      var label = document.createElement('span');
      label.textContent = item.text;

      link.append(icon, label);

      listItem.append(link);
      list.append(listItem);
    });

    menu.append(button, list);

    return menu;
  }

  // Group the rename, delete or add child dialog acts on. Kept as a node rather than looked up by
  // activeId: getNodeById() is type sensitive and the hidden field holds a string.
  var activeGroupNode = null;

  // Group whose actions button gets the focus back when its dialog closes.
  var dialogGroupNode = null;

  /**
   * Opens one of the group dialogs, showing the group's name in its title.
   */
  function openGroupDialog(dialog, node) {
    dialogGroupNode = node;
    dialog.querySelector('.group-dialog-name').textContent = node.name;
    setDialogVisible(dialog, true);
  }

  /**
   * The dialogs are opened from code, so Bootstrap does not return the focus to anything when they
   * close: it stayed on the clicked button while Bootstrap set aria-hidden on the dialog, which
   * browsers block ("Blocked aria-hidden on an element because its descendant retained focus").
   * The focus leaves the dialog as soon as it starts closing (moving it elsewhere at that point
   * would be pulled back by Bootstrap's focus trap, still active) and goes back to the group's
   * actions button once it is closed, or nowhere if the group was deleted.
   */
  function wireUpDialogFocus() {
    [
      elements.renameDialog,
      elements.deleteDialog,
      elements.addChildDialog,
      elements.groupResourcesDialog,
      elements.moveGroupDialog,
    ].forEach(function (dialog) {
      dialog.addEventListener('hide.bs.modal', function () {
        if (dialog.contains(document.activeElement)) {
          document.activeElement.blur();
        }
      });

      dialog.addEventListener('hidden.bs.modal', function () {
        var node = dialogGroupNode;
        dialogGroupNode = null;
        var row = node && node.element && document.contains(node.element) ? node.element : null;
        var button = row ? row.querySelector(':scope > .jqtree-element .group-menu > button') : null;
        if (button) {
          button.focus();
        }
      });
    });
  }

  function showRename(node) {
    activeGroupNode = node;
    elements.activeId.val(node.id);
    openGroupDialog(elements.renameDialog, node);

    elements.newName.val(node.name);
  }

  function showDelete(node) {
    activeGroupNode = node;
    elements.activeId.val(node.id);
    openGroupDialog(elements.deleteDialog, node);
  }

  function showAddChild(node) {
    activeGroupNode = node;
    elements.activeId.val(node.id);
    $('#groupParentId').val(node.id);
    $('#childName').val('');
    $('#childName').focus();
    openGroupDialog(elements.addChildDialog, node);
  }

  function onBeforeRename(arr, $form, options) {
    elements.groupDiv.tree('updateNode', activeGroupNode, elements.newName.val());
  }

  function onBeforeDelete(arr, $form, options) {
    elements.groupDiv.tree('removeNode', activeGroupNode);
    scheduleSummaryRefresh();
  }

  function addResource(targetNode, resourceElement) {
    var resourceId = resourceElement.attr('resource-id');
    if (canAddResource(targetNode, resourceId)) {
      PerformAsyncPost(getResourceActionUrl(targetNode.id, resourceId, opts.actions.addResource), {
        done: function (data) {},
      });

      elements.groupDiv.tree(
        'appendNode',
        {
          label: resourceElement.attr('resource-name'),
          // Same id format as ResourceGroupAssignment so it cannot clash with a group id.
          id: 'resource-' + targetNode.id + '-' + resourceId,
          group_id: targetNode.id,
          resource_id: resourceId,
          type: 'resource',
        },
        targetNode
      );
      // jqTree creates a group that just got its first child closed; show the new resource.
      elements.groupDiv.tree('openNode', targetNode, false);
    }
  }

  function removeResource(resourceNode) {
    var resourceId = resourceNode.resource_id;
    PerformAsyncPost(getResourceActionUrl(resourceNode.group_id, resourceId, opts.actions.removeResource), {
      done: function (data) {},
    });

    elements.groupDiv.tree('removeNode', resourceNode);
    scheduleSummaryRefresh();
  }

  function canAddResource(targetNode, resourceId) {
    var canAdd = true;
    $.each(targetNode.children, function (index, value) {
      if (value.resource_id && value.resource_id == resourceId) {
        canAdd = false;
      }
    });
    return canAdd;
  }

  function onGroupAdded(data) {
    var parentNode = null;

    data = decodeNames([JSON.parse(data)])[0];
    if (data.parent_id && data.parent_id != null && data.parent_id != '') {
      parentNode = elements.groupDiv.tree('getNodeById', data.parent_id);
    }
    elements.groupDiv.tree('appendNode', data, parentNode);
  }

  function onChildGroupAdded(data) {
    onGroupAdded(data);

    hideDialogs();
  }

  function onBeforeAddGroup(arr, $form, options) {
    var newGroup = $form.find('.new-group').first();
    var groupName = $.trim(newGroup.val());

    if (groupName != '') {
      $form.find('.new-group').val('');
      return true;
    }

    return false;
  }

  function hideDialogs() {
    document.querySelectorAll('div.modal.show').forEach((el) => setDialogVisible(el, false));
  }

  function getMoveNodeUrl(targetNodeId, movedNodeId, previousId, type, action) {
    return (
      options.submitUrl +
      '?gid=' +
      targetNodeId +
      '&nid=' +
      movedNodeId +
      '&type=' +
      type +
      '&pid=' +
      previousId +
      '&action=' +
      action
    );
  }

  var getResourceActionUrl = function (targetGroupId, resourceId, action) {
    return options.submitUrl + '?gid=' + targetGroupId + '&rid=' + resourceId + '&action=' + action;
  };

  var defaultSubmitCallback = function (form) {
    return function () {
      return options.submitUrl + '?action=' + form.attr('ajaxAction') + '&nid=' + elements.activeId.val();
    };
  };
}
