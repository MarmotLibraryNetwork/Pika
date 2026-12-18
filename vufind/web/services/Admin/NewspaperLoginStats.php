<?php
/*
 * Pika Discovery Layer
 * Copyright (C) 2026  Marmot Library Network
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
require_once ROOT_DIR . '/services/MyAccount/NewspaperLogin.php';

/**
 * Monthly newspaper subscription login counts for one year, with a CSV download of the same rows.
 * Every role allowed onto the page can see every library's stats (agreed with the stats manager for D-5482);
 * the library filter only defaults to the user's home library for library admins and managers.
 */
class Admin_NewspaperLoginStats extends Admin_Admin {

	function launch(){
		global $interface;

		$currentYear = (int)date('Y');
		$year        = (int)($_REQUEST['year'] ?? $currentYear);
		if ($year < 2000 || $year > $currentYear){
			$year = $currentYear;
		}

		// 0 means all libraries. An explicit choice, including "All libraries", always wins over the default
		$homeLibrary = UserAccount::getUserHomeLibrary();
		if (isset($_REQUEST['libraryId'])){
			$libraryId = max(0, (int)$_REQUEST['libraryId']);
		} elseif (!UserAccount::userHasRole('opacAdmin') && !empty($homeLibrary)){
			$libraryId = (int)$homeLibrary->libraryId;
		} else {
			$libraryId = 0;
		}

		// An empty string means all newspapers; anything not offered in the filter is treated as all
		$newspapers = $this->getNewspaperOptions();
		$newspaper  = (string)($_REQUEST['newspaper'] ?? '');
		if (!isset($newspapers[$newspaper])){
			$newspaper = '';
		}

		$libraries = $this->getLibraryOptions([empty($homeLibrary) ? 0 : (int)$homeLibrary->libraryId, $libraryId]);
		$rows      = $this->getStats($year, $libraryId, $newspaper);

		if (isset($_REQUEST['download'])){
			$this->downloadCsv($year, $libraryId ? ($libraries[$libraryId]['subdomain'] ?: (string)$libraryId) : '', $newspaper, $rows);
		}

		$interface->assign([
			'year'          => $year,
			'years'         => $this->getYears($currentYear),
			'libraryId'     => $libraryId,
			'libraryName'   => $libraryId ? $libraries[$libraryId]['displayName'] : '',
			'libraries'     => $libraries,
			'newspaper'     => $newspaper,
			'newspaperName' => $newspaper === '' ? '' : $newspapers[$newspaper], // Also the name NewspaperLogin's login pages use, but those never share a request with this page
			'newspapers'    => $newspapers,
			'rows'          => $rows,
			'totals'        => [
				'loginAttempts'    => array_sum(array_column($rows, 'loginAttempts')),
				'successfulLogins' => array_sum(array_column($rows, 'successfulLogins')),
				'loggedInAccesses' => array_sum(array_column($rows, 'loggedInAccesses')),
			],
		]);
		$this->display('newspaperLoginStats.tpl', 'Newspaper Login Statistics');
	}

	/**
	 * The libraries to offer in the library filter: every library with stats in any year, plus the
	 * user's home library and the currently chosen library, so each can be selected even before
	 * it has any counts. Sorted by name.
	 *
	 * @param int[] $alwaysInclude Library ids to include whether or not they have stats; 0 is ignored
	 * @return array libraryId => ['displayName' => ..., 'subdomain' => ...]
	 */
	private function getLibraryOptions(array $alwaysInclude): array{
		$libraryIds = array_filter($alwaysInclude);
		$stat       = new NewspaperLoginStat();
		$stat->selectAdd();
		$stat->selectAdd('DISTINCT libraryId');
		if ($stat->find()){
			while ($stat->fetch()){
				$libraryIds[] = (int)$stat->libraryId;
			}
		}
		$libraries = $this->getLibraryNames($libraryIds);
		uasort($libraries, fn($a, $b) => strcasecmp($a['displayName'], $b['displayName']));
		return $libraries;
	}

	/**
	 * The newspapers to offer in the newspaper filter: every current newspaper login, plus any other
	 * newspaper value that has stats (one since removed from NewspaperLogin::NEWSPAPERS), so its old
	 * counts can still be picked out. Sorted by name.
	 *
	 * @return array newspaper => display name
	 */
	private function getNewspaperOptions(): array{
		$newspapers = NewspaperLogin::NEWSPAPERS;
		$stat       = new NewspaperLoginStat();
		$stat->selectAdd();
		$stat->selectAdd('DISTINCT newspaper');
		if ($stat->find()){
			while ($stat->fetch()){
				$newspapers[$stat->newspaper] ??= $stat->newspaper;
			}
		}
		asort($newspapers, SORT_STRING | SORT_FLAG_CASE);
		return $newspapers;
	}

	/**
	 * Names and subdomains for a set of library ids. A library that has since been deleted still has
	 * counts, so it is given a placeholder name rather than dropped.
	 *
	 * @param int[] $libraryIds
	 * @return array libraryId => ['displayName' => ..., 'subdomain' => ...]
	 */
	private function getLibraryNames(array $libraryIds): array{
		$libraryIds = array_unique($libraryIds);
		$libraries  = [];
		foreach ($libraryIds as $id){
			$libraries[$id] = ['displayName' => 'Library ' . $id, 'subdomain' => ''];
		}
		if (!empty($libraryIds)){
			$library = new Library();
			$library->whereAddIn('libraryId', $libraryIds, 'int');
			$library->selectAdd();
			$library->selectAdd('libraryId, displayName, subdomain');
			if ($library->find()){
				while ($library->fetch()){
					$libraries[$library->libraryId] = ['displayName' => $library->displayName, 'subdomain' => $library->subdomain];
				}
			}
		}
		return $libraries;
	}

	/**
	 * The stats rows for a year, with the library and newspaper names filled in,
	 * sorted by library, then newspaper, then month.
	 *
	 * @param int $year
	 * @param int    $libraryId Limit to this library; 0 for all libraries
	 * @param string $newspaper Limit to this newspaper; empty for all newspapers
	 * @return array
	 */
	private function getStats(int $year, int $libraryId, string $newspaper): array{
		$rows       = [];
		$libraryIds = [];
		$stat       = new NewspaperLoginStat();
		$stat->year = $year;
		if ($libraryId){
			$stat->libraryId = $libraryId;
		}
		if ($newspaper !== ''){
			$stat->newspaper = $newspaper;
		}
		if ($stat->find()){
			while ($stat->fetch()){
				$rows[]       = [
					'libraryId'        => (int)$stat->libraryId,
					'newspaper'        => $stat->newspaper,
					'newspaperName'    => NewspaperLogin::NEWSPAPERS[$stat->newspaper] ?? $stat->newspaper,
					'year'             => (int)$stat->year,
					'month'            => (int)$stat->month,
					'monthName'        => date('F', mktime(0, 0, 0, (int)$stat->month, 1)),
					'loginAttempts'    => (int)$stat->loginAttempts,
					'successfulLogins' => (int)$stat->successfulLogins,
					'loggedInAccesses' => (int)$stat->loggedInAccesses,
				];
				$libraryIds[] = (int)$stat->libraryId;
			}
		}

		$libraries = $this->getLibraryNames($libraryIds);
		foreach ($rows as &$row){
			$row['libraryName']      = $libraries[$row['libraryId']]['displayName'];
			$row['librarySubdomain'] = $libraries[$row['libraryId']]['subdomain'];
		}
		unset($row);

		// Sort stats rows by library name, then newspaper name, then month
		usort($rows, fn($a, $b) => [$a['libraryName'], $a['newspaperName'], $a['month']] <=> [$b['libraryName'], $b['newspaperName'], $b['month']]);
		return $rows;
	}

	/**
	 * The years that have any counts, plus the current year so it can always be chosen, newest first.
	 *
	 * @param int $currentYear
	 * @return int[]
	 */
	private function getYears(int $currentYear): array{
		$years = [$currentYear];
		$stat  = new NewspaperLoginStat();
		$stat->selectAdd();
		$stat->selectAdd('DISTINCT year');
		if ($stat->find()){
			while ($stat->fetch()){
				$years[] = (int)$stat->year;
			}
		}
		$years = array_unique($years);
		rsort($years);
		return $years;
	}

	/**
	 * @param int    $year
	 * @param string $librarySuffix The filtered library's subdomain for the file name; empty for all libraries
	 * @param string $newspaper     The filtered newspaper for the file name; empty for all newspapers
	 * @param array  $rows
	 */
	private function downloadCsv(int $year, string $librarySuffix, string $newspaper, array $rows): void{
		$csvHnd = fopen('php://temp', 'r+');
		// An empty escape keeps this RFC 4180, so quotes are doubled rather than backslash escaped
		fputcsv($csvHnd, ['Year', 'Month', 'Library', 'Library Subdomain', 'Newspaper', 'Login Attempts', 'Successful Logins', 'Already Logged In Accesses'], ',', '"', '', "\r\n");
		foreach ($rows as $row){
			fputcsv($csvHnd, [
				$row['year'],
				$row['month'],
				$row['libraryName'],
				$row['librarySubdomain'],
				$row['newspaperName'],
				$row['loginAttempts'],
				$row['successfulLogins'],
				$row['loggedInAccesses'],
			], ',', '"', '', "\r\n");
		}
		rewind($csvHnd);
		$csvContents = stream_get_contents($csvHnd);
		fclose($csvHnd);

		header('Content-Type: text/csv');
		$fileName = 'newspaper_login_stats_' . $year;
		foreach ([$librarySuffix, $newspaper] as $suffix){
			$suffix = preg_replace('/[^A-Za-z0-9_-]/', '', $suffix);
			if ($suffix !== ''){
				$fileName .= '_' . $suffix;
			}
		}
		$fileName .= '.csv';
		header('Content-Disposition: attachment; filename="' . $fileName . '"');
		header('Content-Length: ' . strlen($csvContents));
		echo $csvContents;
		exit;
	}

	function getAllowableRoles(){
		return ['opacAdmin', 'libraryAdmin', 'libraryManager'];
	}
}
