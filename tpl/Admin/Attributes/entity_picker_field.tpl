{* A field that chooses several entities with the entity picker
   (EntitySelectionField in Web/scripts/admin/entity-picker.js).
   id: the button that opens the picker and shows the choice
   inputsId: where the hidden inputs of the chosen ids go
   titleKey: the field's label, also the picker's title
   formName: the name of those inputs, without [] *}
<span class="d-block" id="{$id}Label">{translate key=$titleKey}</span>
<button type="button" id="{$id}"
	class="btn btn-sm btn-link link-primary p-0 border-0 align-baseline text-decoration-none text-start"
	aria-haspopup="dialog" aria-labelledby="{$id}Label {$id}"
	data-entity-picker-title="{translate key=$titleKey}">{translate key=All}</button>
<span id="{$inputsId}" data-form-name="{$formName}[]"></span>
