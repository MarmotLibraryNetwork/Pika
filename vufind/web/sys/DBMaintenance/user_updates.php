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

use Account\UserMigration;

/**
 * Updates related to user tables
 *
 */

function getUserUpdates(): array{

	// Array Entry Template
//		'[release-number]_[update-order-#-if-needed]_[unique-update-key-name]' => [
//			'release'         => '[release-number/git-branch]',
//			'title'           => 'Title of Update',
//			'description'     => 'Description of what the updates are.',
//			'continueOnError' => false,
//			'sql'             => [
//				'[SQL]',
//				'[nameOfFunctionToRun]'
//			]
//		],

	return [
		'2025.01.0_add_reading_history_action_log' => [
			'release'         => '2025.01.0',
			'title'           => 'Add reading history action log',
			'description'     => 'Add a table to log when reading history is cleared or deleted',
			'continueOnError' => false,
			'sql'             => [
				'CREATE TABLE `user_reading_history_action` (`id` INT(11) NOT NULL AUTO_INCREMENT, `userId` INT(11) NOT NULL, `action` VARCHAR(45) NOT NULL, `date` INT(11) NOT NULL, PRIMARY KEY(`id`), KEY `index2` (`date`))',
				'setReadingHistoryActionStart'
			]
		],
		'2026.01.0_add_user_migration_table' =>[
			'release'         => '2026.01.0',
			'title'           => 'Add User Migration Table',
			'description'   =>'Add a table to link previous user system accounts to mln accounts',
			'continueOnError' => false,
			'sql'             => [
				'CREATE TABLE `user_migration` (`id` INT(11) NOT NULL AUTO_INCREMENT, `mlnId` INT(11) NOT NULL COMMENT "ils id", `userId` INT(11) NOT NULL,  `barcode` VARCHAR(45), `migrationDate` INT(11) NOT NULL, PRIMARY KEY(`id`), KEY (`userId`))'
			]
		],
		'2026.01.0_add_list_migration_table' =>[
			'release'         => '2026.01.0',
			'title'           => 'Add List Migration Table',
			'description'   =>'Add a table to link previous user lists to mln list numbers',
			'continueOnError' => false,
			'sql'             => [
				'CREATE TABLE `list_migration` (`id` INT(11) NOT NULL AUTO_INCREMENT, `listId` INT(11) NOT NULL, `previousListId` INT(11) NOT NULL, `userId` INT(11) NOT NULL, `barcode` VARCHAR(45), `migrationDate` INT(11) NOT NULL, PRIMARY KEY(`id`), KEY (`listId`))'
			]
		],
		'2026.05.1_remove_list_in_list_entries' => [
			'release'         => '2026.05.1',
			'title'           => 'Remove list entries that point to user lists',
			'description'     => 'Before D-5568, a user list could be added to another list through Add Multiple Titles, which stored the list\'s Solr id (list{number}) as a user_list_entry. Those rows are not valid entries and caused an error on display. Deletes every entry whose groupedWorkPermanentId is list followed only by digits.',
			'continueOnError' => false,
			'sql'             => [
				'DELETE FROM user_list_entry WHERE groupedWorkPermanentId REGEXP \'^list[0-9]+$\''
				]
			],
		'2027.01.0_add_ptype_allow_multiple_copy_holds' => [
			'release'         => '2027.01.0',
			'title'           => 'Add Allow Multiple Copy Holds to P-Types',
			'description'     => 'Add a P-Type option that lets patrons request more than one copy when placing a hold (Sierra)',
			'continueOnError' => false,
			'sql'             => [
				'ALTER TABLE `ptype` ADD COLUMN `allowMultipleCopyHolds` TINYINT(1) NOT NULL DEFAULT 0'
			]
		]
	];
}

// Functions definitions that get executed by any of the updates above

function setReadingHistoryActionStart(){
	$variable = new Variable('reading_history_action_log_start');
	return $variable->setWithTimeStampValue();
}