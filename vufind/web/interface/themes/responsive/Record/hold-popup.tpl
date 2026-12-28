{strip}
<div id="page-content">

	{foreach from=$maxHolds item="maxHold"}
		<blockquote class="alert-warning">{$maxHold}</blockquote>
	{/foreach}

	<p class="alert alert-info">
			{/strip}
		Holds allow you to request that a title be delivered to the library.
			{if $showDetailedHoldNoticeInformation}
				Once the title arrives at the library you will
					{if $profile->noticePreferenceLabel eq 'Mail' && !$treatPrintNoticesAsPhoneNotices}
						be mailed a notification
					{elseif $profile->noticePreferenceLabel eq 'Telephone' || ($profile->noticePreferenceLabel eq 'Mail' && $treatPrintNoticesAsPhoneNotices)}
						receive a phone call
					{elseif $profile->noticePreferenceLabel eq 'E-mail'}
						be emailed a notification
					{else}
						receive a notification
					{/if}
				informing you that the title is ready for you.
			{else}
				Once the title arrives at the library you will receive a notification informing you that the title is ready for you.
			{/if}
		You will then have {translate text='Hold Pickup Period'} to pick up the title from the library.
			{strip}
	</p>

	{if $hasHomePickupItems}
		<p class="alert alert-warning">
			This title includes Home Pickup items. <strong>Holds on Home Pickup items can only be picked up at the library location that owns them.</strong> The pickup options below will reflect that.
		</p>
	{/if}
	<form name="placeHoldForm" id="placeHoldForm" method="post" class="form">
		<input type="hidden" name="id" id="id" value="{$id}">
		<input type="hidden" name="recordSource" id="recordSource" value="{$recordSource}">
		<input type="hidden" name="module" id="module" value="{$activeRecordProfileModule}">
		{if $volume}
			<input type="hidden" name="volume" id="volume" value="{$volume}">
		{/if}
		{if $hasHomePickupItems}
			<input type="hidden" name="hasHomePickupItems" id="hasHomePickupItems" value=1>
		{/if}
		<fieldset>

			{* Responsive theme enforces that the user is always logged in before getting here*}
			<div id="holdOptions">
				<div id="pickupLocationOptions" class="mb-3">
					<label class="form-label" for="campus">{translate text="I want to pick this up at"}: </label>
					<div>
						<select name="campus" id="campus" class="form-select">
							{if count($pickupLocations) > 0}
								{foreach from=$pickupLocations item=location}
									{if is_string($location)}
										<option value="undefined">{$location}</option>
									{else}
										<option value="{$location->code}"{if $location->selected == "selected"} selected="selected"{/if}
										        data-users="[{$location->pickupUsers}]">{$location->displayName}</option>
									{/if}
								{/foreach}
							{else}
								<option>placeholder</option>
							{/if}
						</select>
					</div>
				</div>
					{*<div id="userOption" class="mb-3"{*if count($pickupLocations[0]->pickupUsers) < 2} style="display: none"{/if* }>{* display if the first location will need a user selected*}
					<div id="userOption" class="mb-3"{if !$multipleUsers} style="display: none"{/if}>{* display if there are multiple accounts *}
						<label for="user" class="form-label">{translate text="Place hold for the chosen location using account"}: </label>
						<div>
							<select name="user" id="user" class="form-select">
								{* Built by jQuery below *}
							</select>
						</div>
					</div>
					<script>
						{literal}
						$(function(){
							var userNames = {
							{/literal}
							{$activeUserId}: "{$userDisplayName|escape:javascript} - {$user->getHomeLibrarySystemName()}",
							{assign var="linkedUsers" value=$user->getLinkedUsers()}
							{foreach from=$linkedUsers item="tron"}
								{$tron->id}: "{$tron->displayName|escape:javascript} - {$tron->getHomeLibrarySystemName()}",
							{/foreach}
							{literal}
								};
							{/literal}var copyUserIds = {$copyUserIds|json_encode};{literal}
							function toggleCopies(){
								var show = copyUserIds.indexOf(parseInt($('#user').val(), 10)) !== -1,
										copies = $('#numberOfCopies');
								copies.prop('disabled', !show);
								$('#numberOfCopiesOption').toggleClass('d-none', !show);
								if (!show){
									copies.val(1);
								}
							}
							$('#campus').change(function(){
								var users = $('option:selected', this).data('users'),
										options = '';
								if (typeof(users) !== "undefined") {
									$.each(users, function (indexIgnored, userId) {
										options += '<option value="' + userId + '">' + userNames[userId] + '</option>';
									});
								}
								$('#userOption select').html(options);
									toggleCopies();
							}).change(); /* trigger on initial load */
								$('#user').change(toggleCopies);
						});
						{/literal}
					</script>
					{if !empty($copyUserIds)}
						{* D-5540: only for accounts whose P-Type allows multiple copy holds; shown or hidden as the selected account changes *}
						<div id="numberOfCopiesOption" class="mb-3 d-none">
							<label class="form-label" for="numberOfCopies">Number of copies: </label>
							<input type="number" name="numberOfCopies" id="numberOfCopies" class="form-control w-auto" value="1" min="1" max="{$maxCopiesPerHold}" step="1" inputmode="numeric" aria-describedby="numberOfCopiesHelp" disabled>
							<div id="numberOfCopiesHelp" class="form-text">Enter a number from 1 to {$maxCopiesPerHold}. Applies to title-level holds.</div>
						</div>
					{/if}
          {if $allowStaffPlacedHoldRequest}
						<div id="staffPlacedHolds" class="mb-3">
							<label for="patronBarcode" class="form-label text-success">Or place hold for patron with {$patronBarcodeLabel} :</label>
							<div>
								<input type="text" name="patronBarcode" id="patronBarcode" class="form-control border-success" size="10">
							</div>
						</div>
          {/if}
          {if $showHoldCancelDate}
					<div id="cancelHoldDate" class="mb-3">
						<label class="form-label" for="canceldate">{translate text="Automatically cancel this hold if not filled by"}:</label>
						<div class="input-group date" id="cancelDatePicker">
							{* data-provide attribute loads the datepicker through bootstrap data api *}
							{* start date sets minimum, end date sets maximum, date sets initial value: days from today, eg +8d is 8 days from now. *}
							<input type="text" name="canceldate" id="canceldate" placeholder="mm/dd/yyyy" class="form-control" size="10"
							       data-provide="datepicker" data-date-format="mm/dd/yyyy" data-date-start-date="0d" data-date-end-date="+1y">
							<span class="input-group-text"><span class="bi bi-calendar3" onclick="$('#canceldate').focus().datepicker('show')" aria-hidden="true"></span></span>
						</div>

							<p><i>{translate text="automatic_cancellation_notice"}</i></p>
							{foreach from=$autoCancels item="notice"}
									<p><i>{$notice}</i></p>
							{/foreach}

					</div>
				{/if}
				{if !empty($holdDisclaimers)}
					{foreach from=$holdDisclaimers item=holdDisclaimer key=library}
						<div class="holdDisclaimer alert alert-warning">
							{if count($holdDisclaimers) > 1}<div class="bold">{$library}</div>{/if}
							{$holdDisclaimer}
						</div>
					{/foreach}
				{/if}
				<br>
				<div class="mb-3">
					<label for="autologout" class="checkbox"><input type="checkbox" name="autologout" id="autologout" {if $isOpac == true}checked="checked"{/if}> Log me out after requesting the item.</label>
					<input type="hidden" name="holdType" value="hold">
				</div>
			</div>
		</fieldset>
	</form>
</div>
{/strip}
