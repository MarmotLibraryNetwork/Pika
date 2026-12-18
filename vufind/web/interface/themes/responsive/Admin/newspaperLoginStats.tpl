{strip}
<div id="main-content" class="col-lg-12">
	<h1 role="heading" aria-level="1" class="h2">Newspaper Login Statistics</h1>
	<div class="alert alert-info">
		For more information about Newspaper Authentication, see the <a href="https://marmot-support.atlassian.net/wiki/x/DAAqfw">online documentation</a>.
	</div>
	<p>
		Monthly counts of patron logins through the New York Times, Wall Street Journal and Washington Post subscription pages.{* strip joins lines, so the space must be explicit *}{' '}
		A failed login is counted for the library whose site the patron was on; a successful login is counted for the patron's home library, whose subscription they are sent to.
	</p>
	<dl class="row">
		<dt class="col-sm-3">Login Attempts</dt>
		<dd class="col-sm-9">Every submission of the login form, successful or not.</dd>
		<dt class="col-sm-3">Successful Logins</dt>
		<dd class="col-sm-9">Logins that sent the patron on to the newspaper.</dd>
		<dt class="col-sm-3">Already Logged In</dt>
		<dd class="col-sm-9">Patrons sent on to the newspaper without logging in, because they were already logged in to the catalog.</dd>
	</dl>

	<form method="get" action="/Admin/NewspaperLoginStats" class="d-flex flex-wrap align-items-center gap-2 mb-3">
		<label for="year" class="col-form-label">Year</label>
		<select id="year" name="year" class="form-select w-auto">
			{foreach from=$years item=optionYear}
				<option value="{$optionYear}"{if $optionYear == $year} selected="selected"{/if}>{$optionYear}</option>
			{/foreach}
		</select>
		<label for="libraryId" class="col-form-label">Library</label>
		<select id="libraryId" name="libraryId" class="form-select w-auto">
			<option value="0"{if !$libraryId} selected="selected"{/if}>All libraries</option>
			{foreach from=$libraries key=optionLibraryId item=optionLibrary}
				<option value="{$optionLibraryId}"{if $optionLibraryId == $libraryId} selected="selected"{/if}>{$optionLibrary.displayName|escape}</option>
			{/foreach}
		</select>
		<label for="newspaper" class="col-form-label">Newspaper</label>
		<select id="newspaper" name="newspaper" class="form-select w-auto">
			<option value=""{if !$newspaper} selected="selected"{/if}>All newspapers</option>
			{foreach from=$newspapers key=optionNewspaper item=optionNewspaperName}
				<option value="{$optionNewspaper|escape}"{if $optionNewspaper == $newspaper} selected="selected"{/if}>{$optionNewspaperName|escape}</option>
			{/foreach}
		</select>
		<button type="submit" class="btn btn-primary">Show</button>
		<a href="/Admin/NewspaperLoginStats?year={$year}&amp;libraryId={$libraryId}&amp;newspaper={$newspaper|escape:'url'}&amp;download=1" class="btn btn-outline-secondary">Download as CSV</a>
	</form>

	{if $rows}
		<div class="table-responsive">
			<table class="table table-striped table-bordered table-sm" id="newspaperLoginStatsTable">
				<caption>{if $newspaper}{$newspaperName|escape}{else}Newspaper{/if} logins for {if $libraryId}{$libraryName|escape}, {/if}{$year}</caption>
				<thead>
					<tr>
						<th scope="col">Library</th>
						<th scope="col">Newspaper</th>
						<th scope="col">Month</th>
						<th scope="col" class="text-end">Login Attempts</th>
						<th scope="col" class="text-end">Successful Logins</th>
						<th scope="col" class="text-end">Already Logged In</th>
					</tr>
				</thead>
				<tbody>
					{foreach from=$rows item=row}
						<tr>
							<td>{$row.libraryName|escape}</td>
							<td>{$row.newspaperName|escape}</td>
							<td>{$row.monthName}</td>
							<td class="text-end">{$row.loginAttempts|number_format}</td>
							<td class="text-end">{$row.successfulLogins|number_format}</td>
							<td class="text-end">{$row.loggedInAccesses|number_format}</td>
						</tr>
					{/foreach}
				</tbody>
				<tfoot>
					<tr class="fw-bold">
						<th scope="row" colspan="3">Total</th>
						<td class="text-end">{$totals.loginAttempts|number_format}</td>
						<td class="text-end">{$totals.successfulLogins|number_format}</td>
						<td class="text-end">{$totals.loggedInAccesses|number_format}</td>
					</tr>
				</tfoot>
			</table>
		</div>
	{else}
		<div class="alert alert-info">There are no {if $newspaper}{$newspaperName|escape}{else}newspaper{/if} logins recorded for {if $libraryId}{$libraryName|escape} in {/if}{$year}.</div>
	{/if}
</div>
{/strip}
