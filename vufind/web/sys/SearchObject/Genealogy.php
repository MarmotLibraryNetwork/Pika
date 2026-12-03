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
require_once ROOT_DIR . '/sys/Search/Solr.php';
require_once ROOT_DIR . '/sys/SearchObject/Base.php';
require_once ROOT_DIR . '/RecordDrivers/Factory.php';
require_once ROOT_DIR . '/sys/Location/Location.php';

/**
 * Search Object class
 *
 * This is the default implementation of the SearchObjectBase class, providing the
 * Solr-driven functionality used by VuFind's standard Search module.
 */
class SearchObject_Genealogy extends SearchObject_Base {
	protected string $searchIni = 'genealogySearches';
	protected string $searchSource = 'genealogy';
	// Publicly viewable version
	private $publicQuery = null;

	// Facets
	private $facetOffset = null;
	private $facetSort = null;

	// Index
	private $index = null;
	protected ?string $defaultIndex = "GenealogyKeyword";
	// Field List
	private $fields = '*,score';
	// HTTP Method
	private $method = 'GET';
//	private $method = 'POST';

	// OTHER VARIABLES

	// In each class, set the specific range filters based on the Search Object
	protected $rangeFilters = [];
	protected $dateFilters = ['birthYear', 'deathYear'];

	/**
	 * Constructor. Initialize some details about the server
	 *
	 * @access  public
	 */
	public function __construct(){
		// Call base class constructor
		parent::__construct();

		global $configArray;
		global $timer;

		$this->searchType      = 'genealogy';
		$this->basicSearchType = 'genealogy';
		//$this->searchSource    = 'genealogy'; // This is required so that saved genealogy searches can be restored with the correct source

		// Initialize the index
		// Include our solr index
		$class = $configArray['Genealogy']['engine'];
		require_once ROOT_DIR . "/sys/Search/$class.php";
		$this->indexEngine = new $class($configArray['Genealogy']['url'], $configArray['Genealogy']['default_core']);
		$timer->logTime('Created Index Engine for Genealogy');

		// Get default facet settings
		$this->allFacetSettings = getExtraConfigArray('genealogyFacets');
		$this->facetConfig      = [];

		$this->initFacetLimit();

		$translatedFacets = $this->getFacetSetting('Advanced_Settings', 'translated_facets');
		if (is_array($translatedFacets)){
			$this->translatedFacets = $translatedFacets;
		}

		// Load search preferences
		$searchSettings     = getExtraConfigArray($this->searchIni);
		//$this->defaultIndex = 'GenealogyKeyword'; // Shouldn't need to be set in constructor now
		if (isset($searchSettings['General']['default_sort'])){
			$this->defaultSort = $searchSettings['General']['default_sort'];
		}
		if (isset($searchSettings['DefaultSortingByType']) &&
			is_array($searchSettings['DefaultSortingByType'])){
			$this->defaultSortByType = $searchSettings['DefaultSortingByType'];
		}
		if (isset($searchSettings['Basic_Searches'])){
			$this->basicTypes = $searchSettings['Basic_Searches'];
		}
		if (isset($searchSettings['Advanced_Searches'])){
			$this->advancedSearchTypes = $searchSettings['Advanced_Searches'];
		}

		// Load sort preferences (or defaults if none in .ini file):
		if (isset($searchSettings['Sorting'])){
			$this->sortOptions = $searchSettings['Sorting'];
		}else{
			$this->sortOptions = [
				'relevance' => 'sort_relevance',
				'year'      => 'sort_year',
				'year asc'  => 'sort_year asc',
				'title'     => 'sort_title'
			];
		}

		// Load Spelling preferences
		$this->spellcheck       = $configArray['Spelling']['enabled'];
		$this->spellingLimit    = $configArray['Spelling']['limit'];
		$this->spellSimple      = $configArray['Spelling']['simple'];
		$this->spellSkipNumeric = $configArray['Spelling']['skip_numeric'] ?? true;

		// Debugging
		$this->indexEngine->debug          = $this->debug;
		$this->indexEngine->debugSolrQuery = $this->debugSolrQuery;

		$this->recommendIni = $this->searchIni;


		$timer->logTime('Setup Solr Search Object');
	}

	/**
	 * Initialize the object from the global
	 *  search parameters in $_REQUEST.
	 *
	 * @access  public
	 * @return  boolean
	 */
	public function init($searchSource = null){
		// Call the standard initialization routine in the parent:
		parent::init($searchSource);

		//********************
		// Check if we have a saved search to restore -- if restored successfully,
		// our work here is done; if there is an error, we should report failure;
		// if restoreSavedSearch returns false, we should proceed as normal.
		$restored = $this->restoreSavedSearch();
		if ($restored === true){
			return true;
		}elseif (PEAR_Singleton::isError($restored)){
			return false;
		}

		//********************
		// Initialize standard search parameters
		$this->initView();
		$this->initPage();
		$this->initSort();
		$this->initFilters();

		//********************
		// Basic Search logic
		if (!$this->initBasicSearch()){
			$this->initAdvancedSearch();
		}

		// If a query override has been specified, log it here
		if (isset($_REQUEST['q'])){
			$this->query = $_REQUEST['q'];
		}

		return true;
	} // End init()

	/**
	 * Initialize the object for retrieving advanced
	 *   search screen facet data from inside solr.
	 *
	 * @access  public
	 * @return  boolean
	 */
	public function initAdvancedFacets(){
		// Call the standard initialization routine in the parent:
		parent::init();

		//********************
		// Adjust facet options to use advanced settings
		$this->facetConfig = $this->allFacetSettings['Advanced'] ?? [];
		$this->initFacetLimit('Advanced_Settings');

		// Spellcheck is not needed for facet data!
		$this->spellcheck = false;

		//********************
		// Basic Search logic
		$this->searchTerms[] = [
			'index'   => $this->defaultIndex,
			'lookfor' => ""
		];

		return true;
	}

	/**
	 * Used during repeated deminification (such as search history).
	 *   To scrub fields populated above.
	 *
	 * @access  private
	 */
	protected function purge(){
		// Call standard purge:
		parent::purge();

		// Make some Solr-specific adjustments:
		$this->query       = null;
		$this->publicQuery = null;
	}

	/**
	 * Switch the spelling dictionary to basic
	 *
	 * @access  public
	 */
	public function useBasicDictionary(){
		$this->dictionary = 'basicSpell';
	}

	/**
	 * Return the field (index) searched by a basic search
	 *
	 * @access  public
	 * @return  string   The searched index
	 */
	public function getSearchIndex(){
		// Use normal parent method for non-advanced searches.
		return $this->searchType == $this->basicSearchType ? parent::getSearchIndex() : null;
	}

	/**
	 * Return the record set from the search results.
	 *
	 * @access  public
	 * @return  array   recordSet
	 */
	public function getResultRecordSet(){
		//Marmot add shortIds without dot for use in display.
		$recordSet = $this->indexResult['response']['docs'];
		foreach ($recordSet as $key => $record){
			$recordSet[$key] = $record;
		}
		return $recordSet;
	}

	/**
	 * Use the record driver to build an array of HTML displays from the search
	 * results.
	 *
	 * @access  public
	 * @return  array   Array of HTML chunks for individual records.
	 */
	public function getResultRecordHTML(){
		global $interface;

		$html = [];
		for ($x = 0;$x < count($this->indexResult['response']['docs']);$x++){
			$current = &$this->indexResult['response']['docs'][$x];
			// The position within the whole result set, not just within this page: PersonRecord sends this
			// on to the person page as recordIndex, and getNextPrevLinks() below converts it back into a
			// page plus an offset within that page to find the neighboring people.
			$interface->assign('resultIndex', $x + 1 + (($this->page - 1) * $this->limit));
			$record = RecordDriverFactory::initRecordDriver($current);
			if (!PEAR_Singleton::isError($record)){
				$interface->assign('recordDriver', $record);
				$html[] = $interface->fetch($record->getSearchResult($this->view));
			}else{
				$html[] = 'Unable to find record';
			}
		}
		return $html;
	}

	/**
	 * Set an search query of the Id field
	 *
	 * @access  public
	 * @param array $ids Record IDs to load
	 */
	public function setQueryIDs($ids){
		$this->query = self::IDFIELD . ':(' . implode(' ', $ids) . ')';
		//$this->query = 'id:(' . implode(' ', $ids) . ')';
		// separating by a single space is the equivalent of adding explicit ORs
		// because the default q.op is OR
	}

	/**
	 * Set an overriding facet sort order.
	 *
	 * @access  public
	 * @param string $newSort Sort string
	 */
	public function setFacetSortOrder($newSort){
		// As of Solr 1.4 valid values are:
		// 'count' = relevancy ranked
		// 'index' = index order, most likely alphabetical
		// more info : http://wiki.apache.org/solr/SimpleFacetParameters#facet.sort
		if ($newSort == 'count' || $newSort == 'index'){
			$this->facetSort = $newSort;
		}
	}

	/**
	 * Turn the list of spelling suggestions into an array of urls
	 *   for on-screen use to implement the suggestions.
	 *
	 * @access  public
	 * @return  array     Spelling suggestion data arrays
	 */
	public function getSpellingSuggestions(){
		global $configArray;

		$returnArray = [];
		if (count($this->suggestions) == 0){
			return $returnArray;
		}
		$tokens = $this->spellingTokens($this->buildSpellingQuery());

		foreach ($this->suggestions as $term => $details){
			// Find out if our suggestion is part of a token
			$inToken    = false;
			$targetTerm = '';
			foreach ($tokens as $token){
				// TODO - Do we need stricter matching here?
				//   Similar to that in replaceSearchTerm()?
				if (stripos($token, $term) !== false){
					$inToken = true;
					// We need to replace the whole token
					$targetTerm = $token;
					// Go and replace this token
					$returnArray = $this->doSpellingReplace($term,
						$targetTerm, $inToken, $details, $returnArray);
				}
			}
			// If no tokens we found, just look
			//    for the suggestion 'as is'
			if ($targetTerm == ""){
				$targetTerm  = $term;
				$returnArray = $this->doSpellingReplace($term,
					$targetTerm, $inToken, $details, $returnArray);
			}
		}
		return $returnArray;
	}

	/**
	 * Build a string for onscreen display showing the
	 *   query used in the search (not the filters).
	 *
	 * @access  public
	 * @return  string   user-friendly version of 'query'
	 */
	public function displayQuery(){
		// Maybe this is a restored object...
		if ($this->query == null){
			$this->query = $this->indexEngine->buildQuery($this->searchTerms);
		}

		// Do we need the complex answer? Advanced searches
		if ($this->searchType == $this->advancedSearchType){
			$output = $this->buildAdvancedDisplayQuery();
			// If there is a hardcoded public query (like tags) return that
		}elseif ($this->publicQuery != null){
			$output = $this->publicQuery;
			// If we don't already have a public query, and this is a basic search
			// with case-insensitive booleans, we need to do some extra work to ensure
			// that we display the user's query back to them unmodified (i.e. without
			// capitalized Boolean operators)!
		}elseif (!$this->indexEngine->hasCaseSensitiveBooleans()){
			$output = $this->publicQuery =
				$this->indexEngine->buildQuery($this->searchTerms, true);
			// Simple answer
		}else{
			$output = $this->query;
		}

		// Empty searches will look odd to users
		if ($output == '*:*'){
			$output = '';
		}

		return $output;
	}

	/**
	 * Get the base URL for search results (including ? parameter prefix).
	 *
	 * @access  protected
	 * @return  string   Base URL
	 */
	protected function getBaseUrl(){
		// Base URL is different for author searches:
//		return $this->serverUrl . '/Genealogy/Results?';
		return $this->serverUrl . '/Union/Search?';
	}

	/**
	 * Actually process and submit the search
	 *
	 * @access  public
	 * @param bool $returnIndexErrors Should we die inside the index code if
	 *                                     we encounter an error (false) or return
	 *                                     it for access via the getIndexError()
	 *                                     method (true)?
	 * @param bool $recommendations Should we process recommendations along
	 *                                     with the search itself?
	 * @param bool $preventQueryModification Should we allow the search engine
	 *                                             to modify the query or is it already
	 *                                             a well formatted query
	 * @return  object solr result structure (for now)
	 */
	public function processSearch($returnIndexErrors = false, $recommendations = false, $preventQueryModification = false){
		// Our search has already been processed in init()
		$search = $this->searchTerms;

		// Build a recommendations module appropriate to the current search:
		if ($recommendations){
			$this->initRecommendations();
		}

		// Build Query
		$query = $preventQueryModification ? $search : $this->indexEngine->buildQuery($search, false);
		if (PEAR_Singleton::isError($query)){
			return $query;
		}

		// Only use the query we just built if there isn't an override in place.
		if ($this->query == null){
			$this->query = $query;
		}

		// Define Filter Query
		$filterQuery = $this->hiddenFilters;
		foreach ($this->filterList as $field => $filter){
			if (empty($field)){
				//Remove any empty filters if we get them
				//(typically happens when a subdomain has a function disabled that is enabled in the main scope)
				unset($this->filterList[$field]);
			}else{
				foreach ($filter as $value){
					// Special case -- allow trailing wildcards:
					if (substr($value, -1) == '*'){
						$filterQuery[] = "$field:$value";
					}elseif (preg_match('/\\A\\[.*?\\sTO\\s.*?]\\z/', $value)){
						$filterQuery[] = "$field:$value";
					}elseif (!empty($value)){
						$filterQuery[] = "$field:\"$value\"";
					}
				}
			}
		}

		// If we are only searching one field use the DisMax handler
		//    for that field. If left at null let solr take care of it
		if (count($search) == 1 && isset($search[0]['index'])){
			$this->index = $search[0]['index'];
		}

		// Build a list of facets we want from the index
		$facetSet = [];
		if (!empty($this->facetConfig)){
			foreach ($this->facetConfig as $facetField => $facetName){
				$facetSet['field'][] = $facetField;
			}
			if ($this->facetOffset != null){
				$facetSet['offset'] = $this->facetOffset;
			}
			if ($this->facetLimit != null) {
				$facetSet['limit'] = $this->facetLimit;
			}
			if ($this->facetPrefix != null){
				$facetSet['prefix'] = $this->facetPrefix;
			}
			if ($this->facetSort != null){
				$facetSet['sort'] = $this->facetSort;
			}
		}

		if (!empty($this->facetOptions)){
			$facetSet['additionalOptions'] = $this->facetOptions;
		}

		// Build our spellcheck query
		if ($this->spellcheck){
			if ($this->spellSimple){
				$this->useBasicDictionary();
			}
			$spellcheck = $this->buildSpellingQuery();

			// If the spellcheck query is purely numeric, skip it if
			// the appropriate setting is turned on.
			if ($this->spellSkipNumeric && is_numeric($spellcheck)){
				$spellcheck = '';
			}
		}else{
			$spellcheck = '';
		}

		// Get time before the query
		$this->startQueryTimer();

		// The "relevance" sort option is a Pika reserved word; we need to make
		// this null in order to achieve the desired effect with Solr:
		$finalSort = ($this->sort == 'relevance') ? null : $this->sort;

		// The first record to retrieve:
		//  (page - 1) * limit = start
		$recordStart       = ($this->page - 1) * $this->limit;
		$this->indexResult = $this->indexEngine->search(
			$this->query,      // Query string
			$this->index,      // DisMax Handler
			$filterQuery,      // Filter query
			$recordStart,      // Starting record
			$this->limit,      // Records per page
			$facetSet,         // Fields to facet on
			$spellcheck,       // Spellcheck query
			$this->dictionary, // Spellcheck dictionary
			$finalSort,        // Field to sort on
			$this->fields,     // Fields to return
			$this->method,     // HTTP Request method
			$returnIndexErrors // Include errors in response?
		);

		// Get time after the query
		$this->stopQueryTimer();

		// How many results were there?
		if (isset($this->indexResult['response']['numFound'])){
			$this->resultsTotal = $this->indexResult['response']['numFound'];
		}else{
			$this->resultsTotal = 0;
		}

		// Process spelling suggestions if no index error resulted from the query
		if ($this->spellcheck && !isset($this->indexResult['error'])){
			// Shingle dictionary
			$this->processSpelling();
			// Make sure we don't endlessly loop
			if ($this->dictionary == 'default'){
				// Expand against the basic dictionary
				$this->basicSpelling();
			}
		}

		// If extra processing is needed for recommendations, do it now:
		if ($recommendations && is_array($this->recommend)){
			foreach ($this->recommend as $currentSet){
				foreach ($currentSet as $current){
					$current->process();
				}
			}
		}

		//Add debug information to the results if available
		if ($this->debug){
			if (!empty($this->indexResult['debug']['explain'])){
				$explainInfo = $this->indexResult['debug']['explain'];
				foreach ($this->indexResult['response']['docs'] as &$result){
					if (array_key_exists($result['id'], $explainInfo)){
						$result['explain'] = $explainInfo[$result['id']];
					}
				}
			}

			global $interface;
			$interface->assign('debugSolrOutput', $this->debugOutput());
			$interface->assign('debugTiming', $this->getDebugTiming());
		}

		// Return the result set
		return $this->indexResult;
	}

	/**
	 * Process spelling suggestions from the results object
	 *
	 * @access  private
	 */
	private function processSpelling(){
		global $configArray;

		// Do nothing if spelling is disabled
		if (!$configArray['Spelling']['enabled']){
			return;
		}

		// Do nothing if there are no suggestions
		$suggestions = $this->indexResult['spellcheck']['suggestions'] ?? [];
		if (empty($suggestions)){
			return;
		}

		// Loop through the array of search terms we have suggestions for
		$suggestionList = [];
		foreach ($suggestions as $suggestion){
			$ourTerm = $suggestion[0];

			// Skip numeric terms if numeric suggestions are disabled
			if ($this->spellSkipNumeric && is_numeric($ourTerm)){
				continue;
			}

			$ourHit  = $suggestion[1]['origFreq'];
			$count   = $suggestion[1]['numFound'];
			$newList = $suggestion[1]['suggestion'];

			$validTerm = true;

			// Make sure the suggestion is for a valid search term.
			// Sometimes shingling will have bridged two search fields (in
			// an advanced search) or skipped over a stopword.
			if (!$this->findSearchTerm($ourTerm)){
				$validTerm = false;
			}

			// Unless this term had no hits
			if ($ourHit != 0){
				// Filter out suggestions we are already using
				$newList = $this->filterSpellingTerms($newList);
			}

			// Make sure it has suggestions and is valid
			if (count($newList) > 0 && $validTerm){
				// Did we get more suggestions than our limit?
				if ($count > $this->spellingLimit){
					// Cut the list at the limit
					array_splice($newList, $this->spellingLimit);
				}
				$suggestionList[$ourTerm]['freq'] = $ourHit;
				// Format the list nicely
				foreach ($newList as $item){
					if (is_array($item)){
						$suggestionList[$ourTerm]['suggestions'][$item['word']] = $item['freq'];
					}else{
						$suggestionList[$ourTerm]['suggestions'][$item] = 0;
					}
				}
			}
		}
		$this->suggestions = $suggestionList;
	}

	/**
	 * Filter a list of spelling suggestions to remove suggestions
	 *   we are already searching for
	 *
	 * @access  private
	 * @param array $termList List of suggestions
	 * @return  array    Filtered list
	 */
	private function filterSpellingTerms($termList){
		$newList = [];
		if (empty($termList)){
			return $newList;
		}

		foreach ($termList as $term){
			if (!$this->findSearchTerm($term['word'])){
				$newList[] = $term;
			}
		}
		return $newList;
	}

	/**
	 * Process facets from the results object
	 *
	 * @access  public
	 * @param array|null $filter Array of field => on-screen description
	 *                                  listing all of the desired facet fields;
	 *                                  set to null to get all configured values.
	 * @param bool $expandingLinks If true, we will include expanding URLs
	 *                                  (i.e. get all matches for a facet, not
	 *                                  just a limit to the current search) in
	 *                                  the return array.
	 * @return  array   Facets data arrays
	 */
	public function getFacetList(array|null $filter = null, bool $expandingLinks = false) :array{
		// If there is no filter, we'll use all facets as the filter:
		if (is_null($filter)){
			$filter = $this->facetConfig;
		}

		// Start building the facet list:
		$list = [];

		// If we have no facets to process, give up now
		if (!isset($this->indexResult['facet_counts']) || (!is_array($this->indexResult['facet_counts']['facet_fields']) && !is_array($this->indexResult['facet_counts']['facet_ranges']))){
			return $list;
		}

		// Loop through every field returned by the result set
		$validFields = array_keys($filter);

		$allFacets = array_merge($this->indexResult['facet_counts']['facet_fields'], $this->indexResult['facet_counts']['facet_ranges']);
		foreach ($allFacets as $field => $data){
			// Skip filtered fields and empty arrays:
			if (!in_array($field, $validFields) || count($data) < 1){
				continue;
			}

			// Initialize the settings for the current field
			$list[$field]          = [];
			$list[$field]['label'] = $filter[$field]; // Add the on-screen label
			$list[$field]['list']  = [];              // Build our array of values for this field

			// Should we translate values for the current facet?
			$translate = in_array($field, $this->translatedFacets);

			// Loop through values:
			foreach ($data as $facet){
				// Initialize the array of data about the current facet:
				$currentSettings              = [];
				$currentSettings['value']     = $facet[0];
				$currentSettings['display']   = $translate ? translate($facet[0]) : $facet[0];
				$currentSettings['count']     = $facet[1];
				$currentSettings['isApplied'] = false;
				$currentSettings['url']       = $this->renderLinkWithFilter("$field:" . $facet[0]);
				// If we want to have expanding links (all values matching the facet)
				// in addition to limiting links (filter current search with facet),
				// do some extra work:
				if ($expandingLinks){
					$currentSettings['expandUrl'] = $this->getExpandingFacetLink($field, $facet[0]);
				}

				// Is this field a current filter?
				if (in_array($field, array_keys($this->filterList))){
					// and is this value a selected filter?
					if (in_array($facet[0], $this->filterList[$field])){
						$currentSettings['isApplied']  = true;
						$currentSettings['removalUrl'] = $this->renderLinkWithoutFilter("$field:{$facet[0]}");
					}
				}

				//Setup the key to allow sorting alphabetically if needed.
				$valueKey = $facet[0];

				// Store the collected values:
				$list[$field]['list'][$valueKey] = $currentSettings;
			}

			if ($field == 'veteranOf'){
				//Add a field for Any war
				$currentSettings              = [];
				$currentSettings['value']     = '[* TO *]';
				$currentSettings['display']   = $translate ? translate('Any War') : 'Any War';
				$currentSettings['count']     = '';
				$currentSettings['isApplied'] = false;
				if (in_array($field, array_keys($this->filterList))){
					// and is this value a selected filter?
					if (in_array($currentSettings['value'], $this->filterList[$field])){
						$currentSettings['isApplied']  = true;
						$currentSettings['removalUrl'] = $this->renderLinkWithoutFilter("$field:{$facet[0]}");
					}
				}
				$currentSettings['url']          = $this->renderLinkWithFilter("veteranOf:" . $currentSettings['value']);
				$list[$field]['list']['Any War'] = $currentSettings;
			}

			//How many facets should be shown by default
			$list[$field]['valuesToShow'] = parent::NUM_FACET_VALUES_TO_SHOW;

			//Sort the facet alphabetically?
			//Sort the system and location alphabetically unless we are in the global scope
//			$list[$field]['showAlphabetically'] = false;
//			if ($list[$field]['showAlphabetically']){
//				ksort($list[$field]['list']);
//			}
		}
		return $list;
	}

	/**
	 * Load all available facet settings.  This is mainly useful for showing
	 * appropriate labels when an existing search has multiple filters associated
	 * with it.
	 *
	 * @access  public
	 * @param string $preferredSection Section to favor when loading
	 *                                              settings; if multiple sections
	 *                                              contain the same facet, this
	 *                                              section's description will be
	 *                                              favored.
	 */
	public function activateAllFacets($preferredSection = false){
		foreach ($this->allFacetSettings as $section => $values){
			foreach ($values as $key => $value){
				$this->addFacet($key, $value);
			}
		}

		if ($preferredSection && is_array($this->allFacetSettings[$preferredSection])){
			foreach ($this->allFacetSettings[$preferredSection] as $key => $value){
				$this->addFacet($key, $value);
			}
		}
	}

	/**
	 * Turn our results into an RSS feed
	 *
	 * @access  public
	 * @return  string                XML document
	 */
	public function buildRSS(){
		global $configArray;
		global $library;
		// XML HTTP header
		header('Content-type: text/xml', true);

		$baseUrl    = empty($library->catalogUrl) ? $configArray['Site']['url'] : $_SERVER['REQUEST_SCHEME'] . '://' . $library->catalogUrl;
		$this->limit = 50;
		$result      = $this->processSearch(false, false);
		foreach ($result['response']['docs'] as &$currentDoc){

			/** @var Person $record */
			$record = RecordDriverFactory::initRecordDriver($currentDoc);
			if (!PEAR_Singleton::isError($record)){
				$currentDoc['recordUrl']       = $record->getAbsoluteUrl();
				$currentDoc['title_display']   = $record->getName();
				$image                         = $baseUrl . $record->getBookcoverUrl('medium');
				$description                   = "<img src='$image'/> ";
				$currentDoc['rss_description'] = $description;
				$dateAdded                     = $record->getDateAdded();
				if (!empty($dateAdded)){
					$currentDoc['rss_date'] = date('r', $dateAdded);
				}
			}
		}

		global $interface;

		// On-screen display value for our search
		$lookfor = $this->displayQuery();

		if ($this->hasAppliedFacets()){
			// TODO : better display of filters
			$interface->assign('lookfor', $lookfor . " (" . translate('with filters') . ")");
		}else{
			$interface->assign('lookfor', $lookfor);
		}
		// The full url to recreate this search
		$interface->assign('searchUrl', $baseUrl . $this->renderSearchUrl());

		$interface->assign('result', $result);
		return $interface->fetch('Search/rss.tpl');
	}

	/**
	 * Turn our results into an Excel document
	 *
	 * @access  public
	 * @public  array      $result      Existing result set (null to do new search)
	 * @return  string                  Excel document
	 */
	public function buildExcel($result = null){
		// First, get the search results if none were provided
		// (we'll go for 50 at a time)
		if (is_null($result)){
			$this->limit = 2000;
			$result      = $this->processSearch(false, false);
		}

		// Prepare the spreadsheet
		$objPHPExcel = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
		$objPHPExcel->getProperties()->setTitle("Search Results");

		$objPHPExcel->setActiveSheetIndex(0);
		$objPHPExcel->getActiveSheet()->setTitle('Results');

		//Add headers to the table
		$sheet  = $objPHPExcel->getActiveSheet();
		$curRow = 1;
		$curCol = 1;
		$sheet->setCellValue([$curCol++, $curRow], 'First Name');
		$sheet->setCellValue([$curCol++, $curRow], 'Last Name');
		$sheet->setCellValue([$curCol++, $curRow], 'Birth Date');
		$sheet->setCellValue([$curCol++, $curRow], 'Death Date');
		$sheet->setCellValue([$curCol++, $curRow], 'Veteran Of');
		$sheet->setCellValue([$curCol++, $curRow], 'Cemetery');
		$sheet->setCellValue([$curCol++, $curRow], 'Addition');
		$sheet->setCellValue([$curCol++, $curRow], 'Block');
		$sheet->setCellValue([$curCol++, $curRow], 'Lot');
		$sheet->setCellValue([$curCol++, $curRow], 'Grave');
		$maxColumn = $curCol - 1;
        
        $_count = count($result['response']['docs']);
		for ($i = 0;$i < $_count;$i++){
			$curDoc = $result['response']['docs'][$i];
			$curRow++;
			$curCol = 1;
			//Get supplemental information from the database
			require_once ROOT_DIR . '/sys/Genealogy/Person.php';
			$person           = new Person();
			$id               = str_replace('person', '', $curDoc['id']);
			$person->personId = $id;
			if ($person->find(true)){
				//Output the row to excel
				$sheet->setCellValue([$curCol++, $curRow], isset($curDoc['firstName']) ? $curDoc['firstName'] : '');
				$sheet->setCellValue([$curCol++, $curRow], isset($curDoc['lastName']) ? $curDoc['lastName'] : '');
				$sheet->setCellValue([$curCol++, $curRow], $person->formatPartialDate($person->birthDateDay, $person->birthDateMonth, $person->birthDateYear));
				$sheet->setCellValue([$curCol++, $curRow], $person->formatPartialDate($person->deathDateDay, $person->deathDateMonth, $person->deathDateYear));
				$sheet->setCellValue([$curCol++, $curRow], isset($curDoc['veteranOf']) ? implode(', ', $curDoc['veteranOf']) : '');
				$sheet->setCellValue([$curCol++, $curRow], isset($curDoc['cemeteryName']) ? $curDoc['cemeteryName'] : '');
				$sheet->setCellValue([$curCol++, $curRow], $person->addition);
				$sheet->setCellValue([$curCol++, $curRow], $person->block);
				$sheet->setCellValue([$curCol++, $curRow], $person->lot);
				$sheet->setCellValue([$curCol++, $curRow], $person->grave);
			}
		}

		// PhpSpreadsheet column indexes start at 1 (A = 1), matching $curCol above.
		// Starting at 0 auto-sized column Z instead of A and never reached the last column.
		for ($i = 1;$i <= $maxColumn;$i++){
			$sheet->getColumnDimensionByColumn($i)->setAutoSize(true);
		}

		//Output to the browser
		header("Last-Modified: " . gmdate("D, d M Y H:i:s") . " GMT");
		header("Cache-Control: no-store, no-cache, must-revalidate");
		header("Cache-Control: post-check=0, pre-check=0", false);
		header("Pragma: no-cache");
		header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
		header('Content-Disposition: attachment;filename="Results.xlsx"');

		$objWriter = \PhpOffice\PhpSpreadsheet\IOFactory::createWriter($objPHPExcel, 'Xlsx');
		$objWriter->save('php://output'); //THIS DOES NOT WORK WHY?
		$objPHPExcel->disconnectWorksheets();
		unset($objPHPExcel);
	}

	/**
	 * Retrieves a document specified by the ID.
	 *
	 * @param string $id The document to retrieve from Solr
	 * @param null|string $fieldsToReturn An optional list of fields to return separated by commas
	 * @return  array              The requested document
	 * @throws Exception
	 * @access  public
	 */
	function getRecord($id, $fieldsToReturn = null){
		return $this->indexEngine->getRecord($id, $fieldsToReturn);
	}

	/**
	 * Retrieves Solr Documents for an array of grouped Work Ids
	 * @param string[] $ids The groupedWork Id of the Solr document to retrieve
	 * @param null|string $fieldsToReturn An optional list of fields to return separated by commas
	 * @return array The Solr document of the grouped Work
	 */
	function getRecords($ids){
		return $this->indexEngine->getRecords($ids, $fieldsToReturn = null, count($ids));
	}

	/**
	 * Get an array of strings to attach to a base URL in order to reproduce the
	 * current search.
	 *
	 * @access  protected
	 * @return  array    Array of URL parameters (key=url_encoded_value format)
	 */
	protected function getSearchParams(){
		$params = parent::getSearchParams();
		// Take the genealogy search type from the search object itself, falling back to the request only
		// when the object cannot supply a valid one (an advanced search, or a search with no terms).  A
		// person page carries no genealogyType, so reading the request first would rewrite every search
		// restored there as a keyword search. //TODO: can this be replaced with general $_REQUEST['type']
		$genealogyType = $this->getSearchIndex();
		if (empty($genealogyType) || !array_key_exists($genealogyType, $this->basicTypes)){
			$genealogyType = $_REQUEST['genealogyType'] ?? $this->defaultIndex;
		}
		$params[] = 'genealogyType=' . urlencode($genealogyType);
		// Genealogy results are rendered through Union/Search, which picks the index to search from
		// searchSource alone.  Without it here the url only works for a patron whose session still
		// remembers genealogy - not for one who has since searched the catalog, and not at all for a
		// link that is shared or bookmarked; both of those land on catalog results instead.
		$params[] = 'searchSource=' . urlencode($this->searchSource);
		return $params;
	}

	/**
	 * Assign the previous & next result links shown on genealogy person pages.
	 *
	 * Follows the catalog implementation in SearchObject_Solr::getNextPrevLinks() and the archive one
	 * in SearchObject_Islandora2::getNextPrevLinks().  The link a patron follows out of the search
	 * results carries the id of the saved search plus the position of that person within it, so the
	 * saved search is re-run here and the people on either side are read back out of the result set.
	 * When the person sits at the start or the end of a page, the adjacent page is searched as well
	 * to find the neighbor.
	 *
	 * @access public
	 * @return void
	 */
	public function getNextPrevLinks(){
		global $interface;
		global $timer;

		//Setup next and previous links based on the search results.
		if (empty($_REQUEST['searchId']) || empty($_REQUEST['recordIndex'])
			|| !ctype_digit((string)$_REQUEST['searchId']) || !ctype_digit((string)$_REQUEST['recordIndex'])){
			return;
		}
		require_once ROOT_DIR . '/sys/Search/SearchEntry.php';
		$s     = new SearchEntry();
		$s->id = $_REQUEST['searchId'];
		if (!$s->find(true)){
			return;
		}

		$currentPage = !empty($_REQUEST['page']) && ctype_digit((string)$_REQUEST['page']) ? (int)$_REQUEST['page'] : 1;
		$interface->assign('searchId', $_REQUEST['searchId']);
		$interface->assign('page', $currentPage);

		$searchObject = SearchObjectFactory::deminifySerialized($s->search_object);
		if (!($searchObject instanceof SearchObject_Genealogy)){
			// The saved search was made against another index (catalog, archive).  It holds no people to
			// navigate, and its terms do not belong in the genealogy search box either.
			return;
		}
		$searchObject->setPage($currentPage);

		// Render the link back to the results out of the saved search itself rather than leaving it to
		// $_SESSION['lastSearchURL'], which holds only the last search made anywhere in the session,
		// whatever index it was made against: it is empty for a person reached from a shared or
		// bookmarked link, and stale once the patron has searched again in another tab.  The saved
		// search always describes the results this person came from, down to the page.
		$interface->assign('searchResultsUrl', $searchObject->renderSearchUrl());

		// Repopulate the search box from the search this person was reached through, so the patron can
		// amend it rather than retype it.  setUpSearchDisplayOptions() in index.php has already filled
		// these in, but it runs before the controller does and works from loadLastSearch(), which knows
		// only the most recent search of the whole session; and it reads the genealogy type out of
		// $_REQUEST['genealogyType'], which a person url does not carry, so the type select fell back to
		// the default every time.
		//
		// displayQuery() reads searchTerms[0] without checking it is there, and a search can be facets
		// only, so fall back to an empty phrase rather than leave another search sitting in the box.
		$lookfor = empty($searchObject->getSearchTerms()) ? '' : $searchObject->displayQuery();
		$interface->assign('lookfor', $lookfor);
		$interface->assign('searchType', $searchObject->getSearchType());
		$interface->assign('genealogySearchIndex', $searchObject->getSearchIndex());
		$interface->assign('filterList', $searchObject->getFilterList());
		// The source belongs in the search box with the rest of it, and search-results-navigation.tpl
		// appends it to the Prev/Next hrefs so the next person page keeps the genealogy scope.
		$interface->assign('searchSource', $searchObject->getSearchSource());

		//Run the search
		$result = $searchObject->processSearch(true);
		if (PEAR_Singleton::isError($result) || $searchObject->getResultTotal() <= 0){
			return;
		}

		//Check to see if we need to run a search for the next or previous page
		$currentResultIndex  = (int)$_REQUEST['recordIndex'] - 1;
		$recordsPerPage      = $searchObject->getLimit();
		$adjustedResultIndex = $currentResultIndex - ($recordsPerPage * ($currentPage - 1));

		if (($currentResultIndex) % $recordsPerPage == 0 && $currentResultIndex > 0){
			//Need to run a search for the previous page
			$interface->assign('previousPage', $currentPage - 1);
			$previousSearchObject = clone $searchObject;
			$previousSearchObject->setPage($currentPage - 1);
			$previousSearchObject->processSearch(true);
			$previousResults = $previousSearchObject->getResultRecordSet();
		}elseif (($currentResultIndex + 1) % $recordsPerPage == 0 && ($currentResultIndex + 1) < $searchObject->getResultTotal()){
			//Need to run a search for the next page
			$interface->assign('nextPage', $currentPage + 1);
			$nextSearchObject = clone $searchObject;
			$nextSearchObject->setPage($currentPage + 1);
			$nextSearchObject->processSearch(true);
			$nextResults = $nextSearchObject->getResultRecordSet();
		}

		$recordSet = $searchObject->getResultRecordSet();
		//Record set is 0 based, but we are passed a 1 based index
		if ($currentResultIndex > 0){
			if (isset($previousResults)){
				$previousRecord = $previousResults[count($previousResults) - 1] ?? null;
			}else{
				$previousRecord = $recordSet[$adjustedResultIndex - 1] ?? null;
			}
			if (!empty($previousRecord['id'])){
				//Convert back to 1 based index
				$interface->assign('previousIndex', $currentResultIndex - 1 + 1);
				$interface->assign('previousTitle', $previousRecord['title'] ?? '');
				$interface->assign('previousType', 'Person');
				$interface->assign('previousId', $this->getPersonId($previousRecord['id']));
			}
		}
		if ($currentResultIndex + 1 < $searchObject->getResultTotal()){
			if (isset($nextResults)){
				$nextRecord = $nextResults[0] ?? null;
			}else{
				$nextRecord = $recordSet[$adjustedResultIndex + 1] ?? null;
			}
			if (!empty($nextRecord['id'])){
				//Convert back to 1 based index
				$interface->assign('nextIndex', $currentResultIndex + 1 + 1);
				$interface->assign('nextTitle', $nextRecord['title'] ?? '');
				$interface->assign('nextType', 'Person');
				$interface->assign('nextId', $this->getPersonId($nextRecord['id']));
			}
		}
		$timer->logTime('Got next/previous links');
	}

	/**
	 * The person id a /Person/ url is built from, taken off the front of the prefixed Solr document id.
	 *
	 * @access private
	 * @param string $solrId The Solr document id, e.g. person1234
	 * @return string        The person id, e.g. 1234
	 */
	private function getPersonId($solrId){
		return substr($solrId, strlen('person'));
	}
}
