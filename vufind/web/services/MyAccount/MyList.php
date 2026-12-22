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

require_once ROOT_DIR . '/sys/LocalEnrichment/FavoriteHandler.php';
require_once ROOT_DIR . '/services/MyAccount/MyAccount.php';

/**
 * This class does not use MyResearch base class (we don't need to connect to
 * the catalog, and we need to bypass the "redirect if not logged in" logic to
 * allow public lists to work properly).
 * @version  $Revision$
 */
class MyAccount_MyList extends MyAccount {
	function __construct(){
		$this->requireLogin = false;
		parent::__construct();
	}

	function launch(){
		global $interface;

		$listId = $_REQUEST['id'];
		if (empty($listId)){
			header('Location: /MyAccount/MyLists');
			exit;
		}

		require_once ROOT_DIR . '/sys/LocalEnrichment/UserList.php';
		require_once ROOT_DIR . '/sys/LocalEnrichment/UserListEntry.php';
		$list       = new UserList();
		$list->id   = $listId;
		$listExists = $list->find(true);
		$params     = [];
		if ($listExists){
			// Ensure user has privileges to view the list
			if (!$list->public){
				if (!UserAccount::isLoggedIn()){
					require_once ROOT_DIR . '/services/MyAccount/Login.php';
					$myAccountAction = new MyAccount_Login();
					$myAccountAction->launch();
					exit();
				}

				if ($list->user_id != UserAccount::getActiveUserId()){
					//Only allow the user to view if they are admin
					if (!UserAccount::userHasRole('opacAdmin')){
						$this->display('invalidList.tpl', 'Invalid List');
						return;
					}
				}
			}

			if (isset($_SESSION['listNotes'])){ // can contain results from bulk add titles action, and is an array of strings
				$interface->assign('notes', $_SESSION['listNotes']);
				unset($_SESSION['listNotes']);
			}

			// Perform an action on the list, but verify that the user has permission to do so.
			// and load the User object for the owner of the list (if necessary):
			$userCanEdit = false;
			if (UserAccount::isLoggedIn()){
				$listUser    = UserAccount::getActiveUserObj();
				$userCanEdit = $listUser->canEditList($list);
			}


			if ($userCanEdit && (isset($_REQUEST['myListActionHead']) || isset($_REQUEST['delete']))){
				if (!empty($_REQUEST['myListActionHead'])){
					$actionToPerform = $_REQUEST['myListActionHead'];
					switch ($actionToPerform){
						case 'makePublic':
							$list->public = 1;
							$list->update();
							break;
						case 'makePrivate':
							$list->public = 0;
							$list->update();
							break;
						case 'saveList':
							$list->title       = $_REQUEST['newTitle'];
							$list->description = strip_tags($_REQUEST['newDescription']);
							if ($list->defaultSort != $_REQUEST['defaultSort'] && $_REQUEST['defaultSort'] == 'custom' ){
								// When the sort is user defined, ensure every entry in the list has a weight
								$list->initializeUserDefinedSort($list->defaultSort);
							}
							$list->defaultSort = $_REQUEST['defaultSort'];
							$list->update();
							break;
						case 'deleteList':
							$list->removeAllListEntries();
							$list->delete();
							header('Location: /MyAccount/MyLists');
							die;
						case 'deleteAll':
							$list->removeAllListEntries();
							header("Location: /MyAccount/MyList/$list->id");
							die;
						case 'deleteMarked':
							//get a list of all titles that were selected
							if (isset($_REQUEST['myListActionData'])){
								$itemsToRemove = explode(',', $_REQUEST['myListActionData']);
								require_once ROOT_DIR . '/sys/Islandora2/Functions.php';
								foreach ($itemsToRemove as $id){
									// Archive entries arrive as the id their record driver put in the DOM
									// (islandora2-{nid}, islandora2-term-{vocabulary}-{tid}); convert back
									// to the form user_list_entry stores.
									$id = userListEntryIdFromDomId((string)$id);
									$list->removeListEntry($id);
									$list->update();
								}
							}
							break;
						case 'bulkAddTitles':
							$notes                 = $this->bulkAddTitles($list);
							$_SESSION['listNotes'] = $notes;
							session_commit();
							break;
						case 'exportToExcel':
							self::exportToExcel($list);
							break;
					}
				}elseif (isset($_REQUEST['delete'])){
					require_once ROOT_DIR . '/sys/Islandora2/Functions.php';
					// Archive entries arrive as the id their record driver put in the DOM
					// (islandora2-{nid}, islandora2-term-{vocabulary}-{tid}); convert back to the
					// form user_list_entry stores.
					$recordToDelete = userListEntryIdFromDomId((string)$_REQUEST['delete']);
					$list->removeListEntry($recordToDelete);
					$list->update();
				}
				//Redirect back to avoid having the parameters stay in the URL (keeping both pagesize and current page).

				if (!empty($_REQUEST['pagesize']) && is_numeric($_REQUEST['pagesize'])){
					$params['pagesize'] = $_REQUEST['pagesize'];
				}
				if (!empty($_REQUEST['page']) && is_numeric($_REQUEST['page'])){
					$params['page'] = $_REQUEST['page'];
				}
				if (!empty($_REQUEST['sort']) && in_array($_REQUEST['sort'],array('author','title','dateAdded','recentlyAdded','custom'))){
					$params['sort'] = $_REQUEST['sort'];
				}
				if (!empty($_REQUEST['filter'])){
					$params['filter'] = $_REQUEST['filter'];
				}

				$queryString = empty($params) ? '' : '?' . http_build_query($params);
				header("Location: /MyAccount/MyList/{$list->id}" . $queryString);
				die;
			}elseif ($list->public && !empty($_REQUEST['myListActionHead'])){
				//if list is public the export to excel still needs to function
				$actionToPerform = $_REQUEST['myListActionHead'];
				switch ($actionToPerform){
					case 'exportToExcel':
						$this->exportToExcel($list);
						break;
					default:
						break;
				}
				header("Location: /MyAccount/MyList/{$list->id}");
				die();
			}

			// Send list to template so title/description can be displayed:
			if (!empty($_REQUEST['pagesize']) && is_numeric($_REQUEST['pagesize'])){
				$params['pagesize'] = $_REQUEST['pagesize'];
			}
			if (!empty($_REQUEST['page']) && is_numeric($_REQUEST['page'])){
				$params['page'] = $_REQUEST['page'];
			}
			if (!empty($_REQUEST['sort']) && in_array($_REQUEST['sort'], ['author', 'title', 'dateAdded', 'recentlyAdded', 'custom'])){
				$params['sort'] = $_REQUEST['sort'];
			}
			if (!empty($_REQUEST['filter'])){
				$params['filter'] = $_REQUEST['filter'];
			}
			$interface->assign('favList', $list);
//		$shortTitle = $list->title;
//		$interface->assign('shortPageTitle', $shortTitle);
			//shortPageTitle does get assigned in the class Action method of display()
			$interface->assign('params', $params);

			$interface->assign('listSelected', $list->id);

			// Create a handler for displaying favorites and use it to assign
			// appropriate template variables:
			$interface->assign('allowEdit', $userCanEdit);
			$favList = new FavoriteHandler($list, $userCanEdit);
			$favList->buildListForDisplay();
		}
		$interface->assign('metadataTemplate', 'MyAccount/listMetadata.tpl');
		$interface->assign('listSemanticData', $list);
		$this->display('../MyAccount/list.tpl', $list->title ?? 'My List', 'Search/results-sidebar.tpl');
		// this relative template path is used when an Archive object is in the list;
	}

	/**
	 * @param UserList $list
	 * @return array
	 */
	function bulkAddTitles($list){
		global $interface;
		$numAdded        = 0;
		$notes           = [];
		$maxListItems    = 2000;
		$listFull        = false;
		$listItems       = $list->numValidListItems();
		$titlesToAdd     = $_REQUEST['titlesToAdd'];
		$titleSearches[] = preg_split("/\\r\\n|\\r|\\n/", $titlesToAdd);

		foreach ($titleSearches[0] as $titleSearch){
			$titleSearch = trim($titleSearch);
			if (!empty($titleSearch)){
				$_REQUEST['lookfor'] = $titleSearch;
				$searchObject        = SearchObjectFactory::initSearchObject();
				if (!empty($searchObject)){
					$searchObject->setLimit(1);
					$searchObject->init();
					$searchObject->clearFacets();
					$searchObject->addFilter('recordtype:grouped_work'); // Exclude user lists
					$results = $searchObject->processSearch(false, false);
					if ($results['response'] && $results['response']['numFound'] >= 1){
						$firstDoc = $results['response']['docs'][0];
						$id       = $firstDoc['id']; //Get the id of the document
						$userListEntry                         = new UserListEntry();
						$userListEntry->listId                 = $list->id;
						$userListEntry->groupedWorkPermanentId = $id;
						$existingEntry                         = false;
						if ($userListEntry->find(true)){
							$existingEntry = true;
						}
						// Re-adding a title that is already in the list does not grow it, so only a new entry
						// is checked against the limit.
						if (!$existingEntry && ($listItems + $numAdded) >= $maxListItems){
							$listFull = true;
							break;
						}
						$userListEntry->notes     = '';
						$userListEntry->dateAdded = time();
						if ($existingEntry){
							$userListEntry->update();
						}else{
							$userListEntry->insert();
							$numAdded++;
						}
					}else{
						$notes[] = "Could not find a title matching " . $titleSearch;
					}
				}
			}
		}

		//Update solr
		$list->update();

		if ($numAdded > 0){
			$notes[] = "Added $numAdded titles to the list";
		}elseif ($numAdded === 0){
			$notes[] = 'No titles were added to the list';
		}
		if ($listFull){
			$notes[] = "The list has reached the limit of $maxListItems items. Remaining titles were not added.";
		}

		return $notes;
	}

	/**
	 * Exports list to Excel.
	 *
	 * @param $list : List of Books
	 *
	 * @throws Exception
	 *
	 */
	static public function exportToExcel(UserList $list){

		global $interface;
		require_once ROOT_DIR . '/sys/Islandora2/Functions.php'; // getTaxonomyVocabularyLabel()
		$interface->assign('favList', $list);
		$interface->assign('listSelected', $list->id);
		$userCanEdit = false;
		if (UserAccount::isLoggedIn() && (UserAccount::getActiveUserId() == $list->user_id)){
			$listUser    = UserAccount::getActiveUserObj();
			$userCanEdit = $listUser->canEditList($list);
		}
		$favList   = new FavoriteHandler($list, $userCanEdit);
		$favorites = $favList->getTitles($list->id);


		//PHPEXCEL
		// Create new PHPExcel object
		$objPHPExcel = new \PhpOffice\PhpSpreadsheet\Spreadsheet();

		// Set properties
		$gitBranch = $interface->getTemplateVariable('gitBranch');
		$objPHPExcel->getProperties()->setCreator('Pika ' . $gitBranch)
			->setLastModifiedBy('Pika ' . $gitBranch)
			->setTitle('Office 2007 XLSX Document')
			->setSubject('Office 2007 XLSX Document')
			->setDescription('Office 2007 XLSX, generated using PHP.')
			->setKeywords('office 2007 openxml php')
			->setCategory('List Items');
		// Set Labeled Cell Values
		$entries   = $list->getListTitles();
		$itemEntry = [];

		//create subarray with notes and dateAdded
		foreach ($entries as $entry){
			$itemEntry[$entry->groupedWorkPermanentId] = [
				'notes'     => $entry->notes,
				'dateAdded' => $entry->dateAdded,
				'weight'    => $entry->weight
			];
		}

		//create array including all data
		$itemArray  = [];
		foreach ($favorites as $listItem){
			// Three kinds of document arrive here. An archive object carries its_node_id, a
			// taxonomy term carries its_tid and no node id at all, and a catalog work carries
			// neither. Note every archive document also has a Solr 'id' (the uniqueKey, e.g.
			// entity:node/1234:en), so the archive tests have to come first.
			$isArchiveObject = isset($listItem['its_node_id']);
			$isTaxonomyTerm  = !$isArchiveObject && isset($listItem['its_tid']);
			$isArchive       = $isArchiveObject || $isTaxonomyTerm;
			$isCatalog       = !$isArchive && isset($listItem['id']);

			if ($isArchive){
				// The entry id, not the Solr uniqueKey, so the notes/date lookup below matches
				// what user_list_entry stores.
				$recordID = SearchObject_Islandora2::getEntryIdForDoc($listItem);
			}else{
				$recordID = $listItem['id'] ?? '';
			}

			$title = '';
			if ($isCatalog && !empty($listItem['title_display'])){
				$title = $listItem['title_display'];
			} elseif ($isArchiveObject && !empty($listItem['twm_X3b_en_title_ws_token'][0])){
				$title = $listItem['twm_X3b_en_title_ws_token'][0];
			} elseif ($isTaxonomyTerm && !empty($listItem['tm_X3b_en_name'][0])){
				$title = $listItem['tm_X3b_en_name'][0];
			}
			$author = '';
			if (!empty($listItem['author_display'])){
				$author = $listItem['author_display'];
			}

			//TODO: recordType needed?
//			$recordType = '';
//			if (!empty($listItem['recordtype'])){
//				$recordType = $listItem['recordtype'];
//			} elseif ($isArchive){
//				$recordType = 'archive';
//			}

			$type = '';
			$typeString = 'format_category_' . $GLOBALS['solrScope'];
			if ($isCatalog && isset($listItem[$typeString])){
				$type = $listItem[$typeString][0];
			} elseif ($isArchiveObject && isset($listItem['sm_format'][0])){
				$type = $listItem['sm_format'][0];
			} elseif ($isTaxonomyTerm){
				// A term has no format; its vocabulary is the closest equivalent, and it is the
				// same value the archive search spreadsheet puts in this column.
				$vocabulary = $listItem['ss_vid'] ?? null;
				$type       = getTaxonomyVocabularyLabel(is_array($vocabulary) ? reset($vocabulary) : $vocabulary);
			}


			$favoriteItem = [
				'Title'      => $title,
				'Author'     => $author,
//				'recordType' => $recordType,
				'Type'       => $type,
				'recordID'   => $recordID,
				'Date'       => $itemEntry[$recordID]['dateAdded'],
				'Notes'      => $itemEntry[$recordID]['notes'],
				'Weight'     => $itemEntry[$recordID]['weight']
			];
			array_push($itemArray, $favoriteItem);
		}

		self::SortByValue($itemArray, $favList->getSort());

		$objPHPExcel->setActiveSheetIndex(0)
			->setCellValue('A1', $list->title)
			->setCellValue('B1', $list->description)
			->setCellValue('A3', 'Title')
			->setCellValue('B3', 'Author')
			->setCellValue('C3', 'Notes')
			->setCellValue('D3', 'Material Type')
			->setCellValue('E3', 'Date Added')
			->setCellValue('F3', 'Id');


		$a = 4;
		foreach ($itemArray as $listItem){
			$objPHPExcel->setActiveSheetIndex(0)
				->setCellValue('A' . $a, $listItem['Title'])
				->setCellValue('B' . $a, $listItem['Author'])
				->setCellValue('C' . $a, $listItem['Notes'])
				->setCellValue('D' . $a, $listItem['Type'])
				->setCellValue('E' . $a, date('m/d/Y g:i a', $listItem['Date']))
				->setCellValue('F' . $a, $listItem['recordID']);
			$a++;

		}

		$objPHPExcel->getActiveSheet()->getColumnDimension('A')->setAutoSize(true);
		$objPHPExcel->getActiveSheet()->getColumnDimension('B')->setAutoSize(true);
		$objPHPExcel->getActiveSheet()->getColumnDimension('C')->setAutoSize(true);
		$objPHPExcel->getActiveSheet()->getColumnDimension('D')->setAutoSize(true);
		$objPHPExcel->getActiveSheet()->getColumnDimension('E')->setAutoSize(true);

		$strip     = ["~", "`", "!", "@", "#", "$", "%", "^", "&", "*", "(", ")", "_", "=", "+", "[", "{", "]",
		              "}", "\\", "|", ";", ":", "\"", "'", "&#8216;", "&#8217;", "&#8220;", "&#8221;", "&#8211;", "&#8212;",
		              "â€”", "â€“", ",", "<", ".", ">", "/", "?"];
		$listTitle = trim(str_replace($strip, "", strip_tags($list->title)));
		// Rename sheet
		$objPHPExcel->getActiveSheet()->setTitle(substr($listTitle, 0, 30));


		// Redirect output to a client's web browser (Excel5)
		header('Content-Type: application/vnd.ms-excel');
		header('Content-Disposition: attachment;filename="' . substr($listTitle, 0, 27) . '.xls"');
		header('Cache-Control: max-age=0');

		$objWriter = \PhpOffice\PhpSpreadsheet\IOFactory::createWriter($objPHPExcel, 'Xls');
		$objWriter->save('php://output');

		exit;


	}


	/**
	 * Sorts the array by the provided field.
	 *
	 * @param array $array The Array to sort
	 * @param string $field The field to sort by
	 * @return void
	 */
	static private function SortByValue(array &$array, string $field){
		switch ($field){
			case 'title':
				$key = 'Title';
				break;
			case 'author':
				$key = 'Author';
				break;
			case 'dateAdded':
			case 'recentlyAdded':
				$key = 'Date';
				break;
			case 'custom':
				$key = 'Weight';
				break;
			default:
				return; // Unknown sort: do nothing
		}
		$sorter = [];
		$ret    = [];
		reset($array);
		foreach ($array as $ii => $va){
			// An item with no custom weight sorts as 0 rather than ahead of every weighted item
			$sorter[$ii] = ($field == 'custom' && is_null($va[$key])) ? 0 : $va[$key];
		}
		if ($field == 'recentlyAdded'){
			arsort($sorter);
		}else{
			asort($sorter);
		}
		foreach ($sorter as $ii => $val){
			$ret[$ii] = $array[$ii];
		}
		$array = $ret;
	}
}
