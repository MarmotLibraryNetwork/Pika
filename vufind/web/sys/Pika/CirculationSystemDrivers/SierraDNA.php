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
namespace Pika\CirculationSystemDrivers;

use Pika\Logger;

require_once ROOT_DIR . '/sys/Account/PType.php';
/**
 * SierraDNA.php
 *
 * Utility functions for
 *
 * @category Pika
 * @package  CirculationSystemDrivers
 * @author   Chris Froese
 *
 */
class SierraDNA {

	private $connectionString;
	//private $configArray;
	private $logger;
	/** @var string|null Why the last Sierra DNA operation failed, in words suitable to show an admin */
	private $lastError = null;

	public function __construct() {
		global $configArray;
		$this->logger = new Logger('CirculationSystemDrives/SierraDNA');
		//$this->configArray = $configArray;
		if (isset($configArray['Catalog']['sierra_conn_php'])){
			$this->connectionString = $configArray['Catalog']['sierra_conn_php'];
		} else {
			$this->connectionString = false;
			$this->logger->error("No Sierra DNA connection string set.");
			$this->lastError = 'No Sierra DNA connection string is set in the configuration.';
		}

	}

	public function loadPtypes(){
		if (!$this->connectionString){
			return false;
		}
		$ptypes = $this->fetchPtypes();
		if (!$ptypes){
			return false;
		}
		return $this->syncPtypes($ptypes);
	}

	/**
	 * Bring the ptype table in line with the P-Types reported by Sierra without losing settings managed in Pika.
	 *
	 * Sierra only supplies the P-Type code, label and max holds. Every other column (Staff P-Type, Masquerade Level,
	 * and any added later) is maintained in the Pika admin, so existing rows are updated in
	 * place rather than emptied and reinserted. P-Types new in Sierra are inserted with the column defaults; P-Types
	 * Sierra no longer reports are deleted.
	 *
	 * @param array $sierraPtypes Rows with keys ptype, label, maxholds
	 * @return bool True when every insert, update and delete succeeded
	 */
	protected function syncPtypes(array $sierraPtypes) {
		$errors = [];

		// Existing rows keyed by P-Type code (string keys; code 0 is valid)
		$existing = [];
		$pt       = new \PType();
		if ($pt->find()) {
			while ($pt->fetch()) {
				$existing[(string)$pt->pType] = clone $pt;
			}
		}

		$seen = [];
		foreach ($sierraPtypes as $row) {
			$code = (string)$row['ptype'];
			if (isset($seen[$code])) {
				continue; // The Sierra query can repeat a P-Type; first row wins
			}
			$seen[$code] = true;

			if (isset($existing[$code])) {
				$pt = $existing[$code];
				if ((string)$pt->label !== (string)$row['label'] || (int)$pt->maxHolds !== (int)$row['maxholds']) {
					$oldLabel    = $pt->label;
					$oldMaxHolds = $pt->maxHolds;
					$pt->label    = $row['label'];
					$pt->maxHolds = $row['maxholds'];
					if ($pt->update() === false) {
						$errors[] = $pt->_lastError;
					} else {
						$this->logger->notice("Updated P-Type $code from Sierra: label '$oldLabel' to '{$row['label']}', max holds $oldMaxHolds to {$row['maxholds']}");
					}
				}
			} else {
				$pt           = new \PType();
				$pt->pType    = $row['ptype'];
				$pt->label    = $row['label'];
				$pt->maxHolds = $row['maxholds'];
				if (!$pt->insert()) {
					$errors[] = $pt->_lastError;
				} else {
					$this->logger->notice("Added P-Type $code '{$row['label']}' from Sierra with max holds {$row['maxholds']}");
				}
			}
		}

		// P-Types that no longer exist in Sierra
		foreach ($existing as $code => $pt) {
			if (!isset($seen[$code])) {
				if ($pt->delete()) {
					$this->logger->notice("Removed P-Type $code '{$pt->label}', no longer reported by Sierra");
				} else {
					$errors[] = $pt->_lastError;
				}
			}
		}

		if (!empty($errors)) {
			$this->logger->error('Error(s) saving pType to database.', ['errors' => $errors]);
			return false;
		}
		return true;
	}

//	protected function savePtypes($pTypes) {
//		$e = [];
//		foreach ($pTypes as $pType) {
//			$pt = new \PType();
//			$pt->pType = $pType['ptype'];
//			$pt->label = $pType['label'];
//			$pt->maxHolds = $pType['maxholds'];
//			$r = $pt->insert();
//			if(!$r) {
//				$e[] = $pt->_lastError;
//			}
//		}
//		if(!empty($e)){
//			$this->logger->error('Error(s) saving pType to database.', ['errors'=> $e]);
//		}
//	}

	/**
	 * Fetch sierra login names and stat group numbers from sierra DNA.
	 * Used to populate offline circs for export to be used in Sierra Offline Circulation App
	 * @return array|false Returns false on error.
	 */
	public function fetchSierraLoginsAndStatGroupNumbers(){
		$connection = $this->_connect();
		if (!$connection){
			return false;
		}
		$sql    = "SELECT name AS login, statistic_group_code_num AS statgroup FROM sierra_view.iii_user WHERE statistic_group_code_num IS NOT NULL";
		$result = pg_query($connection, $sql);
		if (!$result){
			$error = pg_result_error($result);
			$this->logger->error('Error querying SierraDNA', ['error' => $error]);
			return false;
		}
		$loginsAndStatGroups = [];
		while ($row = pg_fetch_assoc($result)) {
			$loginsAndStatGroups[$row['login']] = $row['statgroup'];
		}
		pg_close($connection);
		return $loginsAndStatGroups;
	}

	/**
	 * Fetch pTypes and maxHolds from sierra DNA.
	 * @return array|false Returns false on error.
	 */
	protected function fetchPtypes(){
		$sql            = <<<EOT
SELECT pt.value AS pType, 
       pt.name AS label, 
       COALESCE(pb.max_hold_num, 0) AS maxHolds
FROM sierra_view.ptype_property_myuser pt
     LEFT JOIN sierra_view.pblock pb ON pb.ptype_code_num = pt.value
EOT;
		// LEFT JOIN so that P-Types without a pblock entry are still returned. They are given 0 max holds, so the
		// Place Hold popup will tell these patrons they have reached their maximum number of holds; this is intended.

		$con = $this->_connect();
		if(!$con) {
			return false;
		}
		$res = pg_query($con, $sql);
		if(!$res){
			$e = pg_result_error($res);
			$this->logger->error('Error querying SierraDNA', ['error' => $e]);
			return false;
		}
		$ptypes = pg_fetch_all($res);
		pg_close($con);
		return $ptypes;
	}

//	protected function emptyPtypeTable() {
//		if (!$this->connectionString){
//			return false;
//		}
//		$pt = new \PType();
//		$sql = "TRUNCATE ptype";
//		$pt->query($sql);
//	}

//	protected function countPtypes() {
//		// TODO: is there a way to do count(*)
//		$pt = new \PType();
//		return count($pt->fetchAll());
//	}

	/**
	 * @return string|null Why the last operation failed (e.g. missing PostgreSQL module), or null if no reason was recorded
	 */
	public function getLastError() {
		return $this->lastError;
	}

	private function _connect() {
		if($this->connectionString){
			$this->lastError = 'Unable to connect to Sierra DNA. Check the connection string and that the database is reachable.'; // replaced below if a more specific cause is found
			try {
				if($db = \pg_connect($this->connectionString)){
					$this->lastError = null;
					return $db;
				}
			} catch (\Throwable $e) {
				// A missing PHP PostgreSQL extension surfaces as "Call to undefined function pg_connect()"
				if (!function_exists('pg_connect')) {
					$this->lastError = 'The PHP PostgreSQL module is not installed on this server. Install the php-pgsql package for this PHP version and restart the web server.';
					$this->logger->error('Unable to connect to Sierra DNA: the PHP PostgreSQL extension is not installed. Install the php-pgsql package for this PHP version and restart the web server.');
				} else {
					$this->logger->error('Unable to connect to Sierra DNA: ' . $e->getMessage());
				}
			}
		}
		return false;
	}

}