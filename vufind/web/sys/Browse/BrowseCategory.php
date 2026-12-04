<?php
/*
 * Pika Discovery Layer
 * Copyright (C) 2023  Marmot Library Network
 *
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

/**
 * A Customizable section of the catalog that can be browsed within
 *
 * @category Pika
 * @author Mark Noble <pika@marmot.org>
 * Date: 1/25/14
 * Time: 10:04 AM
 */
require_once ROOT_DIR . '/sys/Browse/SubBrowseCategories.php';
require_once ROOT_DIR . '/sys/SearchObject/Islandora2.php';

class BrowseCategory extends DB_DataObject{
	public $__table = 'browse_category';
	public $id;
	public $textId;      //A textual id to make it easier to transfer browse categories between systems

	public $userId;      //The user who created the browse category

	public $label;       //A label for the browse category to be shown in the browse category listing
	public $description; //A description of the browse category

	public $searchTerm;
	public $defaultFilter;
	public $sourceListId;
	public $defaultSort;
	public $searchSource; // = 'catalog'; Setting a default value becomes a WHERE clause when looking up an object

	public $numTimesShown;
	public $numTitlesClickedOn;

	public function getSubCategories(){
		if (!isset($this->subBrowseCategories) && $this->id) {
			$this->subBrowseCategories     = [];
			$subCategory                   = new SubBrowseCategories();
			$subCategory->browseCategoryId = $this->id;
			$subCategory->orderBy('weight');
			$subCategory->find();
			while ($subCategory->fetch()) {
				$this->subBrowseCategories[$subCategory->id] = clone($subCategory);
			}
		}
		return $this->subBrowseCategories;
	}

	private $data = [];
	public function __get($name){
		if ($name == 'subBrowseCategories') {
			$this->getSubCategories();
			return $this->subBrowseCategories;
		}else{
			// Keep the "?? null". The object editor's property.tpl reads every structure property from the object,
			// including display-only ones like assignedLibraries and assignedLocations that are never set on it.
			// Without the null fallback each of those reads logs an "Undefined array key" warning; with it, the
			// template falls back to the structure's 'default' value as intended.
			return $this->data[$name] ?? null;
		}
	}

	public function __set($name, $value){
		if ($name == 'subBrowseCategories'){
			$this->subBrowseCategories = $value;
		}else{
			$this->data[$name] = $value;
		}
	}
	/**
	 * Override the fetch functionality to save related objects
	 *
	 * @see DB/DB_DataObject::fetch()
	 */
//	public function fetch(){
//		$return = parent::fetch();
//		if ($return !== FALSE) {
//			// check for any sub-categories
//			$this->getSubCategories();
//		}
//		return $return;
//	}
	/**
	 * Override the update functionality to save related objects
	 *
	 * @see DB/DB_DataObject::update()
	 */
	public function update($dataObject = false){
		$ret = parent::update();
		if ($ret !== false){
			$this->saveSubBrowseCategories();
			//delete any cached results for the browse category
			$this->deleteCachedBrowseCategoryResults();
		}
		return $ret;
	}

	/**
	 * call this method when updating the browse categories views statistics, so that all the other functionality
	 * in update() is avoided (and isn't needed)
	 *
	 * @return int
	 */
	public function update_stats_only(){
		$ret = parent::update();
		return $ret;
	}

	/**
	 * Override the update functionality to save the related objects
	 *
	 * @see DB/DB_DataObject::insert()
	 */
	public function insert(){
		$ret = parent::insert();
		if ($ret !== FALSE ){
			$this->saveSubBrowseCategories();
		}
		return $ret;
	}

	public function deleteCachedBrowseCategoryResults(){
		// key structure
		// $key = 'browse_category_' . $this->textId . '_' . $solrScope . '_' . $browseMode;

		$libraries         = new Library();
		$librarySubDomains = $libraries->fetchAll('subdomain');
		$locations         = new Location();
		$locationCodes     = $locations->fetchAll('code');
		$solrScopes        = array_merge($librarySubDomains, $locationCodes);

		if (!empty($solrScopes)) { // don't bother if we didn't get any solr scopes
			// Valid Browse Modes (taken from class Browse_AJAX)
			$browseModes = ['covers', 'grid'];

			/* @var MemCache $memCache */
			global $memCache;

			$keyFormat = 'browse_category_' . $this->textId; // delete all stored items with beginning with this key format.
			foreach ($solrScopes as $solrScope) {
				foreach ($browseModes as $browseMode) {
					$key = $keyFormat . '_' . $solrScope . '_' . $browseMode;
					if ($memCache->get($key)) { // check if this key is in fact storing a value
//					$success[$key] =
						$memCache->delete($key);
					}
				}
			}
		}
	}

	public function saveSubBrowseCategories(){
		if (isset ($this->subBrowseCategories) && is_array($this->subBrowseCategories)) {
			/** @var BrowseCategory[] $subBrowseCategories */
			/** @var BrowseCategory   $subCategory */
			foreach ($this->subBrowseCategories as $subCategory) {
				if (isset($subCategory->deleteOnSave) && $subCategory->deleteOnSave == true) {
					$subCategory->delete();
				} else {
					if (isset($subCategory->id) && is_numeric($subCategory->id)) {
						$subCategory->update();
					} else {
						$subCategory->browseCategoryId = $this->id;
						$subCategory->insert();
					}
				}
			}
			unset($this->subBrowseCategories);
		}
	}

	static function getObjectStructure(){
		$sourceLists       = [];
		$sortOptions       = [];
		$assignedLibraries = null;
		$assignedLocations = null;

		// Get Structure for Sub-categories
		// Needed on every request, not just the edit page: saving reads each sub-category row through this structure
		$browseSubCategoryStructure = SubBrowseCategories::getObjectStructure();
		unset($browseSubCategoryStructure['weight']);
		unset($browseSubCategoryStructure['browseCategoryId']);

		if (in_array($_REQUEST['objectAction'] ?? '', ['edit', 'addNew'], true)){
			// Loading all lists is taxing and unnecessary for the Browse Category Listing page
			$sourceLists[-1] = 'Generate from search term and filters';
			//TODO: if sourceList is ever added back to listing page, the default above should be included above this if block.

			// Get All User Lists
			require_once ROOT_DIR . '/sys/LocalEnrichment/UserList.php';
			$userLists         = new UserList();
			$userLists->public = 1;
			$userLists->orderBy('title asc');
			$userLists->find();
			while ($userLists->fetch()){
				$numItems = $userLists->numValidListItems();
				//TODO: this counting logic could be a source of slowness on the edit page as well
				//TODO: sourceList is likely best populated through an AJAX method now.
				if ($numItems > 0){
					$sourceLists[$userLists->id] = "($userLists->id) $userLists->title - $numItems entries";
				}
			}

			global $configArray;
			if (!empty($configArray['Islandora2']['enabled'])){
				// Build combined sort options from both catalog and archive search objects,
				// so admins can choose an appropriate sort regardless of searchSource.
				/** @var SearchObject_Solr|SearchObject_Base $catalogSearchObject */
				$catalogSearchObject = SearchObjectFactory::initSearchObject();
				$catalogSortOptions  = $catalogSearchObject->getSortOptions();

				$archiveSearchObject = new SearchObject_Islandora2();
				$archiveSortOptions  = $archiveSearchObject->getSortOptions();

				// Start with relevance (shared by both sources, no prefix needed)
				$sortOptions = [];
				if (isset($catalogSortOptions['relevance'])){
					$sortOptions['relevance'] = translate($catalogSortOptions['relevance']);
				}

				// Catalog-specific sorts
				foreach ($catalogSortOptions as $key => $value){
					if ($key !== 'relevance'){
						$sortOptions[$key] = 'Catalog: ' . translate($value);
					}
				}

				// Archive-specific sorts
				foreach ($archiveSortOptions as $key => $value){
					if ($key !== 'relevance'){
						$sortOptions[$key] = 'Archive: ' . translate($value);
					}
				}
			} else {
				/** @var SearchObject_Solr|SearchObject_Base $searchObject */
				$searchObject = SearchObjectFactory::initSearchObject();
				$sortOptions  = $searchObject->getSortOptions();
				foreach ($sortOptions as $key => &$value){
					$value = translate($value);
				}
			}

			// Assigned libraries and locations are only looked up when editing a single category,
			// so that the category listing page does not run these queries.
			[$assignedLibraries, $assignedLocations] = self::getAssignedLibrariesAndLocationsForEditPage();
		}

		$structure = [
			'id'          => ['property' => 'id',          'type' => 'label', 'label' => 'Id', 'description' => 'The unique id of this association'],
			'label'       => ['property' => 'label',       'type' => 'text',  'label' => 'Label', 'description' => 'The label to show to the user', 'maxLength' => 50, 'required' => true],
			'textId'      => ['property' => 'textId',      'type' => 'text',  'label' => 'textId', 'description' => 'A textual id to identify the category',
			                    'serverValidation' => 'validateTextId', 'maxLength' => 50, 'required' => true],
			'userId'      => ['property' => 'userId',      'type' => 'label', 'label' => 'userId', 'description' => 'The User Id who created this category', 'default' => UserAccount::getActiveUserId()],
			'assignedLibraries' => ['property' => 'assignedLibraries', 'type' => 'label', 'label' => 'Assigned Libraries', 'description' => 'Libraries that display this category in their browse category carousel', 'default' => $assignedLibraries, 'hideInLists' => true],
			'assignedLocations' => ['property' => 'assignedLocations', 'type' => 'label', 'label' => 'Assigned Locations', 'description' => 'Locations that display this category in their browse category carousel', 'default' => $assignedLocations, 'hideInLists' => true],
			'description' => ['property' => 'description', 'type' => 'html',  'label' => 'Description', 'description' => 'A description of the category.', 'hideInLists' => true],

			// Define oneToMany interface for choosing and arranging subcategories
			'subBrowseCategories' => [
				'property'      => 'subBrowseCategories',
				'type'          => 'oneToMany',
				'label'         => 'Browse Sub-Categories',
				'description'   => 'Browse Categories that will be displayed as sub-categories of this Browse Category',
				'keyThis'       => 'id',
				'keyOther'      => 'browseCategoryId',
				'subObjectType' => 'SubBrowseCategories',
				'structure'     => $browseSubCategoryStructure,
				'sortable'      => true,
				'storeDb'       => true,
				'allowEdit'     => false,
				'canEdit'       => true,
			],

			'searchTerm'         => ['property' => 'searchTerm', 'type' => 'text', 'label' => 'Search Term', 'description' => 'A default search term to apply to the category', 'default' => '', 'hideInLists' => true, 'maxLength' => 500],
			'defaultFilter'      => ['property' => 'defaultFilter', 'type' => 'textarea', 'label' => 'Search Filter(s)', 'description' => 'Filters to apply to the search by default.', 'hideInLists' => true, 'rows' => 3, 'cols' => 80],
			'defaultSort'        => ['property' => 'defaultSort', 'type' => 'enum', 'label' => 'Search Sort (does not apply to Source Lists) ', 'values' => $sortOptions, 'description' => 'The sort to apply to the search results', 'default' => 'relevance', 'hideInLists' => true],
			'searchSource'       => ['property' => 'searchSource', 'type' => 'enum', 'values' => ['catalog' => 'Catalog', 'islandora2' => 'Archive (Islandora 2)'], 'label' => 'Search Source', 'description' => 'The search index this browse category queries.', 'required' => true, 'default' => 'catalog', 'hideInLists' => false],
			'sourceListId'       => ['property' => 'sourceListId', 'type' => 'enum', 'values' => $sourceLists, 'label' => 'Source List', 'description' => 'A public list to display titles from', 'hideInLists' => true],
			// Populating Userlists is taxing on memory for Listing page, so hide sourceListId column instead.
		];

		return $structure;
	}

	/**
	 * Build the read-only Assigned Libraries and Assigned Locations values for the browse category edit page.
	 *
	 * Only runs when editing an existing category; everywhere else (the category listing, saves, adding a new
	 * category) both values are null and no queries are made.
	 *
	 * @return array [assigned libraries, assigned locations] as HTML-escaped display names separated by <br>, or "None"
	 */
	private static function getAssignedLibrariesAndLocationsForEditPage(){
		if (($_REQUEST['objectAction'] ?? null) != 'edit' || !ctype_digit($_REQUEST['id'] ?? '')){
			return [null, null];
		}
		$browseCategory = new BrowseCategory();
		if (!$browseCategory->get($_REQUEST['id'])){
			return [null, null];
		}

		require_once ROOT_DIR . '/sys/Browse/LibraryBrowseCategory.php';
		require_once ROOT_DIR . '/sys/Browse/LocationBrowseCategory.php';

		$libraryAssignment                       = new LibraryBrowseCategory();
		$libraryAssignment->browseCategoryTextId = $browseCategory->textId;
		$libraryIds                              = $libraryAssignment->fetchAll('libraryId');

		$locationAssignment                       = new LocationBrowseCategory();
		$locationAssignment->browseCategoryTextId = $browseCategory->textId;
		$locationIds                              = $locationAssignment->fetchAll('locationId');

		return [
			self::getAssignedDisplayNames('Library', 'libraryId', $libraryIds),
			self::getAssignedDisplayNames('Location', 'locationId', $locationIds),
		];
	}

	/**
	 * @param string $ownerClass  Library or Location
	 * @param string $keyColumn   The owner table's primary key, libraryId or locationId
	 * @param array  $ids         Ids from the browse category assignment table
	 * @return string HTML-escaped display names separated by <br>, or "None"
	 */
	private static function getAssignedDisplayNames($ownerClass, $keyColumn, $ids){
		$ids = array_unique(array_map('intval', $ids));
		if (empty($ids)){
			return 'None';
		}
		/** @var Library|Location $owner */
		$owner = new $ownerClass();
		$owner->whereAdd($keyColumn . ' IN (' . implode(',', $ids) . ')');
		$owner->orderBy('displayName');
		$displayNames = $owner->fetchAll($keyColumn, 'displayName');

		$lines = [];
		foreach ($displayNames as $displayName){
			$lines[] = htmlspecialchars($displayName);
		}
		// An assignment whose library or location has been deleted is still listed, so it can be found and removed
		foreach (array_diff($ids, array_keys($displayNames)) as $missingId){
			$lines[] = "Deleted {$ownerClass} (id {$missingId})";
		}
		return implode('<br>', $lines);
	}

	/**
	 * The Object Editor uses this method to check the text Id of browse categories
	 * @return array
	 */
	function validateTextId(){
		//Setup validation return array
		$validationResults = [
			'validatedOk' => true,
			'errors'      => [],
		];

		if (empty($this->textId)){
			$this->textId = $this->label;
			$location     = Location::getUserHomeLocation();
			if (!empty($location)){
				$this->textId .= '_' . $location->code;
			}else{
				global $library;
				if (!empty($library->getPatronHomeLibrary()->subdomain)){
					$this->textId .= '_' . $library->getPatronHomeLibrary()->subdomain;
				}
			}
		}

		//First convert the text id to all lower case
		$this->textId = strtolower($this->textId);

		//Next convert any non word characters to an underscore
		$this->textId = preg_replace('/\W/', '_', $this->textId);

		//Make sure the length is less than 50 characters
		if (strlen($this->textId) > 50){
			$this->textId = substr($this->textId, 0, 50);
		}

		return $validationResults;
	}

	/**
	 *  Convert the BrowseCategory sort options into equivalent Solr sort values for building a search
	 * @param SearchObject_Solr $searchObject
	 *
	 * @return string
	 */
	public function getSolrSort($searchObject){
		$searchOptions = $searchObject->getSortOptions();
		if (array_key_exists($this->defaultSort, $searchOptions)){
			return $this->defaultSort;
		}
		return 'relevance';
	}

	/**
	 * @param SearchObject_Solr $searchObject
	 *
	 * @return boolean
	 */
	public function updateFromSearch($searchObject) {
		//Search Source
		if ($searchObject instanceof SearchObject_Islandora2) {
			$this->searchSource = 'islandora2';
		} else {
			$this->searchSource = 'catalog';
		}

		//Search terms
		$searchTerms = $searchObject->getSearchTerms();
		if (is_array($searchTerms)){
			if (count($searchTerms) > 1){
				return false;
			}elseif (!empty($searchTerms[0]['group'])){
				if (count($searchTerms[0]['group']) == 1
					&& in_array($searchTerms[0]['group'][0]['field'], $searchObject->getBasicTypes())
				){
					// The simplest form of an advanced search can be converted to a browse category search
					$this->searchTerm = $searchTerms[0]['group'][0]['field'] . ':' . $searchTerms[0]['group'][0]['lookfor'];
				}else{
					// Advanced search is too complex to convert to browse category
					return false;
				}
			}elseif ($searchTerms[0]['index'] == 'Keyword'){
				$this->searchTerm = $searchTerms[0]['lookfor'];
			}else{
				$this->searchTerm = $searchTerms[0]['index'] . ':' . $searchTerms[0]['lookfor'];
			}
		}else{
			$this->searchTerm = $searchTerms;
		}

		// Default Filter
		$filters          = $searchObject->getFilterList();
		$formattedFilters = '';
		foreach ($filters as $filter){
			if (strlen($formattedFilters) > 0){
				$formattedFilters .= "\r\n";
			}
			$formattedFilters .= $filter[0]['field'] . ':' . $filter[0]['value'];
		}
		$this->defaultFilter = $formattedFilters;

		//Default sort
		$this->defaultSort = $searchObject->getSort();
		return true;
	}

	/**
	 * Adds a header for this object in the edit form pages
	 * @return string|null
	 */
	function label(){
		if (!empty($this->textId)){
			return $this->textId;
		}
		return null;
	}

}
