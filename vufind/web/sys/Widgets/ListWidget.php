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
 * Table Definition for ListWidget
 */
require_once 'DB/DataObject.php';
require_once ROOT_DIR . '/sys/Widgets/ListWidgetList.php';

class ListWidget extends DB_DataObject {
	public $__table = 'list_widgets';    // table name
	public $id;                      //int(25)
	public $name;                    //varchar(255)
	public $description;                    //varchar(255)
	public $showTitleDescriptions;
	public $showTitle;
	public $showAuthor;
	public $onSelectCallback;
	public $additionalCss;
	public $customCss;
	public $listDisplayType;
	public $showMultipleTitles;
	public $style; //'vertical', 'horizontal', 'single', 'single-with-next'
	public $autoRotate;
	public $libraryId;
	public $showRatings;
	public $coverSize; //'small', 'medium'
	public $showViewMoreLink;
	public $viewMoreLinkMode;
	public $showListWidgetTitle; // whether or not the widget title bar is shown
	public $numTitlesToShow;

	// List Widget Styles and their labels
	static public $styles = [
		'horizontal'       => 'Horizontal',
		'vertical'         => 'Vertical',
		'single'           => 'Single Title',
		'single-with-next' => 'Single Title with a Next Button',
		'text-list'        => 'Text Only List'
	];

	// List Widget Display Types and their labels
	static public $displayTypes = [
		'tabs'     => 'Tabbed Display',
		'dropdown' => 'Drop Down List'
	];

	/** @var  ListWidgetList[] */
	private $lists;

	function keys() {
		return ['id'];
	}

	/**
	 * The URL parameter an embedded list widget adds to every request it makes back to the catalog,
	 * so the forward proxy can tell widget traffic from bot traffic. Built here and nowhere else.
	 *
	 * @return string 'listWidgetToken=<value>' ready to append to a query string, or an empty string
	 *                when no token is configured, in which case callers should add nothing.
	 */
	static function proxyTokenParam(){
		global $configArray;
		$token = $configArray['Site']['listWidgetToken'] ?? '';
		return $token === '' ? '' : 'listWidgetToken=' . urlencode($token);
	}

	static function getObjectStructure(){
		//Load Libraries for lookup values
		$libraryList = array();
		$user        = UserAccount::getLoggedInUser();
		if (UserAccount::userHasRole('opacAdmin')){
			$library = new Library();
			$library->orderBy('displayName');
			$library->find();
			$libraryList[-1] = 'All Libraries';
			while ($library->fetch()){
				$libraryList[$library->libraryId] = $library->displayName;
			}
		}elseif (UserAccount::userHasRoleFromList(['libraryAdmin', 'libraryManager', 'locationManager', 'contentEditor'])){
			$homeLibrary                          = Library::getPatronHomeLibrary();
			$libraryList[$homeLibrary->libraryId] = $homeLibrary->displayName;
		}

		$structure = [
			'id'          => [
				'property'    => 'id',
				'type'        => 'hidden',
				'label'       => 'Id',
				'description' => 'The unique id of the list widget file.',
				'primaryKey'  => true,
				'storeDb'     => true,
			],
			'libraryId'   => ['property' => 'libraryId', 'type' => 'enum', 'values' => $libraryList, 'label' => 'Library', 'description' => 'A link to the library which the location belongs to'],
			'name'        => [
				'property'         => 'name',
				'type'             => 'text',
				'label'            => 'Name',
				'description'      => 'The name of the widget.',
				'maxLength'        => 255,
				'size'             => 100,
				'serverValidation' => 'validateName',
				'storeDb'          => true,
			],
			'showListWidgetTitle' => [
				'property'    => 'showListWidgetTitle',
				'type'        => 'checkbox',
				'label'       => 'Show the list widget\'s title bar',
				'description' => 'Whether or not the widget\'s title bar is shown. (Enabling the Show More Link will force the title bar to be shown as well.)',
				'storeDb'     => true,
				'hideInLists' => true,
				'default'     => true,
			],
			'showViewMoreLink'    => [
				'property'    => 'showViewMoreLink',
				'type'        => 'checkbox',
				'label'       => 'Show the View More link on the title bar of the widget.',
				'storeDb'     => true,
				'hideInLists' => true,
				'default'     => false,
			],
			'viewMoreLinkMode'    => [
				'property'    => 'viewMoreLinkMode',
				'type'        => 'enum',
				'values'      => [
					'list'   => 'List',
					'covers' => 'Covers'
				],
				'label'       => 'Display mode for search results link',
				'description' => 'The mode to show full search results in when the View More link is clicked.',
				'storeDb'     => true,
				'hideInLists' => true,
			],
			'description' => [
				'property'    => 'description',
				'type'        => 'textarea',
				'rows'        => 3,
				'cols'        => 80,
				'label'       => 'Description',
				'description' => 'A description for the widget',
				'storeDb'     => true,
				'hideInLists' => true,
			],
			'showTitleDescriptions' => [
				'property'    => 'showTitleDescriptions',
				'type'        => 'checkbox',
				'label'       => 'Should the description pop-up be shown when hovering over titles?',
				'storeDb'     => true,
				'default'     => true,
				'hideInLists' => true,
			],
			'numTitlesToShow' => [
				'property'    => 'numTitlesToShow',
				'type'        => 'integer',
				'label'       => 'The number of titles that should be shown for the widget',
				'storeDb'     => true,
				'default'     => 25,
				'hideInLists' => true,
			],
			'showTitle'       => [
				'property'    => 'showTitle',
				'type'        => 'checkbox',
				'label'       => 'Should the title for the currently selected item be shown?',
				'storeDb'     => true,
				'default'     => true,
				'hideInLists' => true,
			],
			'showAuthor'      => [
				'property'    => 'showAuthor',
				'type'        => 'checkbox',
				'label'       => 'Should the author (catalog items) /format (archive items) for the currently selected item be shown?',
				'storeDb'     => true,
				'default'     => true,
				'hideInLists' => true,
			],
			'showRatings'     => [
				'property'    => 'showRatings',
				'type'        => 'checkbox',
				'label'       => 'Should ratings widgets be shown under each cover?',
				'storeDb'     => true,
				'default'     => false,
				'hideInLists' => true,
			],
//			'showMultipleTitles' => array(
//				'property'    => 'showMultipleTitles',
//				'type'        => 'checkbox',
//				'label'       => 'Should multiple titles by shown in in the widget or should only one title be shown at a time?',
//				'storeDb'     => true,
//				'default'     => true,
//				'hideInLists' => true,
//			),
			'style' => [
				'property'    => 'style',
				'type'        => 'enum',
				'label'       => 'The style to use when displaying the list widget',
				'values'      => self::$styles,
				'storeDb'     => true,
				'default'     => 'horizontal',
				'hideInLists' => true,
			],
			'autoRotate'       => [
				'property'    => 'autoRotate',
				'type'        => 'checkbox',
				'label'       => 'Should the widget automatically rotate between titles?',
				'storeDb'     => true,
				'hideInLists' => true,
			],
			'coverSize'        => [
				'property'    => 'coverSize',
				'type'        => 'enum',
				'label'       => 'The cover size to use when showing a widget',
				'values'      => ['small' => 'Small', 'medium' => 'Medium'],
				'storeDb'     => true,
				'default'     => 'small',
				'hideInLists' => true,
			],
//			'onSelectCallback' => array(
//				'property'    => 'onSelectCallback',
//				'type'        => 'text',
//				'label'       => 'On Select Callback',
//				'description' => 'A javascript callback to invoke when a title is selected to override the default behavior.',
//				'storeDb'     => true,
//				'hideInLists' => true,
//			),
			'customCss' => [
				'property'    => 'customCss',
				'type'        => 'url',
				'label'       => 'Custom CSS File',
				'maxLength'   => 500,
				'size'        => 100,
				'description' => 'The URL to an external css file to be included when rendering as an iFrame.',
				'storeDb'     => true,
				'required'    => false,
				'hideInLists' => true,
			],
			'additionalCss' => [
				'property'    => 'additionalCss',
				'type'        => 'textarea',
				'label'       => 'Additional CSS',
				'rows'        => 7,
				'description' => 'Extra CSS to apply to the widget.',
				'hideInLists' => true,
			],
			'listDisplayType' => [
				'property'    => 'listDisplayType',
				'type'        => 'enum',
				'values'      => self::$displayTypes,
				'label'       => 'Display lists as',
				'description' => 'The method used to show the user the multiple lists associated with the widget.',
				'storeDb'     => true,
				'hideInLists' => true,
			],
			'lists'               => [
				'property'         => 'lists',
				'type'             => 'oneToMany',
				'keyThis'          => 'id',
				'keyOther'         => 'listWidgetId',
				'subObjectType'    => 'ListWidgetList',
				'structure'        => ListWidgetList::getObjectStructure(),
				'label'            => 'Lists',
				'description'      => 'The lists to be displayed within the widget.',
				'sortable'         => true,
				'storeDb'          => true,
				'serverValidation' => 'validateLists',
//				'editLink'         => 'ListWidgetsListsLinks',
				'hideInLists'      => true,
			],
		];
		return $structure;
	}

	function validateName(){
		//Setup validation return array
		$validationResults = [
			'validatedOk' => true,
			'errors'      => [],
		];

		//Check to see if the name is unique
		$widget       = new ListWidget();
		$widget->whereAdd("name = '$this->name'", 'AND');
		if ($this->id){
			$widget->whereAdd('id != ' . $this->id, 'AND');
		}
		$widget->whereAdd("libraryId = $this->libraryId", "AND");
		$widget->find();

		if ($widget->N != 0){
			//The title is not unique
			$validationResults['errors'][] = 'This widget has already been created.  Please select another name.';
		}
		//  Make sure there aren't any errors
		if (count($validationResults['errors']) > 0){
			$validationResults['validatedOk'] = false;
		}
		return $validationResults;
	}

	public function __get($name){
		if ($name == 'lists'){
			if (!isset($this->lists) && !empty($this->id)){
				//Get the list of lists that are being displayed for the widget
				$this->lists                  = [];
				$listWidgetList               = new ListWidgetList();
				$listWidgetList->listWidgetId = $this->id;
				$listWidgetList->orderBy('weight ASC');
				$listWidgetList->find();
				while ($listWidgetList->fetch()){
					$this->lists[$listWidgetList->id] = clone($listWidgetList);
				}
			}
			return $this->lists;
		}
		return null;
	}

	public function __set($name, $value){
		if ($name == 'lists') {
			$this->lists = $value;
		}
	}


	public function getLibraryName(){
		if ($this->libraryId == -1){
			return 'All libraries';
		}else{
			$library            = new Library();
			$library->libraryId = $this->libraryId;
			$library->find(true);
			return $library->displayName;
		}
	}

	/**
	 * Override the update functionality to save the associated lists
	 *
	 * @param bool $dataObject (optional) | DB_DATAOBJECT_WHEREADD_ONLY - used to only update changed items.
	 * @return bool|int rows affected or false on failure
	 * @see DB/DB_DataObject::update()
	 */
	public function update($dataObject = false){
		$ret = parent::update($dataObject);
		if ($ret === FALSE ){
			return $ret;
		}else{
			$this->saveLists();
		}
		return true;
	}

	/**
	 * Override the update functionality to save the associated lists
	 *
	 * @see DB/DB_DataObject::insert()
	 */
	public function insert(){
		$ret = parent::insert();
		if ($ret === false){
			return $ret;
		}else{
			$this->saveLists();
		}
		return true;
	}

	public function saveLists(){
		if (isset ($this->lists)){
			foreach ($this->lists as $list){
				if (isset($list->deleteOnSave) && $list->deleteOnSave == true){
					$list->delete();
				}else{
					if (isset($list->id) && is_numeric($list->id)){
						$list->update();
					}else{
						$list->listWidgetId = $this->id;
						$list->insert();
					}
				}
			}
			// Calling unset also calls __set magic method, and the lists get deleted from the widget-- so, don't call unset
			// XXClear the lists so they are reloaded the next timeXX
			//unset($this->lists);
		}
	}

	public function validateLists(){
		//Set up validation return array
		$validationResults = [
			'validatedOk' => true,
			'errors'      => [],
		];

		$listNames = [];
		require_once ROOT_DIR . '/services/API/ListAPI.php';
		$listAPI    = new ListAPI();
		$allListIds = $listAPI->getAllListIds();

		foreach ($this->lists as $list){
			if (isset($list->deleteOnSave) && $list->deleteOnSave == true){
				//Don't validate
			}else{
				//Check to make sure that all list names are unique
				if (in_array($list->name, $listNames)){
					$validationResults['errors'][] = "This name {$list->name} was used multiple times.  Please make sure that each name is unique.";
				}
				$listNames[] = $list->name;

				//Check to make sure that each list source is valid
				$source = $list->source;
				//The source is valid if it is in the all lists array or if it starts with strands: or review:
				if (preg_match('/^(strands:|review:|search:).*/', $source)){
					//source is valid
				}elseif (in_array($source, $allListIds)){
					//source is valid
				}else{
					//source is not valid
					if (preg_match('/^(list:).*/', $source)){
						$validationResults['errors'][] = "This source {$list->source} is not valid.  Please make sure that the list id exists and is public.";
					}else{
						$validationResults['errors'][] = "This source {$list->source} is not valid.  Please enter a valid list source.";
					}
				}
			}
		}

		//Make sure there are no errors
		if (count($validationResults['errors']) > 0){
			$validationResults['validatedOk'] = false;
		}
		return $validationResults;
	}

	/**
	 * Adds a header for this object in the edit form pages
	 * @return string|null
	 */
	function label(){
		if (!empty($this->name)){
			return $this->name;
		}
		return null;
	}

}
