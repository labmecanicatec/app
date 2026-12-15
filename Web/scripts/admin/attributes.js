function AttributeManagement(opts) {
  var options = opts;

  var elements = {
    activeId: $('#activeId'),
    attributeList: $('#attributeList'),

    attributeCategory: $('#attributeCategory'),
    addCategory: $('#addCategory'),
    attributeType: $('#attributeType'),

    editName: $('#editName'),
    editUnlimited: $('#chkUnlimitedEdit'),
    editQuantity: $('#editQuantity'),

    addDialog: $('#addAttributeDialog'),
    editDialog: $('#editAttributeDialog'),
    deleteDialog: document.getElementById('deleteDialog'),
    deleteAttributeLabel: $('#deleteAttributeLabel'),

    addForm: $('#addAttributeForm'),
    form: $('#editAttributeForm'),
    deleteForm: $('#deleteForm'),

    limitScope: $('.limitScope'),
    attributeSecondary: $('.attributeSecondary'),
  };

  function RefreshAttributeList() {
    var categoryId = elements.attributeCategory.val();

    $.ajax({
      url: opts.changeCategoryUrl + categoryId,
      cache: false,
      beforeSend: function () {
        $('#indicator').removeClass('d-none').insertBefore(elements.attributeList);
        $(elements.attributeList).html('');
      },
    }).done(function (data) {
      $('#indicator').addClass('d-none');
      $(elements.attributeList).html(data);
    });
  }

  var pickers = {
    add: new EntityPicker(document.getElementById('addEntityPicker')),
    edit: new EntityPicker(document.getElementById('editEntityPicker')),
  };

  /**
   * A field that chooses entities of the category its select names. The
   * chosen entities belong to that category, so changing it clears them.
   */
  function entityField(picker, buttonId, inputsId, categorySelect) {
    var field = new EntitySelectionField({
      button: document.getElementById(buttonId),
      inputs: document.getElementById(inputsId),
      allText: options.allText,
    });

    field.button.addEventListener('click', function () {
      var categoryId = categorySelect.val();
      picker
        .open({
          title: field.button.dataset.entityPickerTitle,
          searchText: options.searchText[categoryId],
          // User names are long: one per line reads better than columns
          singleColumn: categoryId == options.categories.user,
          items: loadEntities(categoryId),
          selected: field.selection,
          returnFocusTo: field.button,
        })
        .then(function (selection) {
          if (selection) {
            field.set(selection);
          }
        });
    });
    categorySelect.on('change', function () {
      field.clear();
    });

    return field;
  }

  var fields = {
    add: {
      appliesTo: entityField(pickers.add, 'appliesTo', 'addAttributeEntityIds', elements.attributeCategory),
      secondary: entityField(
        pickers.add,
        'attributeSecondaryEntityDescription',
        'addAttributeSecondaryEntityIds',
        $('#attributeSecondaryCategory')
      ),
    },
    edit: {
      appliesTo: entityField(pickers.edit, 'editAppliesTo', 'editAttributeEntityIds', elements.attributeCategory),
      secondary: entityField(
        pickers.edit,
        'editAttributeSecondaryEntityDescription',
        'editAttributeSecondaryEntityIds',
        $('#editAttributeSecondaryCategory')
      ),
    },
  };

  AttributeManagement.prototype.init = function () {
    $('.save').click(function () {
      $(this).closest('form').submit();
    });

    RefreshAttributeList();

    elements.attributeCategory.change(function () {
      RefreshAttributeList();
    });

    elements.attributeList.on('click', 'a.update', function (e) {
      e.preventDefault();
      e.stopPropagation();
    });

    elements.attributeList.on('click', '.delete', function (e) {
      e.preventDefault();
      var attributeId = $(this).closest('tr').attr('attributeId');

      showDeleteDialog(attributeId);
    });

    $('#addAttributeButton').click(function (e) {
      e.preventDefault();
      fields.add.appliesTo.clear();
      fields.add.secondary.clear();
      $('span.error', elements.addDialog).remove();
      elements.addDialog.find(':text, :input[type="number"]').val('');
      elements.addCategory.val(elements.attributeCategory.val());
      elements.attributeType.trigger('change');
      elements.limitScope.prop('checked', false);
      showRelevantCategoryOptions();
      setDialogVisible(elements.addDialog, true);
    });

    elements.attributeType.on('change', function () {
      showRelevantAttributeOptions($(this).val(), elements.addDialog);
    });

    elements.attributeList.on('click', '.edit', function (e) {
      e.preventDefault();
      e.stopPropagation();
      var attributeId = $(this).closest('tr').attr('attributeId');
      var dataList = elements.attributeList.data('list');
      var selectedAttribute = dataList[attributeId];

      showEditDialog(selectedAttribute);
    });

    elements.limitScope.change(function () {
      elements.attributeSecondary.addClass('d-none');
      if (elements.limitScope.is(':checked')) {
        elements.attributeSecondary.removeClass('d-none');
      }
    });

    ConfigureAsyncForm(elements.addForm, defaultSubmitCallback, addAttributeHandler);
    ConfigureAsyncForm(elements.form, defaultSubmitCallback, editAttributeHandler);
    ConfigureAsyncForm(elements.deleteForm, defaultSubmitCallback, deleteAttributeHandler);
  };

  var showRelevantAttributeOptions = function (selectedType, optionsDiv) {
    $('.textBoxOptions', optionsDiv).find('div').not('.attributeUnique, .attributeSecondary').show();

    if (selectedType != opts.selectList) {
      $('.attributePossibleValues').hide();
    }

    if (selectedType == opts.selectList || selectedType == opts.date) {
      $('.attributeValidationExpression').hide();
    }

    if (selectedType == opts.checkbox) {
      $('.attributePossibleValues, .attributeValidationExpression').hide();
    }

    showRelevantCategoryOptions();
  };

  var addAttributeHandler = function () {
    elements.addForm.resetForm();
    setDialogVisible(elements.addDialog, false);
    RefreshAttributeList();
  };

  var editAttributeHandler = function () {
    elements.form.resetForm();
    setDialogVisible(elements.editDialog, false);
    RefreshAttributeList();
  };

  var deleteAttributeHandler = function () {
    setDialogVisible(elements.deleteDialog, false);
    RefreshAttributeList();
  };

  var showEditDialog = function (selectedAttribute) {
    showRelevantAttributeOptions(selectedAttribute.type, elements.editDialog);
    showRelevantCategoryOptions();

    $('.editAttributeType', elements.editDialog).hide();
    $('#editType' + selectedAttribute.type).show();

    $('#editAttributeLabel').val(HtmlDecode(selectedAttribute.label));
    $('#editAttributeRequired').prop('checked', selectedAttribute.required);
    $('#editAttributeUnique').prop('checked', selectedAttribute.unique);
    $('#editAttributeAdminOnly').prop('checked', selectedAttribute.adminOnly);

    $('#editAttributeRegex').val(selectedAttribute.regex);
    $('#editAttributePossibleValues').val(selectedAttribute.possibleValues);
    $('#editAttributeSortOrder').val(selectedAttribute.sortOrder);

    fields.edit.appliesTo.set(entitiesOf(selectedAttribute.entityIds, selectedAttribute.entityDescriptions));

    var limitScope = $('#editAttributeLimitScope');
    limitScope.prop('checked', false);
    fields.edit.secondary.clear();

    if (selectedAttribute.secondaryEntityIds.length > 0) {
      limitScope.prop('checked', true);
      limitScope.trigger('change');
      $('#editAttributeSecondaryCategory').val(selectedAttribute.secondaryCategory);
      fields.edit.secondary.set(
        entitiesOf(selectedAttribute.secondaryEntityIds, selectedAttribute.secondaryEntityDescriptions)
      );
    }

    $('#editAttributePrivate').prop('checked', selectedAttribute.isPrivate);

    setActiveId(selectedAttribute.id);

    setDialogVisible(elements.editDialog, true);
  };

  var showDeleteDialog = function (selectedAttributeId) {
    var dataList = elements.attributeList.data('list');
    var selectedAttribute = dataList[selectedAttributeId];

    elements.deleteAttributeLabel.text(HtmlDecode(selectedAttribute?.label ?? ''));

    setActiveId(selectedAttributeId);
    setDialogVisible(elements.deleteDialog, true);
  };

  var defaultSubmitCallback = function (form) {
    return options.submitUrl + '?aid=' + getActiveId() + '&action=' + form.attr('ajaxAction');
  };

  function setActiveId(id) {
    elements.activeId.val(id);
  }

  function getActiveId() {
    return elements.activeId.val();
  }

  var showRelevantCategoryOptions = function () {
    if (elements.attributeCategory.val() == options.categories.reservation) {
      $('.attributeUnique').hide();
      $('.attributeAdminOnly').show();
      $('.secondaryEntities, .attributeSecondary').addClass('d-none');
      $('.secondaryEntities').removeClass('d-none');
      $('.attributeIsPrivate').show();
      $('.attributeAdminOnlyHelp').show();
    } else {
      $('.attributeUnique').show();
      $('.secondaryEntities, .attributeSecondary').addClass('d-none');
      $('.attributeIsPrivate').hide();
      // "Admin only" is only enforced for reservation attributes so far
      $('.attributeAdminOnlyHelp').hide();
    }
  };

  /**
   * The chosen entities of an attribute, from the ids and the descriptions
   * the attribute list holds.
   */
  function entitiesOf(ids, descriptions) {
    return ids.map(function (id, i) {
      return { id: String(id), name: HtmlDecode(descriptions[i] ?? String(id)) };
    });
  }

  // Where each category's entities come from, and which fields hold
  // their id and name
  var entitySources = {};
  entitySources[options.categories.resource] = { url: options.resourcesUrl, id: 'Id', name: 'Name' };
  entitySources[options.categories.user] = { url: options.usersUrl, id: 'UserId', name: 'FullName' };
  entitySources[options.categories.resource_type] = { url: options.resourceTypesUrl, id: 'Id', name: 'Name' };

  var loadedEntities = {};

  /**
   * The entities of a category, loaded once per page.
   * @returns {Promise<Array<{id: string, name: string}>>}
   */
  function loadEntities(categoryId) {
    var source = entitySources[categoryId];
    if (!source) {
      return Promise.resolve([]);
    }

    if (!loadedEntities[categoryId]) {
      loadedEntities[categoryId] = fetch(source.url, {
        credentials: 'same-origin',
        headers: { Accept: 'application/json' },
      })
        .then(function (response) {
          if (!response.ok) {
            throw new Error('Could not load ' + source.url + ': ' + response.status);
          }
          return response.json();
        })
        .then(function (data) {
          return data.map(function (item) {
            // Names are stored entity-encoded
            return { id: String(item[source.id]), name: HtmlDecode(item[source.name]) };
          });
        })
        .catch(function (error) {
          // Try again the next time the picker opens
          delete loadedEntities[categoryId];
          throw error;
        });
    }

    return loadedEntities[categoryId];
  }
}
