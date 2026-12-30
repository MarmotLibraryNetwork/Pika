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

require_once ROOT_DIR . '/services/Admin/Admin.php';

class Admin_UserAdmin extends Admin_Admin {

	function launch(){
		global $interface;
		if (isset($_REQUEST['userAction'])){
			if ($_REQUEST['userAction'] == 'resetDisplayName'){
				$barcode = trim($_REQUEST['barcode']);
				if (ctype_alnum($barcode)){
					$patron          = new User();
					$patron->barcode = $barcode;
					if ($patron->find(true)){
						$previousDisplayName = $patron->displayName;
						if ($patron->setUserDisplayName()){
							$interface->assign('success', 'Display Name was reset to '. $patron->displayName);
						} elseif ($patron->displayName == $previousDisplayName){
							$interface->assign('success', 'Display Name already set to '. $patron->displayName);
						} else {
							$interface->assign('error', 'Failed to reset user Display Name.');
						}
					}else{
						$interface->assign('error', 'Did not find a user with that barcode.');
					}
				}else{
					$interface->assign('error', 'Invalid barcode.');
				}
			}elseif ($_REQUEST['userAction'] == 'deleteDuplicate'){
				if (UserAccount::userHasRole('userAdmin')){ // Double check that authorized admin user is requesting the action
					$thisUserId = $_REQUEST['userId'];
					if (ctype_digit($thisUserId) && !empty($thisUserId) && $thisUserId > 0){ // Validate Id number to prevent malicious input
						$patron     = new User();
						$patron->id = $thisUserId;
						if ($patron->find(true) && $patron->N === 1){ // Confirm only one user was found
							global $pikaLogger;
							$logger = $pikaLogger->withName(__CLASS__);
							$logger->warning('FYI: Admin user ' .UserAccount::getUserDisplayName() . " deleting probable duplicate user $patron->id $patron->displayName");

							$patron->whereAdd("id = $thisUserId");
							$patron->limit(1);
							$success = $patron->delete(true);
							$logger->warning("FYI: Probable duplicate user $thisUserId deletion " . ($success ? 'succeeded' : 'failed'));
							if ($success == 1){
								$interface->assign('duplicateSuccess', 'User Account deleted.');
							}else{
								$interface->assign('duplicateError', 'Failed to delete User Account.');
							}
						} else{
							$interface->assign('duplicateError', 'Did not find a user with that id.');
						}
					}else{
						$interface->assign('duplicateError', 'Invalid user Id');
					}
				}
			}elseif ($_REQUEST['userAction'] == 'moveUserData'){
				if (UserAccount::userHasRole('userAdmin')){ // Double check that authorized admin user is requesting the action
					$thisUserId = $_REQUEST['thisUserId'];
					if (ctype_digit($thisUserId) && !empty($thisUserId) && $thisUserId > 0){ // Validate Id number to prevent malicious input
						$patron     = new User();
						$patron->id = $thisUserId;
						if ($patron->find(true) && $patron->N === 1){ // Confirm only one user was found
							$moveToUserId = $_REQUEST['moveToUserId'];

							if (ctype_digit($moveToUserId) && !empty($moveToUserId) && $moveToUserId > 0){
								require_once ROOT_DIR . '/sys/LocalEnrichment/UserList.php';
								require_once ROOT_DIR . '/sys/Account/ReadingHistoryEntry.php';
								require_once ROOT_DIR . '/sys/LocalEnrichment/UserWorkReview.php';
								require_once ROOT_DIR . '/sys/LocalEnrichment/NotInterested.php';
								require_once ROOT_DIR . '/sys/LocalEnrichment/UserTag.php';
								require_once ROOT_DIR . '/sys/Administration/UserRoles.php';
								// Note: We don't move User Links here.
								// I suspect that they would need to be deleted. Handle manually for now.

								$messages = [];
								$errors   = [];

								// Move the remaining data types. Each entry: model class, the user column on its table, and the
								// columns that must not repeat for one user. Reading history keeps every row, including deleted ones.
								$dataTypes = [
									['label' => 'lists',                   'class' => 'UserList',            'userColumn' => 'user_id', 'conflictColumns' => []],
									['label' => 'reading history entries', 'class' => 'ReadingHistoryEntry', 'userColumn' => 'userId',  'conflictColumns' => []],
									['label' => 'ratings and reviews',     'class' => 'UserWorkReview',      'userColumn' => 'userId',  'conflictColumns' => ['groupedWorkPermanentId']],
									['label' => 'Not Interested entries',  'class' => 'NotInterested',       'userColumn' => 'userId',  'conflictColumns' => ['groupedWorkPermanentId']],
									['label' => 'tags',                    'class' => 'UserTag',             'userColumn' => 'userId',  'conflictColumns' => ['tag', 'groupedWorkPermanentId']],
									['label' => 'roles',                   'class' => 'UserRoles',           'userColumn' => 'userId',  'conflictColumns' => ['roleId']],
								];
								foreach ($dataTypes as $dataType){
									$result = $this->moveUserTableRows($dataType['class'], $dataType['userColumn'], $dataType['conflictColumns'], $thisUserId, $moveToUserId);
									if ($result === false){
										$errors[] = "Failed to move {$dataType['label']} to user $moveToUserId.";
									}else{
										$messages[] = "Moved {$result['moved']} {$dataType['label']} to user $moveToUserId.";
										if ($result['remaining'] > 0){
											$errors[] = "{$result['remaining']} {$dataType['label']} already on user $moveToUserId stayed on user $thisUserId.";
										}
									}
								}

								if ($messages){
									$interface->assign('duplicateSuccess', implode('<br>', $messages));
								}
								if ($errors){
									$interface->assign('duplicateError', implode('<br>', $errors));
								}

							}
						}
					}
				}
			}elseif ($_REQUEST['userAction'] == 'showReadingHistoryActions'){
				if (UserAccount::userHasRole('userAdmin')){
					$barcode = trim($_REQUEST['barcode']);
					$interface->assign('readingHistoryBarcode', $barcode);
					if (ctype_alnum($barcode)){
						$patron          = new User();
						$patron->barcode = $barcode;
						if ($patron->find(true)){
							if ($historyActions = $patron->getReadingHistoryActions()){
								$interface->assign('readingHistorySuccess', true);
								$interface->assign('readingHistoryActions', $historyActions);
							}else{
								$interface->assign('readingHistoryError', true);
							}
						}
					}
				}
			}elseif ($_REQUEST['userAction'] != 'showDuplicates'){
				$interface->assign('error', 'Invalid user action.');
			}
			// Show Duplicates, or show remaining entries after Delete Duplicate or Move User Data
			if (in_array($_REQUEST['userAction'], ['showDuplicates', 'deleteDuplicate', 'moveUserData'])){
				if (UserAccount::userHasRole('userAdmin')){ // Double check that authorized admin user is requesting the action
					$barcode = trim($_REQUEST['barcode']);
					if (ctype_alnum($barcode)){
						$patron          = new User();
						$patron->barcode = $barcode;
						$count           = $patron->find();
						if ($count >= 1){
							require_once ROOT_DIR . '/sys/LocalEnrichment/UserList.php';
							require_once ROOT_DIR . '/sys/Account/ReadingHistoryEntry.php';
							require_once ROOT_DIR . '/sys/LocalEnrichment/UserWorkReview.php';
							require_once ROOT_DIR . '/sys/LocalEnrichment/NotInterested.php';
							require_once ROOT_DIR . '/sys/LocalEnrichment/UserTag.php';
							require_once ROOT_DIR . '/sys/Administration/UserRoles.php';
							require_once ROOT_DIR . '/sys/Account/UserLink.php';

							$duplicateUsers   = [];
							$duplicateUserIds = [];
							while ($patron->fetch()){
								// Work on a copy of each row: User caches linked users, the catalog driver, etc. on the object, so
								// calling those on $patron would give every later row the first row's values.
								$duplicateUser = clone $patron;

								// Check for user created and user related data for potential duplicates users
								// that would need to be re-assigned to delete the user.
								$duplicateUser->ilsRecordDates      = $duplicateUser->getIlsRecordDates();
								$duplicateUser->safeToDelete        = false;
								$userList                           = new UserList();
								$userList->user_id                  = $duplicateUser->id;
								$duplicateUser->userListCount       = $userList->count();
								$userReadingHistoryEntries          = new ReadingHistoryEntry();
								$userReadingHistoryEntries->userId  = $duplicateUser->id;
								$duplicateUser->readingHistoryCount = $userReadingHistoryEntries->count();
								$userReviews                        = new UserWorkReview();
								$userReviews->userId                = $duplicateUser->id;
								$duplicateUser->userReviewsCount    = $userReviews->count();
								$userNotInterested                  = new NotInterested();
								$userNotInterested->userId          = $duplicateUser->id;
								$duplicateUser->notInterestedCount  = $userNotInterested->count();
								$userTags                           = new UserTag();
								$userTags->userId                   = $duplicateUser->id;
								$duplicateUser->userTagsCount       = $userTags->count();
								// Count the user_link rows directly. Do not use getLinkedUserObjects() here: it returns nothing when the
								// current library does not allow linked accounts, skips blocked links, and only follows links where this
								// user is the primary account. Any of those would report 0 and could mark a linked account safe to delete.
								$userLink = new UserLink();
								$userLink->whereAdd('primaryAccountId = ' . (int)$duplicateUser->id);
								$userLink->whereAdd('linkedAccountId = ' . (int)$duplicateUser->id, 'OR');
								$duplicateUser->linkedUsersCount    = $userLink->count();
								$role                               = new UserRoles();
								$role->userId                       = $duplicateUser->id;
								$duplicateUser->roleCount           = $role->count();
								$duplicateUser->safeToDelete        = !($duplicateUser->userListCount || $duplicateUser->readingHistoryCount || $duplicateUser->userReviewsCount || $duplicateUser->notInterestedCount || $duplicateUser->userTagsCount || $duplicateUser->linkedUsersCount || $duplicateUser->roleCount) && !$duplicateUser->passwordSet;
								$duplicateUsers[]                   = $duplicateUser;
								$duplicateUserIds[]                 = $duplicateUser->id;
							}
							$interface->assign([
								'duplicateUsers'   => $duplicateUsers,
								'duplicateUserIds' => $duplicateUserIds,
								'duplicateBarcode' => $barcode
							]);
						}elseif ($count == 1){
							$interface->assign('duplicateError', 'Only one user with that barcode.');
						}else{
							$interface->assign('duplicateError', 'Did not find a user with that barcode : ' . $barcode);
						}
					}
				}
			}
		}

		$readingHistoryLogStartDate = new Variable('reading_history_action_log_start');
		$interface->assign('readingHistoryLogStartDate', $readingHistoryLogStartDate->value);

		$this->display('userAdmin.tpl', 'User Admin');
	}

	/**
	 * Re-assign one user's rows in a per-user table to another user.
	 *
	 * When $conflictColumns is given, a row is not moved if the target user already has a row with the same
	 * values in those columns (for example, the same work rated twice). Such rows stay on the source user, so
	 * the move never creates a duplicate, and the source account keeps its data and fails the safeToDelete check.
	 *
	 * @param string   $modelClass       DB_DataObject class mapped to the table
	 * @param string   $userColumn       column holding the user id on that table
	 * @param string[] $conflictColumns  columns that must not repeat for one user; empty to move every row
	 * @param string   $fromUserId       numeric id of the user the rows move from, already validated
	 * @param string   $toUserId         numeric id of the user the rows move to, already validated
	 * @return array|false ['moved' => rows moved, 'remaining' => rows left on the source user], or false on a database error
	 */
	private function moveUserTableRows($modelClass, $userColumn, $conflictColumns, $fromUserId, $toUserId){
		$model = new $modelClass();
		$table = $model->__table;
		if (empty($conflictColumns)){
			$sql = "UPDATE $table SET $userColumn = $toUserId WHERE $userColumn = $fromUserId";
		}else{
			// Self-join: a source row only moves when no target row matches it on every conflict column.
			// <=> is the NULL-safe equal operator, so two NULL values count as a match.
			$on = ["dest.$userColumn = $toUserId"];
			foreach ($conflictColumns as $column){
				$on[] = "dest.$column <=> src.$column";
			}
			$sql = "UPDATE $table AS src LEFT JOIN $table AS dest ON " . implode(' AND ', $on) .
				" SET src.$userColumn = $toUserId WHERE src.$userColumn = $fromUserId AND dest.$userColumn IS NULL";
		}
		$movedResult = $model->query($sql);
		if (PEAR_Singleton::isError($movedResult)){
			return false;
		}

		$remainingModel = new $modelClass();
		$remainingModel->$userColumn = $fromUserId;
		$remaining = $remainingModel->count();
		return ['moved' => (int)$movedResult, 'remaining' => (int)$remaining];
	}

	function getAllowableRoles(){
		return ['userAdmin', 'opacAdmin', 'libraryAdmin', 'libraryManager', 'locationManager'];
	}

}