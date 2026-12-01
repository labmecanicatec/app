{include file='globalheader.tpl' cssFiles='assets/vendor/jqtree/1.8.11/css/jqtree.css'}

<div id="page-manage-resource-groups" class="admin-page">

	{include file='Admin/Resources/manage_resource_menu.tpl' ResourcePageTitleKey='ManageResourceGroups'}

	<div id="globalError" class="alert alert-danger d-none"></div>

	<div id="manage-resource-groups-container">
		<div class="card shadow mb-3">
			<div class="card-body">
				<div id="help" class="alert alert-info d-flex align-items-center" role="alert">
					<div>
						<div>{translate key=ResourceGroupHelp1}</div>
						<div>{translate key=ResourceGroupHelp2}</div>
						<div>{translate key=ResourceGroupHelp3}</div>
					</div>
					<div class="ms-auto">
						<button type="button" class="btn-close" data-bs-dismiss="alert"
							aria-label="{translate key=Close}">
						</button>
					</div>
				</div>
				<div id="new-group">
					<form method="post" id="addGroupForm" ajaxAction="{ManageResourceGroupsActions::AddGroup}">
						<div class="row">
							<div class="form-group col-sm-6 mx-auto">
								<label for="groupName" class="visually-hidden">{translate key=AddNewGroup}</label>
								<div class="input-group mb-3">
									<input type="text" name="{FormKeys::GROUP_NAME}"
										class="form-control form-control-sm new-group inline" size="30" id="groupName"
										placeholder="{translate key=AddNewGroup}" />
									<input type="hidden" name="{FormKeys::PARENT_ID}" />
									<button type="button" class="btn btn-primary btn-sm" id="btnAddGroup">
										<i class="bi bi-plus-circle-fill icon add inline"></i>
										{translate key=Add}</button>
								</div>
							</div>
						</div>
					</form>
				</div>
				<div class="row g-4">
					<div class="col-lg-7">
						<div class="group-column-head">
							<h2 class="fs-5 mb-0">{translate key=Groups}</h2>
						</div>
						<div id="group-tree"></div>
					</div>
					<div class="col-lg-5" id="resource-list">
						<div class="group-column-head">
							<h2 class="fs-5 mb-0">{translate key=Resources}</h2>
							<span class="small text-body-secondary" id="resource-list-count"></span>
						</div>
						<label for="resource-search" class="visually-hidden">{translate key=SearchResources}</label>
						<input type="search" id="resource-search" class="form-control form-control-sm mb-2"
							placeholder="{translate key=SearchResources}" autocomplete="off" />
						<ul class="resource-list-items list-unstyled mb-0" id="resource-list-items">
							{foreach from=$Resources item=resource}
								<li class="resource-item"
									resource-name="{$resource->GetName()|escape:javascript}" resource-id="{$resource->GetId()}">
									<span class="resource-name">{$resource->GetName()}</span>
									<span class="resource-group-count"></span>
								</li>
							{/foreach}
						</ul>
						<p class="small text-body-secondary mt-2 d-none" id="resource-search-empty">
							{translate key=NoResultsFound}</p>
					</div>
				</div>
			</div>
		</div>
	</div>
</div>

<input type="hidden" id="activeId" value="" />

<div id="renameDialog" class="modal fade" tabindex="-1" role="dialog" aria-labelledby="renameGroupDialogLabel"
	aria-hidden="true">
	<form id="renameForm" method="post" ajaxAction="{ManageResourceGroupsActions::RenameGroup}" class="was-validated">
		<div class="modal-dialog">
			<div class="modal-content">
				<div class="modal-header">
					<h5 class="modal-title" id="renameGroupDialogLabel">{translate key=Rename} <span class="group-dialog-name fw-normal text-body-secondary"></span></h5>
					<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{translate key=Close}"></button>
				</div>
				<div class="modal-body">
					<div class="form-group">
						<label class="form-label fw-bold" for="editName">{translate key='Name'}</label>
						<input id="editName" type="text" class="form-control textbox required triggerSubmit" required
							maxlength="85" {formname key=GROUP_NAME} />
					</div>
				</div>
				<div class="modal-footer">
					{cancel_button}
					{update_button}
					{indicator}
				</div>
			</div>
		</div>
	</form>
</div>

<div id="deleteDialog" class="modal fade" tabindex="-1" role="dialog" aria-labelledby="deleteDialogLabel"
	aria-hidden="true">
	<form id="deleteForm" method="post" ajaxAction="{ManageResourceGroupsActions::DeleteGroup}">
		<div class="modal-dialog">
			<div class="modal-content">
				<div class="modal-header">
					<h5 class="modal-title" id="deleteDialogLabel">{translate key=Delete} <span class="group-dialog-name fw-normal text-body-secondary"></span></h5>
					<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{translate key=Close}"></button>
				</div>
				<div class="modal-body">
					<div class="alert alert-warning">
						<div>{translate key=DeleteWarning}</div>
					</div>
				</div>
				<div class="modal-footer">
					{cancel_button}
					{delete_button}
					{indicator}
				</div>
			</div>
		</div>
	</form>
</div>

<div id="addChildDialog" class="modal fade" tabindex="-1" role="dialog" aria-labelledby="addGroupDialogLabel"
	aria-hidden="true">
	<form id="addChildForm" method="post" ajaxAction="{ManageResourceGroupsActions::AddGroup}" class="was-validated">
		<div class="modal-dialog">
			<div class="modal-content">
				<div class="modal-header">
					<h5 class="modal-title" id="addGroupDialogLabel">{translate key=AddNewGroup} <span class="group-dialog-name fw-normal text-body-secondary"></span></h5>
					<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{translate key=Close}"></button>
				</div>
				<div class="modal-body">
					<div class="form-group">
						<label for="childName" class="form-label fw-bold">{translate key='Name'}</label>
						<input id="childName" type="text" class="form-control required new-group" maxlength="85"
							{formname key=GROUP_NAME} required />
					</div>
				</div>
				<div class="modal-footer">
					{cancel_button}
					{add_button}
					<input type="hidden" id="groupParentId" name="{FormKeys::PARENT_ID}" />

					{indicator}
				</div>
			</div>
		</div>
	</form>
</div>

<div id="groupResourcesDialog" class="modal fade" tabindex="-1" role="dialog"
	aria-labelledby="groupResourcesDialogLabel" aria-hidden="true">
	<form id="groupResourcesForm" method="post">
		<div class="modal-dialog modal-dialog-scrollable modal-fullscreen-sm-down">
			<div class="modal-content">
				<div class="modal-header">
					<h5 class="modal-title" id="groupResourcesDialogLabel">{translate key=AddResources} <span class="group-dialog-name fw-normal text-body-secondary"></span></h5>
					<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{translate key=Close}"></button>
				</div>
				<div class="modal-body">
					<label for="groupResourcesSearch" class="visually-hidden">{translate key=SearchResources}</label>
					<input type="search" id="groupResourcesSearch" class="form-control form-control-sm mb-2"
						placeholder="{translate key=SearchResources}" autocomplete="off" />
					<div class="list-group" id="groupResourcesList"></div>
					<p class="small text-body-secondary mt-2 d-none" id="groupResourcesEmpty">
						{translate key=NoResultsFound}</p>
				</div>
				<div class="modal-footer">
					{cancel_button}
					{update_button submit=true}
				</div>
			</div>
		</div>
	</form>
</div>

<div id="moveGroupDialog" class="modal fade" tabindex="-1" role="dialog" aria-labelledby="moveGroupDialogLabel"
	aria-hidden="true">
	<form id="moveGroupForm" method="post">
		<div class="modal-dialog">
			<div class="modal-content">
				<div class="modal-header">
					<h5 class="modal-title" id="moveGroupDialogLabel">{translate key=Move} <span class="group-dialog-name fw-normal text-body-secondary"></span></h5>
					<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{translate key=Close}"></button>
				</div>
				<div class="modal-body">
					<label for="moveGroupParent" class="form-label fw-bold">{translate key=ResourceGroups}</label>
					<select id="moveGroupParent" class="form-select"></select>
				</div>
				<div class="modal-footer">
					{cancel_button}
					{update_button submit=true}
				</div>
			</div>
		</div>
	</form>
</div>

{csrf_token}

{include file="javascript-includes.tpl"}
{jsfile src="ajax-helpers.js"}
{jsfile src="admin/resource-groups.js"}
{vendor_js src="jqtree/1.8.11/js/tree.jquery.js"}

<script type="text/javascript">
	$(document).ready(function() {
		var actions = {
			addResource: '{ManageResourceGroupsActions::AddResource}',
			removeResource: '{ManageResourceGroupsActions::RemoveResource}',
			moveNode: '{ManageResourceGroupsActions::MoveNode}'
		};

		var groupOptions = {
			submitUrl: '{$smarty.server.SCRIPT_NAME}',
			actions: actions,
			renameText: '{translate key=Rename|escape:'javascript'}',
			addChildText: '{translate key=AddGroup|escape:'javascript'}',
			deleteText: '{translate key=Delete|escape:'javascript'}',
			addResourcesText: '{translate key=AddResources|escape:'javascript'}',
			actionsText: '{translate key=Actions|escape:'javascript'}',
			resourcesText: '{translate key=Resources|escape:'javascript'}',
			groupsText: '{translate key=Groups|escape:'javascript'}',
			notInAnyGroupText: '{translate key=NotInAnyGroup|escape:'javascript'}',
			moveText: '{translate key=Move|escape:'javascript'}',
			topLevelText: '{translate key=TopLevelGroup|escape:'javascript'}',
			removeText: '{translate key=Remove|escape:'javascript'}'
		};

		var groupManagement = new ResourceGroupManagement(groupOptions);
		groupManagement.init({$ResourceGroups});
	});
</script>
</div>

{include file='globalfooter.tpl'}
