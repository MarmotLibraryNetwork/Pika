<?php
/*
 * Pika Discovery Layer
 * Copyright (C) 2026  Marmot Library Network
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

require_once ROOT_DIR . '/Action.php';
require_once ROOT_DIR . '/sys/Pika/Functions.php';
use function Pika\Functions\{recaptchaGetQuestion, recaptchaIsValid};

class AJAX extends AJAXHandler {

	protected $methodsThatRespondWithHTML = [
		'getProspectorResults',
	];

	protected $methodsThatRespondWithJSONUnstructured = [
		'sendEmail',
		'getMoreSearchResults',
		'loadExploreMoreBar',
		'getDplaResults',
		'getEmailForm',
		'GetAutoSuggestList',
	];

//	protected $methodsThatRespondWithXML = [
//		'IsLoggedIn',
//	];

//	function IsLoggedIn(){
//		echo "<result>" . (UserAccount::isLoggedIn() ? "True" : "False") . "</result>";
//	}

	// Email Search Results
	function sendEmail(){
		global $interface;
		global $configArray;
		$recaptchaValid = recaptchaIsValid('email_search_results');
		if (UserAccount::isLoggedIn() || $recaptchaValid){

			$subject = translate('Library Catalog Search Result');
			$url     = $_REQUEST['sourceUrl'];
			$to      = $_REQUEST['to'];
			$replyTo = $_REQUEST['from']; // Use this for the reply-to field of the email now.
			$message = $_REQUEST['message'];
			$interface->assign('from', $replyTo);
			if (!str_contains($message, 'http') && !str_contains($message, 'mailto') && $message == strip_tags($message)){
				$interface->assign('message', $message);
				$interface->assign('msgUrl', $url);
				$body = $interface->fetch('Emails/share-link.tpl');

				require_once ROOT_DIR . '/sys/PikaMailer.php';
				$mail        = new PikaMailer();
				// Send from the site email since sending from another email address will result in the email being marked as spam.
				// Reply-To the sender's address so the recipient can answer them directly.
				$emailResult = $mail->send($to, $configArray['Site']['email'], $subject, $body, $replyTo);

				if ($emailResult === true){
					$result = [
						'result'  => true,
						'message' => 'Your e-mail was sent successfully.',
					];
				}elseif (PEAR_Singleton::isError($emailResult)){
					$result = [
						'result'  => false,
						'message' => "Your e-mail message could not be sent: {$emailResult->message}.",
					];
				}else{
					$result = [
						'result'  => false,
						'message' => 'Your e-mail message could not be sent due to an unknown error.',
					];

					$this->logger->error("Mail List Failure (unknown reason), parameters: $to, $replyTo, $subject, $body");
				}
			}else{
				$result = [
					'result'  => false,
					'message' => 'Sorry, we can&apos;t send e-mails with html or other data in it.',
				];
			}
		}else{ // logged in check, or captcha check
			$result = [
				'result'  => false,
				'message' => "Sorry, we couldn't confirm you're not a bot. Please try again in a moment, or log in to skip verification.",
			];
		}

		return $result;
	}

	/**
	 * Data source for the jQuery autocomplete plugin
	 *
	 * @return array
	 */
	function GetAutoSuggestList(): array{
		global $library;
		if ($library && $library->archiveOnlyInterface){
			return [];
		}
		require_once ROOT_DIR . '/sys/Search/SearchSuggestions.php';
		/** @var Memcache $memCache */
		global $memCache;
		global $solrScope;
		$searchTerm        = $_REQUEST['searchTerm'] ?? $_REQUEST['q'];
		$searchType        = $_REQUEST['type'] ?? '';
		$cacheKey          = 'auto_suggest_list_' .$solrScope. '_' . urlencode($searchType) . '_' . urlencode($searchTerm);
		$searchSuggestions = $memCache->get($cacheKey);
		if (!$searchSuggestions || isset($_REQUEST['reload']) || !is_array($searchSuggestions)){
			$searchSuggestions = [];
			$commonSearches    = SearchSuggestions::getAllSuggestions($searchTerm, $searchType);
			foreach ($commonSearches as $searchTerm){
				$searchSuggestions[] = $searchTerm['phrase'];
			}
			global $configArray;
			$memCache->set($cacheKey, $searchSuggestions, 0, $configArray['Caching']['search_suggestions']);
//			global $timer;
//			$timer->logTime("Loaded search suggestions $cacheKey");
		}
		return $searchSuggestions;
	}

	/**
	 * Fetches ILL availability results to append at the end of a search results page,
	 * using the search terms from the saved search identified by $_GET['prospectorSavedSearchId'].
	 *
	 * Only fires when the library has both enableProspectorIntegration and
	 * showProspectorResultsAtEndOfSearch enabled. Returns rendered HTML of the
	 * Prospector results panel or an empty string if the search ID is invalid or
	 * the saved search cannot be restored.
	 *
	 * @return string Rendered HTML from Search/ajax-prospector.tpl, or empty string
	 */
	function getProspectorResults(){
		$prospectorSavedSearchId = $_GET['prospectorSavedSearchId'] ?? null;
		if (ctype_digit($prospectorSavedSearchId)){
			global $configArray;
			if ($configArray['Content']['Prospector']){
				global $library;
				if ($library && $library->enableProspectorIntegration){
					global $interface;
					//global $timer;

					/** @var SearchObject_Solr $searchObject */
					$searchObject = SearchObjectFactory::initSearchObject();
					$searchObject->init();
					$searchObject = $searchObject->restoreSavedSearch($prospectorSavedSearchId, false);

					if (is_a($searchObject, 'SearchObject_Solr')){
						// Load results from Prospector
						$ILLDriver = $configArray['InterLibraryLoan']['ILLDriver'];
						/** @var Prospector|AutoGraphicsShareIt $prospector */
						require_once ROOT_DIR . '/sys/InterLibraryLoanDrivers/' . $ILLDriver . '.php';
						$prospector = new $ILLDriver();
						if ($library->showProspectorResultsAtEndOfSearch){
							// Only show prospector results within search results if enabled
							$prospectorResults = $prospector->getTopSearchResults($searchObject->getSearchTerms(), 5);
							$interface->assign('prospectorResults', $prospectorResults['records'] ?? []);
						}
						$innReachEncoreName = $configArray['InterLibraryLoan']['innReachEncoreName'];
						$prospectorLink     = $prospector->getSearchLink($searchObject->getSearchTerms());
						$interface->assign('innReachEncoreName', $innReachEncoreName);
						$interface->assign('prospectorLink', $prospectorLink);
						//$timer->logTime('load Prospector titles');
						return $interface->fetch('Search/ajax-prospector.tpl');
					}
				}
			}
		}
		return '';
	}


	function getEmailForm(){
		global $interface;
		if (!UserAccount::isLoggedIn()){
			$captchaCode = recaptchaGetQuestion('email_search_results');
			$interface->assign('captcha', $captchaCode);
		}
		if (UserAccount::isLoggedIn()){
			/** @var User $user */
			$user = UserAccount::getActiveUserObj();
			if (!empty($user->email)){
				$interface->assign('from', $user->email);
			}
		}

		return [
			'title'        => 'E-Mail Search',
			'modalBody'    => $interface->fetch('Search/email.tpl'),
			'modalButtons' => "<button class='tool btn btn-primary' onclick='$(\"#emailSearchForm\").submit();'>Send E-Mail</button>",
		];
	}

	function getDplaResults(){
		$this->setShowCovers(); // Need to set this so that DPLA cover images will be shown
		require_once ROOT_DIR . '/sys/SearchObject/DPLA.php';
		$dpla             = new DPLA();
		$searchTerm       = $_REQUEST['searchTerm'];
		$results          = $dpla->getDPLAResults($searchTerm);
		$formattedResults = $dpla->formatResults($results['records']);

		$returnVal = [
			'rawResults'       => $results['records'],
			'formattedResults' => $formattedResults,
		];

		//Format the results
		return $returnVal;
	}

	function getMoreSearchResults($displayMode = 'covers'){
		// Called Only for Covers mode //
		$success = true; // set to false on error

//		$currentPage = isset($_REQUEST['pageToLoad']) ? $_REQUEST['pageToLoad'] : 1;
//		$query = ltrim($_REQUEST['query'], '?');
//		parse_str($query, $_REQUEST);
//		$_REQUEST['page'] = $currentPage;
		// quick & dirty way to get search parameters

		// More involved method for grabbing variables
		//		parse_str($query, $searchParams);
//		$test = array_merge($_REQUEST, $searchParams, array('page' => $currentPage));
//		$_REQUEST = $test;

		if (isset($_REQUEST['view'])){
			$_REQUEST['view'] = $displayMode;
		} // overwrite any display setting for now

		/** @var string $searchSource */
//		$searchSource = isset($searchParams['searchSource']) ? $searchParams['searchSource'] : 'local';
		$searchSource = $_REQUEST['searchSource'] ?? 'local';

		// Initialize from the current search globals
		/** @var SearchObject_Solr $searchObject */
		$searchObject = SearchObjectFactory::initSearchObject();
		$searchObject->init($searchSource);

//		if ($displayMode == 'covers') {
		$searchObject->setLimit(24); // a set of 24 covers looks better in display
//		}

		// Process Search
		$result = $searchObject->processSearch(true, true);
		if (PEAR_Singleton::isError($result)){
			PEAR_Singleton::raiseError($result->getMessage());
			$success = false;
		}
		$searchObject->close();

		// Process for Display //
		$recordSet = $searchObject->getResultRecordHTML();
//		if ($displayMode == 'covers'){
		$displayTemplate = 'Search/covers-list.tpl'; // structure for bookcover tiles

		// Rating Settings
		global $library, $location;  /** @var Library $library */
		$browseCategoryRatingsMode = null;
		if ($location){
			$browseCategoryRatingsMode = $location->browseCategoryRatingsMode;
		} // Try Location Setting
		if (!$browseCategoryRatingsMode){
			$browseCategoryRatingsMode = $library->browseCategoryRatingsMode;
		}  // Try Library Setting

		// when the Ajax rating is turned on, they have to be initialized with each load of the category.
		if ($browseCategoryRatingsMode == 'stars'){
			$recordSet[] = '<script>Pika.Ratings.initializeRaters()</script>';
		}

//		}
//		else { // default
//			$displayTemplate = 'Search/list-list.tpl'; // structure for regular results
//		}
		global $interface;
		$interface->assign('recordSet', $recordSet);
		$records = $interface->fetch($displayTemplate);
		$result  = [
			'success' => $success,
			'records' => $records,
		];
		// let front-end know if we have reached the end of the result set
		if ($searchObject->getPage() * $searchObject->getLimit() >= $searchObject->getResultTotal()){
			$result['lastPage'] = true;
		}
		return $result;
	}

	private $validExploreMoreSections = [
		'catalog',
		'archive',
		//'ebsco',
	];
	/**
	 * AJAX handler for populating the Explore More Bar on search results pages.
	 *
	 * Called on page 1 of any search results page. Loads cross-section tiles so
	 * patrons can discover related content in other parts of the system:
	 *
	 *  - Catalog tiles  (always, unless already on the catalog section)
	 *  - Archive tiles  (Islandora2 or legacy Islandora, unless already on the archive section)
	 *
	 * Request parameters:
	 *   section    — the section the patron is currently browsing:
	 *                'catalog' | 'archive' | 'ebsco' (defaults to 'catalog')
	 *   searchTerm — the current search query string (URL-encoded)
	 *   page       — current result page; bar is skipped for pages > 1
	 *
	 * @return array{success: bool, exploreMoreBar?: string}
	 */
	function loadExploreMoreBar(){
		$result = [
			'success' => false,
		];
		if (isset($_REQUEST['page']) && $_REQUEST['page'] > 1){
			// Only populate Explore More Bar on the first page of any kind of results
			return $result;
		}

		// $section is actually the type of Search Results the request is coming from
		$section = $_REQUEST['section'];
		if (!in_array($section, $this->validExploreMoreSections)){
			$section = 'catalog'; // If not a valid section, default to the catalog section
		}
		$searchTerm = $_REQUEST['searchTerm'];
		if (is_array($searchTerm)){
			$this->logger->warning('loadExploreMoreBar: searchTerm is an array: ', $searchTerm);
			$searchTerm = reset($searchTerm);
		}
		$searchTerm = urldecode(html_entity_decode($searchTerm));

		$exploreMoreOptions = [];

		// Catalog options are always loaded from the catalog (not when already on the catalog section)
		if ($section != 'catalog'){
			require_once ROOT_DIR . '/sys/ExploreMore.php';
			$legacyExploreMore  = new ExploreMore();
			$exploreMoreOptions = $legacyExploreMore->loadCatalogOptions($exploreMoreOptions, $searchTerm);
		}

		// Archive options: use the appropriate ExploreMore class based on which archive is enabled
		global $library;
		if ($section != 'archive' && !empty($library->enableArchive)){
			global $configArray;
			if (!empty($configArray['Islandora2']['enabled'])){
				require_once ROOT_DIR . '/sys/Archive2/ExploreMore.php';
				$archiveExploreMore = new \Archive2\ExploreMore();
				$exploreMoreOptions = $archiveExploreMore->loadArchiveExploreMoreBarOptions($exploreMoreOptions, $searchTerm);
			} elseif (!empty($configArray['Islandora']['enabled'])){
				require_once ROOT_DIR . '/sys/ExploreMore.php';
				$legacyExploreMore  = $legacyExploreMore ?? new ExploreMore();
				$exploreMoreOptions = $legacyExploreMore->loadLegacyArchiveOptions($exploreMoreOptions, $searchTerm);
			}
		}

		if (count($exploreMoreOptions) > 0){
			global $interface;
			$interface->assign([
				'activeSection'      => $section,
				'exploreMoreOptions' => $exploreMoreOptions,
			]);

			$result = [
				'success'        => true,
				'exploreMoreBar' => $interface->fetch('Search/explore-more-bar.tpl'),
			];
		}

		return $result;
	}

}

function ar2xml($ar){
	$doc               = new DOMDocument('1.0', 'utf-8');
	$doc->formatOutput = true;
	foreach ($ar as $facet => $value){
		$element = $doc->createElement($facet);
		foreach ($value as $term => $cnt){
			$child = $doc->createElement('term', $term);
			$child->setAttribute('count', $cnt);
			$element->appendChild($child);
		}
		$doc->appendChild($element);
	}

	return strstr($doc->saveXML(), "\n");
}
