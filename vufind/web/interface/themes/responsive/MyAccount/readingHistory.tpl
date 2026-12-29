<div class="col-sm-12">
	{if $loggedIn}

		{include file="MyAccount/patronWebNotes.tpl"}

		{* Alternate Mobile MyAccount Menu *}
		{include file="MyAccount/mobilePageHeader.tpl"}

		<span class='availableHoldsNoticePlaceHolder'></span>

		<h1 role="heading" aria-level="1" class="h2">{translate text='My Reading History'} {if $historyActive == true}<small><a id="readingListWhatsThis" href="#" onclick="$('#readingListDisclaimer').toggle();return false;">(What's This?)</a></small>{/if}</h1>

		{include file="MyAccount/switch-linked-user-form.tpl" label="View Reading History for" actionPath="/MyAccount/ReadingHistory"}

		<br>

		{if $offline}
			<div class="alert alert-warning"><strong>The library system is currently offline.</strong> We are unable to retrieve information about your reading history at this time.</div>
		{else}
			{strip}

				{if $masqueradeMode && !$allowReadingHistoryDisplayInMasqueradeMode}
					<div class="row">
						<div class="alert alert-warning">
							Display of the patron's reading history is disabled in Masquerade Mode.
						</div>
					</div>
				{/if}

				<div class="row">
					<div id="readingListDisclaimer" {if $historyActive == true}style="display: none"{/if} class="alert alert-info">
						{* some necessary white space in notice was previously stripped out when needed. *}
						{/strip}
							{translate text="ReadingHistoryNotice"}
						{strip}
					</div>
				</div>
				<div class="row">
					<div class="alert alert-info text-center"><a href="https://marmot-support.atlassian.net/l/cp/GPkTPPrd" target="_blank">My Reading History Guide  (opens in new tab)</a></div>
				</div>

				{if !$masqueradeMode || ($masqueradeMode && $allowReadingHistoryDisplayInMasqueradeMode)}

					{if $user->trackReadingHistory && !$user->initialReadingHistoryLoaded}
						{*Notice for users that have opted in to reading history *}
						<div class="alert alert-warning">
							<p>Please note that your reading history has not been completely processed yet. The titles displayed below may initially be incomplete or take a long time to load. The process generally takes overnight for your reading history to display in full once you have opted in to have your reading history recorded.
							</p>
						</div>
					{/if}

					{* Do not display Reading History in Masquerade Mode, unless the library has allowed it *}
					<form id="readingListForm" class="readingHistoryActionForm">
						{* Reading History Actions *}
						<div class="row">
							<input type="hidden" name="page" value="{$page}">
							<input type="hidden" name="patronId" value="{$selectedUser}">
							<input type="hidden" name="readingHistoryAction" id="readingHistoryAction" value="">

							<div id="readingListActionsTop" class="col-sm-6">
								<div class="btn-group btn-group-sm">
									{if $historyActive == true}
										<button class="btn btn-sm btn-info" onclick="return Pika.Account.ReadingHistory.exportListAction()">Export To Excel</button>
										{if $transList}
											<button class="btn btn-sm btn-warning" onclick="return Pika.Account.ReadingHistory.deletedMarkedAction()">Delete Marked</button>
										{/if}
									{else}
										<button class="btn btn-sm btn-primary" onclick="return Pika.Account.ReadingHistory.optInAction()">Start Recording My Reading History</button>
									{/if}
								</div>
							</div>
							{if $historyActive == true}
								<div class="col-sm-6">
									<div class="btn-group btn-group-sm float-end">
								{if $transList}
									<button class="btn btn-sm btn-danger " onclick="return Pika.Account.ReadingHistory.deleteAllAction()">Delete All</button>
								{/if}
								<button class="btn btn-sm btn-danger" onclick="return Pika.Account.ReadingHistory.optOutAction()">Stop Recording My Reading History</button>
								</div>
							</div>
							{/if}
						</div>
					{*</form>*}
					<div class="row">

						{if $transList || $isReadingHistorySearch}
							<hr>
							{* Reading history search *}
							<div class="row readingHistorySearch">
								<div class="col-sm-3">
									<label for="searchTerm">Search Reading History</label>
								</div>
								<div class="col-sm-5">
									<input type="search" name="searchTerm" id="searchTerm" class="form-control"  onkeydown="{literal}if(event.key == 'Enter') {return Pika.Account.ReadingHistory.searchReadingHistoryAction();}{/literal}" value="{if $searchTerm}{$searchTerm|escape}{*Escape to prevent javascript injection*}{/if}">
								</div>
								{* col-auto sizes this column to its content so the select and Search button
								   wrap to the next line together as a unit when the row runs out of room,
								   instead of the button wrapping alone inside a fixed-width column *}
								<div class="col-auto">
									<div class="input-group">
										<select name="searchBy" id="searchBy" class="form-select" aria-label="Search by">
											<option value="title"{if $searchBy == 'title'} selected{/if}>by Title</option>
											<option value="author"{if $searchBy == 'author'} selected{/if}>by Author</option>
										</select>
										<button class="btn btn-outline-secondary" type="submit" onclick="return Pika.Account.ReadingHistory.searchReadingHistoryAction()">Search</button>
									</div>
								</div>
							</div>
							<hr>
							{* Results Page Options *}
							<div id="pager" class="col-sm-12">
								<div class="row">
									<div class="mb-3 col-md-5 d-flex flex-wrap align-items-center gap-2" id="recordsPerPage">
										<label for="pagesize" class="col-form-label">Records Per Page</label>
										<select id="pagesize" class="pagesize form-select w-auto{* input-sm*}">
											<option value="20"{if $recordsPerPage == 20} selected="selected"{/if}>20</option>
											<option value="40"{if $recordsPerPage == 40} selected="selected"{/if}>40</option>
											<option value="60"{if $recordsPerPage == 60} selected="selected"{/if}>60</option>
											<option value="80"{if $recordsPerPage == 80} selected="selected"{/if}>80</option>
											<option value="100"{if $recordsPerPage == 100} selected="selected"{/if}>100</option>
										</select>
									</div>
									<div class="mb-3 col-md-5 d-flex flex-wrap align-items-center gap-2" id="sortOptions">
										<label for="sortMethod" class="col-form-label">Sort By</label>
										<select class="sortMethod form-select w-auto" id="sortMethod" name="accountSort">
											{foreach from=$sortOptions item=sortOptionLabel key=sortOption}
												<option value="{$sortOption}" {if $sortOption == $defaultSortOption}selected="selected"{/if}>{$sortOptionLabel}</option>
											{/foreach}
										</select>
									</div>
									<div class="mb-3 col-md-2" id="coverOptions">
										<label for="hideCovers" class="form-label checkbox float-end"> Hide Covers <input id="hideCovers" type="checkbox" onclick="Pika.Account.toggleShowCovers(!$(this).is(':checked'))" {if $showCovers == false}checked="checked"{/if}></label>
									</div>
								</div>
							</div>

							{if $pageLinks.all}<nav class="d-flex justify-content-center" aria-label="Reading history pages, top">{$pageLinks.all}</nav>{/if}

							{* Header Row with Column Labels *}
							{* d-md-flex (not d-md-block) so the row keeps flex layout and the column labels line up;
							   hidden below md where the col-md-* grid is inactive and records show their own labels *}
							<div class="row d-none d-md-flex">
								<div class="col-md-1">
									<input id="selectAll" type="checkbox" onclick="Pika.toggleCheckboxes('.titleSelect', '#selectAll');" title="Select All/Deselect All" aria-label="Select All/Deselect All">
								</div>
								{if $showCovers}
									<div class="col-md-2">
										<strong>{translate text='Cover'}</strong>
									</div>
								{/if}
								<div class="{if $showCovers}col-md-7{else}col-md-9{/if}">
									<strong>{translate text='Title'}</strong>
								</div>
								<div class="col-md-2">
									<strong>{translate text='Last Read Around'}</strong>
								</div>
							</div>
							{if $historyActive == true && $isReadingHistorySearch == true && count($transList) < 1}
								{* History search request, No entries in the history *}
								<div class="alert alert-warning text-center">There are no entries in your reading history that match your search <strong>{if $searchTerm}{$searchTerm|escape}{* Escape term to prevent embeded javascript in term from executing *}{/if}</strong></div>
							{/if}

							{* Reading History Entries *}
							<div class="striped">
								{foreach from=$transList item=record name="recordLoop" key=recordKey}
									<div class="row">
										<div class="col-12">

											<div class="row result-title-row">
												<div class="col-sm-12">
													<h2 class="h3">
														{if $record.recordId && $record.linkUrl}
															<a href="{$record.linkUrl}" class="title">{if !$record.title|removeTrailingPunctuation}{translate text='Title not available'}{else}{$record.title|removeTrailingPunctuation|truncate:180:"..."|highlight}{/if}</a>
														{else}
															{if !$record.title|removeTrailingPunctuation}{translate text='Title not available'}{else}{$record.title|removeTrailingPunctuation}{/if}
														{/if}
														{if $record.title2}
															<div class="searchResultSectionInfo">
																{$record.title2|removeTrailingPunctuation|truncate:180:"..."|highlight}
															</div>
														{/if}
													</h2>
												</div>
											</div>

											<div class="row">
												{* Cover Column *}
												{if $showCovers}
													<div class="col-3">
														<div class="row">
															<div class="col-sm-12 col-md-1">
																<input type="checkbox" name="selected[{$record.permanentId|escape:"url"}]" class="titleSelect" value="rsh{$record.itemindex}" id="rsh{$record.itemindex}" aria-label="Select title to delete">
															</div>
															<div class="col-sm-12 col-md-10">
																{if $record.coverUrl}
																	{if $record.recordId && $record.linkUrl}
																		<a href="{$record.linkUrl}" id="descriptionTrigger{$record.recordId|escape:"url"}">
																			<img src="{$record.coverUrl}" class="listResultImage img-thumbnail img-fluid" alt="{if !$record.title}Cover image for reading history item.{else}Cover image for {$record.title}.{/if}">
																		</a>
																	{else} {* Cover Image but no Record-View link *}
																		<img src="{$record.coverUrl}" class="listResultImage img-thumbnail img-fluid" alt="{if !empty($record.isInnReach)}Cover image for Prospector item{elseif !$record.title}Cover image for reading history item.{else}Cover image for {$record.title}.{/if}">
																	{/if}
																{/if}
															</div>
														</div>
													</div>
												{else}
													<div class="col-1">
														<input type="checkbox" name="selected[{$record.permanentId|escape:"url"}]" class="titleSelect" value="rsh{$record.itemindex}" id="rsh{$record.itemindex}" aria-label="Select title to delete">
													</div>
												{/if}

												{* Title Details Column *}
												<div class="{if $showCovers}col-7 col-md-7{else}col-9 col-md-9{/if}">
													{if $record.author}
														<div class="row">
															<div class="result-label col-3">{translate text='Author'}</div>
															<div class="result-value col-9">
																{if is_array($record.author)}
																	{foreach from=$summAuthor item=author}
																		<a href='/Author/Home?author="{$author|escape:"url"}"'>{$author|highlight}</a>
																	{/foreach}
																{else}
																	<a href='/Author/Home?author="{$record.author|escape:"url"}"'>{$record.author|highlight}</a>
																{/if}
															</div>
														</div>
													{/if}

													{if $record.publicationDate}
														<div class="row">
															<div class="result-label col-3">{translate text='Published'}</div>
															<div class="result-value col-9">
																{$record.publicationDate|escape}
															</div>
														</div>
													{/if}

													<div class="row">
														<div class="result-label col-3">{translate text='Format'}</div>
														<div class="result-value col-9">
															{if is_array($record.format)}
																{implode subject=$record.format glue=", "}
															{else}
																{$record.format}
															{/if}
														</div>
													</div>

													{if $showRatings == 1}
														{* $showRatings is set by UInterface method loadDisplayOptions() *}
														{if $record.recordId != -1 && $record.ratingData}
															<div class="row">
																<div class="result-label col-3">Rating&nbsp;</div>
																<div class="result-value col-9">
																	{* title-rating.tpl draws the old jquery rater: a star sprite sized in pixels, with no text
																	   and no keyboard handling, so it is invisible to a screen reader and unusable without a
																	   mouse. Show the same numbers as plain text until an accessible star display replaces it. *}
																	{*{include file="GroupedWork/title-rating.tpl" ratingClass="" id=$record.permanentId ratingData=$record.ratingData showNotInterested=false}*}
																	{if $record.ratingData.user}Your rating: {$record.ratingData.user} of 5 {*preserve trailing space here*}{/if}
																	{* Skip the average when the patron is the only person who has rated it; it would just
																	   repeat their own rating back at them. *}
																	{if $record.ratingData.count > 1 || ($record.ratingData.count == 1 && !$record.ratingData.user)}
																		{if $record.ratingData.user}&mdash;{/if}
																		Average: {math equation="round(average_rating,1)" average_rating=$record.ratingData.average} of 5 {* Preserve trailing space here *}
																		({$record.ratingData.count} rating{if $record.ratingData.count != 1}s{/if})
																	{elseif !$record.ratingData.count}
																		Not yet rated
																	{/if}
																</div>
															</div>
														{/if}
													{/if}
												</div>

												{* Last Read Date Column *}
												<div class="col-12 {if $showCovers}offset-3{else}offset-1{/if} col-md-2 offset-md-0">
													<div class="row">
														{* on xs viewports, the offset lines up the date with the title details *}
														{if is_numeric($record.checkout)}
															{$record.checkout|date_format}
														{else}
															{$record.checkout|escape}
														{/if}
														{if $record.lastCheckout} to {$record.lastCheckout|escape}{/if}
														{* Do not show checkin date since historical data from initial import is not correct.
														{if $record.checkin} to {$record.checkin|date_format}{/if}
														*}
													</div>
													{if $record.permanentId}
														<div class="row">
															<div class="col-12 result-tools-horizontal{*to get the brown gradient to apply to button*}">
																<button onclick="return Pika.GroupedWork.showSaveToListForm(this, '{$record.permanentId|escape:"url"}');" class="btn btn-sm">Add To List</button>
															</div>
														</div>
													{/if}
												</div>
											</div>

										</div>
									</div>
								{/foreach}
							</div>

							<hr>

							<div class="row">
								<div class="col-sm-12">
									<div id="readingListActionsBottom" class="btn-group btn-group-sm">
										{if $historyActive == true}
											<button class="btn btn-sm btn-info" onclick="return Pika.Account.ReadingHistory.exportListAction()">Export To Excel</button>
											{if $transList}
												<button class="btn btn-sm btn-warning" onclick="return Pika.Account.ReadingHistory.deletedMarkedAction()">Delete Marked</button>
											{/if}
										{else}
											<button class="btn btn-sm btn-primary" onclick="return Pika.Account.ReadingHistory.optInAction()">Start Recording My Reading History</button>
										{/if}
									</div>
								</div>
							</div>

							{if $pageLinks.all}<nav class="d-flex justify-content-center" aria-label="Reading history pages, bottom">{$pageLinks.all}</nav>{/if}
						{elseif $historyActive == true && $isReadingHistorySearch == false}
							{* No entries in the history, but the history is active *}
							<div class="alert alert-info">There are no entries in your reading history.</div>
						{/if}

					</div>
					</form>
				{/if}

			{/strip}
		{/if}
	{else}
		{* This should never get displayed. Users should automatically be redirected to login page*}
		{include file="MyAccount/loginRequired.tpl"}
	{/if}
</div>

<script>
	{literal}
	// Setup sorting for logs
	document.addEventListener('DOMContentLoaded', function() {
		var pagesizeSelectElement = document.getElementById('pagesize');
		// Add event listener for click to sort options
		pagesizeSelectElement.addEventListener('click', function(e) {
			let val = checkSelectedOption(this);
			if(val !== null) {
				//alert("Selected Value: " + val)
				Pika.changePageSize()
			}
		})

		// Add event listener for keypress (accessibility)
		pagesizeSelectElement.addEventListener('keypress', function(e) {
			let val = checkSelectedOption(this);
			if(e.key === 'Enter' && val !== null) {
				Pika.changePageSize()
			}
		})

		var sortMethodElement = document.getElementById('sortMethod');
		// Add event listener for click to sort options
		sortMethodElement.addEventListener('click', function(e) {
			let val = checkSelectedOption(this);
			if(val !== null) {
				//alert("Selected Value: " + val)
				Pika.Account.changeAccountSort(val)
			}
		})

		// Add event listener for keypress (accessibility)
		sortMethodElement.addEventListener('keypress', function(e) {
			let val = checkSelectedOption(this);
			if(e.key === 'Enter' && val !== null) {
				Pika.Account.changeAccountSort(val)
			}
		})
	});
	{/literal}
</script>