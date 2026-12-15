{* Picker for several resources, resource types or users (EntityPicker in
   Web/scripts/admin/entity-picker.js). It looks like the "Add resources"
   dialog of the resource groups page.

   Include it inside the Bootstrap modal element it is opened from, outside
   its <form>: the modal's focus trap only lets focus move inside that
   element, and the dialog takes the modal's --bs-modal-* variables from it.
   The buttons do not use {cancel_button} or {update_button}: their
   data-bs-dismiss and "save" class would act on that modal. *}
<dialog class="entity-picker modal-content" id="{$id}" aria-labelledby="{$id}Title" aria-describedby="{$id}Hint"
	data-message-selected="{translate key=Selected}"
	data-message-loading="{translate key=EntityPickerLoading}"
	data-message-load-error="{translate key=EntityPickerLoadError}"
	data-message-empty="{translate key=NoResultsFound}">
	<div class="modal-header">
		<h5 class="modal-title" id="{$id}Title" data-entity-picker="title"></h5>
		<button type="button" class="btn-close" data-entity-picker="cancel"
			aria-label="{translate key=Close}"></button>
	</div>
	<div class="selection-toolbar d-flex flex-wrap flex-shrink-0 align-items-center gap-2 px-3 py-2 border-bottom">
		<p class="small text-body-secondary w-100 mb-0" id="{$id}Hint">{translate key=EntityPickerNoneMeansAll}</p>
		<label for="{$id}Search" class="visually-hidden" data-entity-picker="search-label"></label>
		<input type="search" id="{$id}Search" class="form-control form-control-sm flex-fill w-auto"
			data-entity-picker="search" autocomplete="off" />
		<div class="btn-group btn-group-sm" role="group" aria-label="{translate key=Filter}">
			<input type="radio" class="btn-check" name="{$id}Filter" id="{$id}FilterAll" value="all"
				autocomplete="off" checked />
			<label class="btn btn-outline-primary" for="{$id}FilterAll">{translate key=All}</label>
			<input type="radio" class="btn-check" name="{$id}Filter" id="{$id}FilterSelected" value="selected"
				autocomplete="off" />
			<label class="btn btn-outline-primary" for="{$id}FilterSelected">{translate key=Selected}</label>
			<input type="radio" class="btn-check" name="{$id}Filter" id="{$id}FilterNotSelected"
				value="not-selected" autocomplete="off" />
			<label class="btn btn-outline-primary" for="{$id}FilterNotSelected">{translate key=NotSelected}</label>
		</div>
		<span class="small text-body-secondary ms-auto" data-entity-picker="count"></span>
	</div>
	<div class="modal-body selection-body">
		<div class="selection-list d-grid row-gap-1 column-gap-2" data-entity-picker="list"></div>
		<div role="status">
			<p class="small text-body-secondary mt-2 mb-0 d-none" data-entity-picker="message"></p>
		</div>
	</div>
	<div class="modal-footer">
		<button type="button" class="btn btn-outline-secondary btn-sm"
			data-entity-picker="cancel">{translate key=Cancel}</button>
		<button type="button" class="btn btn-primary btn-sm" data-entity-picker="apply"><i
				class="bi bi-check2-circle"></i> {translate key=Update}</button>
	</div>
</dialog>
