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
 * Every role allowed onto the page sees every library's stats (agreed with the stats manager for D-5482).
 */
class Admin_NewspaperLoginStats extends Admin_Admin {

	function launch(){
		global $interface;

		$currentYear = (int)date('Y');
		$year        = (int)($_REQUEST['year'] ?? $currentYear);
		if ($year < 2000 || $year > $currentYear){
			$year = $currentYear;
		}

		$rows = $this->getStats($year);

		if (isset($_REQUEST['download'])){
			$this->downloadCsv($year, $rows);
		}

		$interface->assign([
			'year'  => $year,
			'years' => $this->getYears($currentYear),
			'rows'  => $rows,
		]);
		$this->display('newspaperLoginStats.tpl', 'Newspaper Login Statistics');
	}

	/**
	 * The stats rows for a year, with the library and newspaper names filled in,
	 * sorted by library, then newspaper, then month.
	 *
	 * @param int $year
	 * @return array
	 */
	private function getStats(int $year): array{
		$rows       = [];
		$libraryIds = [];
		$stat       = new NewspaperLoginStat();
		$stat->year = $year;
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

		$libraries = [];
		if (!empty($libraryIds)){
			$library = new Library();
			$library->whereAddIn('libraryId', array_unique($libraryIds), 'int');
			$library->selectAdd();
			$library->selectAdd('libraryId, displayName, subdomain');
			if ($library->find()){
				while ($library->fetch()){
					$libraries[$library->libraryId] = ['displayName' => $library->displayName, 'subdomain' => $library->subdomain];
				}
			}
		}

		foreach ($rows as &$row){
			// A library that has since been deleted still has its counts shown
			$row['libraryName']      = $libraries[$row['libraryId']]['displayName'] ?? 'Library ' . $row['libraryId'];
			$row['librarySubdomain'] = $libraries[$row['libraryId']]['subdomain'] ?? '';
		}
		unset($row);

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

	private function downloadCsv(int $year, array $rows): void{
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
		header('Content-Disposition: attachment; filename="newspaper_login_stats_' . $year . '.csv"');
		header('Content-Length: ' . strlen($csvContents));
		echo $csvContents;
		exit;
	}

	function getAllowableRoles(){
		return ['opacAdmin', 'libraryAdmin', 'libraryManager'];
	}
}
