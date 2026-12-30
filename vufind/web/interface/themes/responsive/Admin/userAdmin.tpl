{strip}
<div id="main-content" class="col-12 col-sm-12">
	<h1>User Administration</h1>
	<hr>
	<form name="resetDisplayName" method="post" enctype="multipart/form-data" class="form-horizontal">
		<fieldset>
			<legend>Reset Display Name</legend>

			{if $error}
				<div class="alert alert-danger">{$error}</div>
			{/if}
			{if $success}
				<div class="alert alert-success">{$success}</div>
			{/if}

			<input type="hidden" name="userAction" value="resetDisplayName">
			<div class="row mb-3">
				<label for="barcode" class="col-md-2 col-form-label">Barcode: </label>
				<div class="col-md-6">
					<input type="text" name="barcode" id="barcode" class="form-control"{if $barcode} value="{$barcode}"{/if}>
				</div>
				<div class="col-md-2">
					<button type="submit" class="btn btn-primary">Reset User's display name</button>
				</div>
			</div>
			<div class="mb-3">
			</div>
		</fieldset>
	</form>

	{if in_array('userAdmin', $userRoles)}
		<form name="manageDuplicateUsers" method="post" enctype="multipart/form-data" class="form-horizontal">
			<fieldset>
				<legend>Manage Duplicate-Barcode Accounts</legend>

					{if $duplicateError}
						<div class="alert alert-danger">{$duplicateError}</div>
					{/if}
					{if $duplicateSuccess}
						<div class="alert alert-success">{$duplicateSuccess}</div>
					{/if}

				<input type="hidden" name="userAction" value="showDuplicates">
				<div class="row mb-3">
					<label for="barcode" class="col-md-2 col-form-label">Barcode: </label>
					<div class="col-md-6">
						<input type="text" name="barcode" id="barcode" class="form-control"{if $duplicateBarcode} value="{$duplicateBarcode}"{/if}>
					</div>
					<div class="col-md-2">
						<button type="submit" class="btn btn-primary">Look up Accounts</button>
					</div>
				</div>
				<div class="mb-3">
				</div>
			</fieldset>
		</form>

		{if !empty($duplicateUsers)}
			<table class="table-sm">
			<tr>
				<th>#</th>
				<th>First Name</th>
				<th>Last Name</th>
				<th>Created</th>
				<th>ILS user ID</th>
				<th>Home Library</th>
				<td></td> {* Can't be <th>, for accessiblity. "Table header elements should have visible text. Ensure that the table header can be used by screen reader users. If the element is not a header, marking it up with a `td` is more appropriate." *}
				<td></td>
				<td></td>
			</tr>
				{foreach from=$duplicateUsers item=duplicateUser name=loop}
						<tr style="border-top: 1px solid #ddd">
							<td><strong>{$smarty.foreach.loop.iteration}</strong></td>
							<td>{$duplicateUser->firstname}</td>
							<td>{$duplicateUser->lastname}</td>
							<td>{$duplicateUser->created|date_format:'%m/%d/%Y'}</td>
							<td>{$duplicateUser->ilsUserId}</td>
							<td>{$duplicateUser->getHomeLibrarySystemName()}</td>
							<td>
								{if $duplicateUser->hasPasswordSet()}<span class="badge badge-info">Password set</span>{/if}
								{if $duplicateUser->ilsRecordDates === false}
									<span class="badge text-bg-secondary">Unable to check ILS</span>
								{elseif $duplicateUser->ilsRecordDates !== null}
									{if empty($duplicateUser->ilsRecordDates)}
										<span class="badge text-bg-secondary">No ILS record found</span>
									{elseif !empty($duplicateUser->ilsRecordDates.deletedDate)}
										<span class="badge text-bg-danger">ILS deleted {$duplicateUser->ilsRecordDates.deletedDate|date_format:'%m/%d/%Y'}</span>
									{else}
										{if !empty($duplicateUser->ilsRecordDates.createdDate)}<span class="badge text-bg-success">ILS created {$duplicateUser->ilsRecordDates.createdDate|date_format:'%m/%d/%Y'}</span>{/if}
										{if !empty($duplicateUser->ilsRecordDates.updatedDate)}<span class="badge text-bg-success">ILS updated {$duplicateUser->ilsRecordDates.updatedDate|date_format:'%m/%d/%Y'}</span>{/if}
									{/if}
								{/if}
							</td>
							<td>{if $duplicateUser->hasStaffPtypes()}<span class="badge badge-info">Staff Ptype</span>{/if}</td>
							<td>
								{if $duplicateUser->safeToDelete}
									<form method="post" enctype="multipart/form-data">
										<input type="hidden" name="userAction" value="deleteDuplicate">
										<input type="hidden" name="barcode" value="{$duplicateBarcode}">
										<input type="hidden" name="userId" value="{$duplicateUser->id}">
										<button class="btn btn-sm btn-danger" onclick="if(confirm('Confirm delete user account? THIS CAN NOT BE UNDONE!')) $(this).parent('form').submit(); return false">Delete Pika Account</button>
									</form>
								{else}
									{foreach $duplicateUserIds as $moveToUserId}
										{if ($moveToUserId != $duplicateUser->id)}
											<form method="post" enctype="multipart/form-data">
												<input type="hidden" name="userAction" value="moveUserData">
												<input type="hidden" name="barcode" value="{$duplicateBarcode}">
												<input type="hidden" name="thisUserId" value="{$duplicateUser->id}">
												<input type="hidden" name="moveToUserId" value="{$moveToUserId}">
												<button class="btn btn-sm btn-outline-secondary" onclick="if(confirm('Confirm move user data to listed user #{$moveToUserId@iteration}')) $(this).parent('form').submit(); return false">Move data to user #{$moveToUserId@iteration}</button>
											</form>
										{/if}
									{/foreach}
								{/if}
							</td>
						</tr>
						<tr>
							<td>Lists <span class="badge{if $duplicateUser->userListCount} badge-danger{/if}">{$duplicateUser->userListCount}</span></td>
							<td>Linked Users <span class="badge{if $duplicateUser->linkedUsersCount} badge-danger{/if}">{$duplicateUser->linkedUsersCount}</span></td>
							<td>Reviews <span class="badge{if $duplicateUser->userReviewsCount} badge-danger{/if}">{$duplicateUser->userReviewsCount}</span></td>
							<td>Reading History <span class="badge{if $duplicateUser->readingHistoryCount} badge-danger{/if}">{$duplicateUser->readingHistoryCount}</span></td>
							<td>Not Interested <span class="badge{if $duplicateUser->notInterestedCount} badge-danger{/if}">{$duplicateUser->notInterestedCount}</span></td>
							<td>Pika Roles <span class="badge{if $duplicateUser->roleCount} badge-danger{/if}">{$duplicateUser->roleCount}</span></td>
							<td>Tags <span class="badge{if $duplicateUser->userTagsCount} badge-danger{/if}">{$duplicateUser->userTagsCount}</span></td>
						</tr>
				{/foreach}
			</table>
		{/if}
		<form name="checkUserReadingHistoryActions" method="post" enctype="multipart/form-data" class="form-horizontal">
			<fieldset>
				<legend>Check User Reading History Actions <small>(after {$readingHistoryLogStartDate|date_format})</small></legend>

				<input type="hidden" name="userAction" value="showReadingHistoryActions">
				<div class="row mb-3">
					<label for="barcode" class="col-md-2 col-form-label">Barcode: </label>
					<div class="col-md-6">
						<input type="text" name="barcode" id="barcode" class="form-control"{if $readingHistoryBarcode} value="{$readingHistoryBarcode}"{/if}>
					</div>
					<div class="col-md-2">
						<button type="submit" class="btn btn-primary">Look up Reading History Actions</button>
					</div>
				</div>
				<div class="mb-3">
				</div>
			</fieldset>
		</form>
		{if !empty($readingHistoryActions) && $readingHistorySuccess}
			<div class="table-responsive">
				<table id="readingHistoryActionsTable" class="table table-striped table-sm">
					<thead>
					<tr>
						<th scope="col">Date</th>
						<th scope="col">Action</th>
					</tr>
					</thead>
					{* data-order carries the raw timestamp so the column sorts chronologically;
					   the displayed m/d/Y format is not one DataTables recognises as a date *}
					<tbody>
					{foreach from=$readingHistoryActions item=historyAction}
						<tr>
							<td data-order="{$historyAction.date}"><strong>{$historyAction.date|date_format:'%m/%d/%Y %I:%M:%S'}</strong></td>
							<td>{$historyAction.action}</td>
						</tr>
					{/foreach}
					</tbody>
				</table>
			</div>
			<script>
				{literal}
				$(function(){
					$('#readingHistoryActionsTable').DataTable({
						"order": [[0, "desc"]],
						pageLength: 25
					});
				});
				{/literal}
			</script>
		{elseif $readingHistoryError}
			<p class="alert alert-warning">The user account with barcode {$readingHistoryBarcode} has not enabled/disabled/cleared their reading history.</p>
		{/if}
	{/if}
</div>
{/strip}