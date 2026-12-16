{strip}
{if $loggedIn}
	{* Setup the accoridon *}
	<div id="home-account-links" class="sidebar-links row"{if $displaySidebarMenu} style="display: none"{/if}>
		<div class="panel-group accordion" id="account-link-accordion">
			{* My Account *}
			<a id="account-menu"></a>
			{if $module == 'MyAccount' || ($module == 'Search' && $action == 'Home') || ($module == 'MaterialsRequest' && $action == 'MyRequests') || ($module == 'MyAccount' && $action == 'MyLists')}
				{assign var="curSection" value=true}
			{else}
				{assign var="curSection" value=false}
			{/if}

		<div class="panel{if $displaySidebarMenu || $curSection} active{/if}">
				{* With SidebarMenu on, we should always keep the MyAccount Panel open. *}

				{* Clickable header for my account section *}
				<a data-bs-toggle="collapse" data-bs-parent="#account-link-accordion" href="#myAccountPanel">
					<div class="panel-heading">
						<div class="panel-title">
							{*MY ACCOUNT*}
							{translate text="My Account"}
						</div>
					</div>
				</a>
				{*  This content is duplicated in MyAccount/mobilePageHeader.tpl; Update any changes there as well *}
				<div id="myAccountPanel" class="panel-collapse collapse{if  $displaySidebarMenu || $curSection} show{/if}">
					<div class="panel-body">
						<span class="expirationFinesNotice-placeholder"></span>

						<div class="myAccountLink{if $action=="CheckedOut"} active{/if}">
							<a href="/MyAccount/CheckedOut" id="checkedOut">
								Checked Out Titles {if !$offline}<span class="checkouts-placeholder"><img src="/images/loading.gif" alt="loading"></span>{/if}
							</a>
						</div>
						<div class="myAccountLink{if $action=="Holds"} active{/if}">
							<a href="/MyAccount/Holds" id="holds">
								Titles On Hold {if !$offline}<span class="holds-placeholder"><img src="/images/loading.gif" alt="loading"></span>{/if}
							</a>
						</div>

						{if $enableMaterialsBooking}
						<div class="myAccountLink{if $action=="Bookings"} active{/if}">
							<a href="/MyAccount/Bookings" id="bookings">
								Scheduled Items  {*{if !$offline}<span class="bookings-placeholder"><img src="/images/loading.gif" alt="loading"></span>{/if}*}
							</a>
						</div>
						{/if}
						<div class="myAccountLink{if $action=="ReadingHistory"} active{/if}">
							<a href="/MyAccount/ReadingHistory">
								Reading History {if !$offline}<span class="readingHistory-placeholder"><img src="/images/loading.gif" alt="loading"></span>{/if}
							</a>
						</div>

						{if $showFines}
							<div class="myAccountLink{if $action=="Fines"} active{/if}" title="{translate text='Fines and Messages'}"><a href="/MyAccount/Fines">{translate text='Fines and Messages'}
									{if !$offline}&nbsp;<span class="fineBadge-placeholder"></span>{/if}</a></div>
						{/if}
						<div class="myAccountLink{if $action=="MyLists"} active{/if}">
							<a href="/MyAccount/MyLists">
								My Lists
							</a>
						</div>
						{if $enableMaterialsRequest}
							<div class="myAccountLink{if $pageTemplate=="myMaterialRequests.tpl"} active{/if}" title="{translate text='Materials_Request_alt'}s">
								<a href="/MaterialsRequest/MyRequests">{translate text='Materials_Request_alt'}s <span class="materialsRequests-placeholder"><img src="/images/loading.gif" alt="loading"></span></a>
							</div>
						{/if}
						{if $showRatings}
							<hr class="menu">
							<div class="myAccountLink{if $action=="MyRatings"} active{/if}"><a href="/MyAccount/MyRatings">{translate text='Titles You Rated'}</a></div>
							{if $user->disableRecommendations == 0}
								<div class="myAccountLink{if $action=="SuggestedTitles"} active{/if}"><a href="/MyAccount/SuggestedTitles">{translate text='Recommended For You'}</a></div>
							{/if}
						{/if}
						<hr class="menu">
						<div class="myAccountLink{if $pageTemplate=="profile.tpl"} active{/if}"><a href="/MyAccount/Profile">Account Settings</a></div>
						{* Only highlight saved searches as active if user is logged in: *}
						<div class="myAccountLink{if $user && $pageTemplate=="history.tpl"} active{/if}"><a href="/Search/History?require_login">{translate text='Search History'}</a></div>
						{if $allowMasqueradeMode && !$masqueradeMode}
							{if $canMasquerade}
								<hr class="menu">
								<div class="myAccountLink"><a href="#" onclick="Pika.Account.getMasqueradeForm();">Masquerade</a></div>
							{/if}
						{/if}
					</div>
				</div>
			</div>

			<span id="tagsMenu-placeholder"></span>

			{* Admin Functionality if Available *}
			{if $loggedIn && $userRoles && (in_array('opacAdmin', $userRoles) || in_array('libraryAdmin', $userRoles) || in_array('partnerAdmin', $userRoles) || in_array('contentEditor', $userRoles) || in_array('libraryManager', $userRoles) || in_array('locationManager', $userRoles) || in_array('bookClubKitAdmin', $userRoles))}
				{if in_array($action, array('Libraries', 'Locations', 'IPAddresses', 'ListWidgets', 'BrowseCategories', 'PTypes', 'LoanRules', 'LoanRuleDeterminers', 'AccountProfiles', 'NYTLists', 'BlockPatronAccountLinks', 'UserAdmin', 'BookClubKitRequests', 'NewspaperLoginStats'))}
					{assign var="curSection" value=true}
				{else}
					{assign var="curSection" value=false}
				{/if}
				<div class="panel{if $curSection} active{/if}">
					<a href="#pikaMenuGroup" data-bs-toggle="collapse" data-bs-parent="#adminMenuAccordion">
						<div class="panel-heading">
							<div class="panel-title">
								Pika Configuration
							</div>
						</div>
					</a>
					<div id="pikaMenuGroup" class="panel-collapse collapse {if $curSection}show{/if}">
						<div class="panel-body">
							{* Library Admin Actions *}
							{if (in_array('opacAdmin', $userRoles) || in_array('libraryAdmin', $userRoles) || in_array('partnerAdmin', $userRoles) || in_array('libraryManager', $userRoles))}
								<div class="adminMenuLink{if $action == "Libraries"} active{/if}"><a href="/Admin/Libraries">Library Systems</a></div>
							{/if}
							{if (in_array('opacAdmin', $userRoles) || in_array('libraryAdmin', $userRoles) || in_array('libraryManager', $userRoles) || in_array('locationManager', $userRoles))}
								<div class="adminMenuLink{if $action == "Locations"} active{/if}"><a href="/Admin/Locations">Locations</a></div>
								<hr class="menu">
							{/if}
							{if (in_array('opacAdmin', $userRoles) || in_array('libraryAdmin', $userRoles) || in_array('libraryManager', $userRoles) || in_array('locationManager', $userRoles))}
								<div class="adminMenuLink{if $action == "BlockPatronAccountLinks"} active{/if}"><a href="/Admin/BlockPatronAccountLinks">Block Patron Account Linking</a></div>
							{/if}

							{if (in_array('userAdmin', $userRoles) || in_array('opacAdmin', $userRoles) || in_array('libraryAdmin', $userRoles) || in_array('libraryManager', $userRoles) || in_array('locationManager', $userRoles))}
								<div class="adminMenuLink{if $action == "UserAdmin"} active{/if}"><a href="/Admin/UserAdmin">User Administration</a></div>
							{/if}

							{* OPAC Admin Actions*}
							{if in_array('opacAdmin', $userRoles)}
								<div class="adminMenuLink{if $action == "IPAddresses"} active{/if}"><a href="/Admin/IPAddresses">IP Addresses</a></div>
							{/if}

							{* Content Editor Actions *}
							{if count($userRoles) == 1 && $userRoles[0] == 'partnerAdmin'}
									{* In the unlikely event that a user only has the parterAdmin Role, don't display things they don't need. *}
							{else}
								<hr class="menu">
								<div class="adminMenuLink{if $action == "ListWidgets"} active{/if}"><a href="/Admin/ListWidgets">List Widgets</a></div>
								<div class="adminMenuLink{if $action == "BrowseCategories"} active{/if}"><a href="/Admin/BrowseCategories">Browse Categories</a></div>
								{if (in_array('opacAdmin', $userRoles) || in_array('libraryAdmin', $userRoles) || in_array('libraryManager', $userRoles) || in_array('contentEditor', $userRoles))}
									<hr class="menu">
									<div class="adminMenuLink{if $action == "NYTLists"} active{/if}"><a href="/Admin/NYTLists">NY Times Lists</a></div>
									<div class="adminMenuLink{if $action == "NPRBestBooksLists"} active{/if}"><a href="/Admin/NPRBestBooksLists">NPR Books We Love Lists</a></div>
								{/if}
							{/if}

							{if (in_array('opacAdmin', $userRoles) || in_array('libraryAdmin', $userRoles) || in_array('bookClubKitAdmin', $userRoles))}
								<div class="adminMenuLink{if $action == "BookClubKitRequests"} active{/if}"><a href="/Admin/BookClubKitRequests">Book Club Kit Requests</a></div>
							{/if}
							{if (in_array('opacAdmin', $userRoles) || in_array('libraryAdmin', $userRoles) || in_array('libraryManager', $userRoles))}
								<div class="adminMenuLink{if $action == "NewspaperLoginStats"} active{/if}"><a href="/Admin/NewspaperLoginStats">Newspaper Login Stats</a></div>
								<hr class="menu">
							{/if}
							{* OPAC Admin Actions*}
							{if in_array('opacAdmin', $userRoles)}
								{* OPAC Admin Actions*}
								{if ($ils == 'Sierra' || $ils == 'Horizon' || $ils == 'Polaris' || $ils == 'CarlX')}
								<div class="adminMenuLink{if $action == "PTypes"} active{/if}"><a href="/Admin/PTypes">P-Types</a></div>
								{/if}
								{if ($ils == 'Sierra')}
								<div class="adminMenuLink{if $action == "LoanRules"} active{/if}"><a href="/Admin/LoanRules">Loan Rules</a></div>
								<div class="adminMenuLink{if $action == "LoanRuleDeterminers"} active{/if}"><a href="/Admin/LoanRuleDeterminers">Loan Rule Determiners</a></div>
								{/if}
								{* OPAC Admin Actions*}
								<hr class="menu">
								<div class="adminMenuLink{if $action == "AccountProfiles"} active{/if}"><a href="/Admin/AccountProfiles">Account Profiles</a></div>
							{/if}

						</div>
					</div>
				</div>
			{/if}

			{if $loggedIn && $userRoles && (in_array('userAdmin', $userRoles) || in_array('opacAdmin', $userRoles))}
				{if in_array($action, array('Administrators', 'DBMaintenance', 'DBMaintenanceOverDrive', 'PHPInfo', 'OpCacheInfo', 'Variables', 'MemCacheInfo'))
				|| ($module == 'Admin' && $action == 'Home')}
					{assign var="curSection" value=true}
				{else}
					{assign var="curSection" value=false}
				{/if}
				<div class="panel{if $curSection} active{/if}">
					<a href="#adminMenuGroup" data-bs-toggle="collapse" data-bs-parent="#adminMenuAccordion">
						<div class="panel-heading">
							<div class="panel-title">
								System Administration
							</div>
						</div>
					</a>
					<div id="adminMenuGroup" class="panel-collapse collapse {if $curSection}show{/if}">
						<div class="panel-body">
							{if in_array('userAdmin', $userRoles)}
								<div class="adminMenuLink {if $action == "Administrators"} active{/if}"><a href="/Admin/Administrators">Administrators</a></div>
							{/if}
							{if in_array('opacAdmin', $userRoles)}
								<div class="adminMenuLink{if $module == 'Admin' && $action == "Home"} active{/if}"><a href="/Admin/Home">Solr Information</a></div>
								<div class="adminMenuLink{if $action == "PHPInfo"} active{/if}"><a href="/Admin/PHPInfo">PHP Information</a></div>
								<div class="adminMenuLink{if $action == "MemCacheInfo"} active{/if}"><a href="/Admin/MemCacheInfo">MemCache Information</a></div>
								<div class="adminMenuLink{if $action == "OpCacheInfo"} active{/if}"><a href="/Admin/OpCacheInfo">OpCache Information</a></div>
								<div class="adminMenuLink{if $action == "Variables"} active{/if}"><a href="/Admin/Variables">System Variables</a></div>
								<hr class="menu">
								<div class="adminMenuLink{if $action == "DBMaintenance"} active{/if}"><a href="/Admin/DBMaintenance">DB Maintenance - Pika</a></div>
								<div class="adminMenuLink{if $action == "DBMaintenanceOverDrive"} active{/if}"><a href="/Admin/DBMaintenanceOverDrive">DB Maintenance - OverDrive</a></div>
							{/if}
						</div>
					</div>
				</div>
			{/if}

			{if $loggedIn && $userRoles && (in_array('opacAdmin', $userRoles))}
				{if in_array($action, array('UserMigration', 'ListMigration'))}
					{assign var="curSection" value = true}
				{else}
					{assign var="curSection" value = false}
				{/if}
				<div class="panel{if $curSection} active{/if}">
					<a href="#migrationMenuGroup" data-bs-toggle="collapse" data-bs-parent="#adminMenuAccordion">
						<div class="panel-heading">
							<div class="panel-title">System Migration</div>
						</div>
					</a>
					<div id="migrationMenuGroup" class="panel-collapse collapse {if $curSection}show{/if}">
						<div class="panel-body">
								<div class="adminMenuLink {if $action == "UserMigration"} active{/if}"><a href="/Admin/UserMigration">User Migration</a></div>
								<div class="adminMenuLink {if $action == "ListMigration"} active{/if}"><a href="/Admin/ListMigration">List Migration</a></div>
						</div>
					</div>
				</div>
			{/if}

			{if $loggedIn && $userRoles && (in_array('libraryAdmin', $userRoles) || in_array('opacAdmin', $userRoles) || in_array('cataloging', $userRoles))}
				{if in_array($action, array('IndexingStats', 'IndexingProfiles', 'TranslationMaps'))}
					{assign var="curSection" value=true}
				{else}
					{assign var="curSection" value=false}
				{/if}
				<div class="panel{if $curSection} active{/if}">
					<a href="#indexingMenuGroup" data-bs-toggle="collapse" data-bs-parent="#adminMenuAccordion">
						<div class="panel-heading">
							<div class="panel-title">
								Indexing Information
							</div>
						</div>
					</a>
					<div id="indexingMenuGroup" class="panel-collapse collapse {if $curSection}show{/if}">
						<div class="panel-body">
							<div class="adminMenuLink{if $action == "IndexingStats"} active{/if}"><a href="/Admin/IndexingStats">Indexing Statistics</a></div>
								{if $loggedIn && $userRoles && (in_array('opacAdmin', $userRoles))}
							<div class="adminMenuLink{if $action == "IndexingProfiles"} active{/if}"><a href="/Admin/IndexingProfiles">Indexing Profiles</a></div>
							<div class="adminMenuLink{if $action == "TranslationMaps"} active{/if}"><a href="/Admin/TranslationMaps">Translation Maps</a></div>
								{/if}
						</div>
					</div>
				</div>
			{/if}

			{if $loggedIn && $enableMaterialsRequest && $userRoles && in_array('library_material_requests', $userRoles)}
				{if in_array($action, array('ManageRequests', 'SummaryReport', 'UserReport', 'ManageStatuses'))}
					{assign var="curSection" value=true}
				{else}
					{assign var="curSection" value=false}
				{/if}
				<div class="panel{if $curSection} active{/if}">
					<a href="#materialsRequestMenu" data-bs-toggle="collapse" data-bs-parent="#adminMenuAccordion">
						<div class="panel-heading">
							<div class="panel-title">
								Materials Requests
							</div>
						</div>
					</a>
					<div id="materialsRequestMenu" class="panel-collapse collapse {if $curSection}show{/if}">
						<div class="panel-body">
							<div class="adminMenuLink{if $action == "ManageRequests"} active{/if}"><a href="/MaterialsRequest/ManageRequests">Manage Requests</a></div>
							<div class="adminMenuLink{if $action == "SummaryReport"} active{/if}"><a href="/MaterialsRequest/SummaryReport">Summary Report</a></div>
							<div class="adminMenuLink{if $action == "UserReport"} active{/if}"><a href="/MaterialsRequest/UserReport">Report By User</a></div>
							<div class="adminMenuLink{if $action == "ManageStatuses"} active{/if}"><a href="/Admin/ManageStatuses">Manage Statuses</a></div>
							<div class="adminMenuLink"><a href="https://marmot-support.atlassian.net/l/c/tmgM8ypn">Documentation</a></div>
						</div>
					</div>
				</div>
			{/if}

			{if $loggedIn && $userRoles && (in_array('cataloging', $userRoles) || in_array('opacAdmin', $userRoles))}
				{if in_array($action, array('MergedGroupedWorks', 'NonGroupedRecords', 'PreferredGroupingTitles', 'PreferredGroupingAuthors', 'AuthorEnrichment', 'Covers', 'NovelistInfo', 'ActiveOrders'))}
					{assign var="curSection" value=true}
				{else}
					{assign var="curSection" value=false}
				{/if}
				<div class="panel{if $curSection} active{/if}">
					<a href="#catalogingMenu" data-bs-toggle="collapse" data-bs-parent="#adminMenuAccordion">
						<div class="panel-heading">
							<div class="panel-title">
								Cataloging
							</div>
						</div>
					</a>
					<div id="catalogingMenu" class="panel-collapse collapse {if $curSection}show{/if}">
						<div class="panel-body">
							<div class="adminMenuLink{if $action == "MergedGroupedWorks"} active{/if}"><a href="/Admin/MergedGroupedWorks">Grouped Work Merging</a></div>
							<div class="adminMenuLink{if $action == "NonGroupedRecords"} active{/if}"><a href="/Admin/NonGroupedRecords">Records To Not Merge</a></div>
							<div class="adminMenuLink{if $action == "PreferredGroupingAuthors"} active{/if}"><a href="/Admin/PreferredGroupingAuthors">Preferred Grouping Authors</a></div>
							<div class="adminMenuLink{if $action == "PreferredGroupingTitles"} active{/if}"><a href="/Admin/PreferredGroupingTitles">Preferred Grouping Titles</a></div>
							<hr class="menu">
							<div class="adminMenuLink{if $action == "AuthorEnrichment"} active{/if}"><a href="/Admin/AuthorEnrichment">Author Enrichment</a></div>
							<div class="adminMenuLink{if $action == "Covers"} active{/if}"><a href="/Admin/Covers">Upload Custom Cover</a></div>
							<div class="adminMenuLink{if $action == "NovelistInfo"} active{/if}"><a href="/Admin/NovelistInfo">NoveList Information</a></div>
							{if $ils == 'Sierra'}
								<hr class="menu">
								<div class="adminMenuLink{if $action == "ActiveOrders"} active{/if}"><a href="/Admin/ActiveOrders">Sierra Active Orders</a></div>
							{/if}
						</div>
					</div>
				</div>
			{/if}



				{if $loggedIn && $userRoles}
						{if in_array('opacAdmin', $userRoles) ||
						($user->isValidForHoopla() && (in_array('cataloging', $userRoles) || in_array('libraryAdmin', $userRoles)|| in_array('libraryManager', $userRoles)) )}
								{assign var="showHooplaAPIlink" value=true}
						{else}
								{assign var="showHooplaAPIlink" value=false}
						{/if}
						{if in_array('cataloging', $userRoles) || in_array('opacAdmin', $userRoles)}
								{assign var="showOverDriveAPIlink" value=true}
						{else}
								{assign var="showOverDriveAPIlink" value=false}
						{/if}

						{if $showOverDriveAPIlink || $showHooplaAPIlink}
								{if in_array($action, array('HooplaInfo', 'OverDriveAPIData'))}
										{assign var="curSection" value=true}
								{else}
										{assign var="curSection" value=false}
								{/if}
							<div class="panel{if $curSection} active{/if}">
								<a href="#eContentInfoMenu" data-bs-toggle="collapse" data-bs-parent="#adminMenuAccordion">
									<div class="panel-heading">
										<div class="panel-title">
											eContent Info
										</div>
									</div>
								</a>
								<div id="eContentInfoMenu" class="panel-collapse collapse {if $curSection}show{/if}">
									<div class="panel-body">
											{if $showOverDriveAPIlink}
												<div class="adminMenuLink{if $action == "OverDriveAPIData"} active{/if}"><a href="/Admin/OverDriveAPIData">OverDrive API Information</a></div>
											{/if}
											{if $showHooplaAPIlink}
												<div class="adminMenuLink{if $action == "HooplaInfo"} active{/if}"><a href="/Admin/HooplaInfo">Hoopla API Information</a></div>
											{/if}
									</div>
								</div>
							</div>
						{/if}
				{/if}

			{if $loggedIn && $userRoles && (in_array('libraryAdmin', $userRoles) || in_array('opacAdmin', $userRoles) || in_array('cataloging', $userRoles))}
				{if in_array($action, array('RecordGroupingLog', 'ReindexLog', 'SierraExportLog', 'PolarisExportLog', 'OverDriveExtractLog', 'HooplaExportLog', 'CronLog'))}
					{assign var="curSection" value=true}
				{else}
					{assign var="curSection" value=false}
				{/if}
				<div class="panel{if $curSection} active{/if}">
					<a href="#LogMenu" data-bs-toggle="collapse" data-bs-parent="#adminMenuAccordion">
						<div class="panel-heading">
							<div class="panel-title">
								Logs
							</div>
						</div>
					</a>
					<div id="LogMenu" class="panel-collapse collapse {if $curSection}show{/if}">
						<div class="panel-body">
							{if in_array('opacAdmin', $userRoles)}
									<div class="adminMenuLink{if $action == "CronLog"} active{/if}"><a href="/Log/CronLog">Cron Log</a></div>
							{/if}
							<div class="adminMenuLink{if $action == "RecordGroupingLog"} active{/if}"><a href="/Log/RecordGroupingLog">Record Grouping Log</a></div>
							<div class="adminMenuLink{if $action == "ReindexLog"} active{/if}"><a href="/Log/ReindexLog">Reindex Log</a></div>
								{if ($ils == 'Sierra')}
									<div class="adminMenuLink{if $action == "SierraExportLog"} active{/if}"><a href="/Log/SierraExportLog">Sierra Export Log</a></div>
								{/if}
								{if ($ils == 'Polaris')}
									<div class="adminMenuLink{if $action == "PolarisExportLog"} active{/if}"><a href="/Log/PolarisExportLog">Polaris Export Log</a></div>
								{/if}
							<div class="adminMenuLink{if $action == "OverDriveExtractLog"} active{/if}"><a href="/Log/OverDriveExtractLog">OverDrive Extract Log</a></div>
							<div class="adminMenuLink{if $action == "HooplaExportLog"} active{/if}"><a href="/Log/HooplaExportLog">Hoopla Export Log</a></div>
						</div>
					</div>
				</div>
			{/if}

			{if $loggedIn && $userRoles && (in_array('archives', $userRoles))}
				{if in_array($action, array('ArchivePrivateCollections', 'ArchiveRequests', 'AuthorshipClaims', 'ClearArchiveCache', 'ArchiveUsageByNamespace', 'ArchiveUsageByContentType'))}
					{assign var="curSection" value=true}
				{else}
					{assign var="curSection" value=false}
				{/if}
				<div class="panel{if $curSection} active{/if}">
					<a href="#archivesMenu" data-bs-toggle="collapse" data-bs-parent="#adminMenuAccordion">
						<div class="panel-heading">
							<div class="panel-title">
								Archives
							</div>
						</div>
					</a>
					<div id="archivesMenu" class="panel-collapse collapse {if $curSection}show{/if}">
						<div class="panel-body">
							<div class="adminMenuLink{if $action == "ArchiveRequests"} active{/if}"><a href="/Admin/ArchiveRequests">Archive Material Requests</a></div>
							<div class="adminMenuLink{if $action == "AuthorshipClaims"} active{/if}"><a href="/Admin/AuthorshipClaims">Archive Authorship Claims</a></div>
{* Hide till Islandora2 equivalent is created; or these pages are removed. pascal 6/15/2026
							<hr class="menu">
							<div class="adminMenuLink{if $action == "ArchiveUsage"} active{/if}"><a href="/Admin/ArchiveUsageByNamespace">Archive Usage by Namespace</a></div>
							<div class="adminMenuLink{if $action == "ArchiveUsageByContentType"} active{/if}"><a href="/Admin/ArchiveUsageByContentType">Archive Usage by Content Type</a></div>
*}
							{if in_array('archives', $userRoles) && in_array('opacAdmin', $userRoles)}
								<hr class="menu">
								<div class="adminMenuLink{if $action == "ArchivePrivateCollections"} active{/if}"><a href="/Admin/ArchivePrivateCollections">Archive Private Collections and Objects</a></div>
{*								<div class="adminMenuLink{if $action == "ClearArchiveCache"} active{/if}"><a href="/Admin/ClearArchiveCache">Clear Cache</a></div>*}
							{/if}
						</div>
					</div>
				</div>
			{/if}

			{if $loggedIn && $userRoles && (in_array('opacAdmin', $userRoles) || in_array('libraryAdmin', $userRoles) || in_array('circulationReports', $userRoles))}
				{if $module == 'Circa'}
					{assign var="curSection" value=true}
				{else}
					{assign var="curSection" value=false}
				{/if}
				<div class="panel{if $curSection} active{/if}">
					<a href="#circulationMenu" data-bs-toggle="collapse" data-bs-parent="#adminMenuAccordion">
						<div class="panel-heading">
							<div class="panel-title">
								Offline Circulation
							</div>
						</div>
					</a>
					<div id="circulationMenu" class="panel-collapse collapse {if $curSection}show{/if}">
						<div class="panel-body">
							{if $loggedIn && $userRoles && in_array('opacAdmin', $userRoles)}
								<div class="adminMenuLink{if $action == "MigrateCircs" && $module == "Circa"} active{/if}"><a href="/Circa/MigrateCircs">Migrate Circs</a></div>
							{/if}
							<div class="adminMenuLink{if $action == "OfflineCirculation" && $module == "Circa"} active{/if}"><a href="/Circa/OfflineCirculation">Offline Circulation</a></div>
							<div class="adminMenuLink{if $action == "OfflineCirculationReport" && $module == "Circa"} active{/if}"><a href="/Circa/OfflineCirculationReport">Offline Circulation Report</a></div>
							<div class="adminMenuLink{if $action == "OfflineHoldsReport" && $module == "Circa"} active{/if}"><a href="/Circa/OfflineHoldsReport">Offline Holds Report</a></div>
						</div>
					</div>
				</div>
			{/if}

			{if $loggedIn && $userRoles && (in_array('opacAdmin', $userRoles) || in_array('libraryAdmin', $userRoles) || in_array('libraryManager', $userRoles) || in_array('locationManager', $userRoles) || in_array('contentEditor', $userRoles))}
				{if $module == "LibrarianReview" || $action == "LibrarianReviews"}
					{assign var="curSection" value=true}
				{else}
					{assign var="curSection" value=false}
				{/if}
				<div class="panel{if $curSection} active{/if}">
					<a href="#editorialReviewMenu" data-bs-toggle="collapse" data-bs-parent="#adminMenuAccordion">
						<div class="panel-heading">
							<div class="panel-title">
								Librarian Reviews
							</div>
						</div>
					</a>
					<div id="editorialReviewMenu" class="panel-collapse collapse {if $curSection}show{/if}">
						<div class="panel-body">
							<div class="adminMenuLink{if $action == "LibrarianReviews"} active{/if}"><a href="/Admin/LibrarianReviews">Librarian Reviews</a></div>
							<div class="adminMenuLink"><a href="/Admin/LibrarianReviews?objectAction=addNew">New Review</a></div>
						</div>
					</div>
				</div>
			{/if}

			{if in_array('locationReports', $userRoles)}
				{if in_array($action, array('StudentReport'))}
					{assign var="curSection" value=true}
				{else}
					{assign var="curSection" value=false}
				{/if}
				<div class="panel{if $curSection} active{/if}">
					<a href="#reportsMenu" data-bs-toggle="collapse" data-bs-parent="#adminMenuAccordion">
						<div class="panel-heading">
							<div class="panel-title">
								Reports
							</div>
						</div>
					</a>
					<div id="reportsMenu" class="panel-collapse collapse {if $curSection}show{/if}">
						<div class="panel-body">
							{if ($ils == 'CarlX' || $ils == 'Sierra') && $loggedIn && $userRoles && (in_array('locationReports', $userRoles))}
								<div class="adminMenuLink{if $action == "StudentReport"} active{/if}"><a href="/Report/StudentReport">Student Reports</a></div>
							{/if}
						</div>
					</div>
				</div>
			{/if}
		</div>

		{include file="library-links.tpl" libraryLinks=$libraryAccountLinks linksId='home-library-account-links' section='Account'}
	</div>
{/if}
<script>
	$(function () {ldelim} {* Load menu data only after document is ready, since requires Globals.activeModule & Globals.activeAction *}
		Pika.Account.loadMenuData();
		{rdelim});
</script>
{/strip}
