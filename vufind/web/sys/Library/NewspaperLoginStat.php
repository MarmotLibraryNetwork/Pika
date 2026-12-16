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

require_once 'DB/DataObject.php';

/**
 * Monthly counts of patron logins through the newspaper subscription pages
 * (MyAccount/NYTimes, MyAccount/WSJ, MyAccount/WP), one row per library, newspaper and month.
 *
 * The counting is driven by NewspaperLogin; see that class for which library each count is attributed to.
 */
class NewspaperLoginStat extends DB_DataObject {
	public $__table = 'newspaper_login_stats';
	public $id;
	public $libraryId;
	public $newspaper;         // The newspaper login action name: NYTimes, WSJ or WP
	public $year;
	public $month;
	public $loginAttempts;     // Every submission of the login form, successful or not
	public $successfulLogins;  // Logins that ended in a redirect to the newspaper
	public $loggedInAccesses;  // Redirects for a patron who was already logged in, so never saw the login form

	const COUNTERS = ['loginAttempts', 'successfulLogins', 'loggedInAccesses'];

	function keys(){
		return ['id'];
	}

	/**
	 * Add one to each of the named counters in the current month's row for a library and newspaper,
	 * creating the row when it is the first count of the month.
	 *
	 * This is a single INSERT ... ON DUPLICATE KEY UPDATE rather than find() then update(), so that
	 * two patrons logging in at the same moment can't both read the same count and lose one of the increments.
	 *
	 * A failure here is logged and otherwise ignored: a statistics problem must never stop a patron
	 * from logging in or from being sent on to the newspaper.
	 *
	 * @param int    $libraryId
	 * @param string $newspaper  The newspaper login action name (a key of NewspaperLogin::NEWSPAPERS)
	 * @param array  $counters   Which of self::COUNTERS to increment
	 */
	static function increment(int $libraryId, string $newspaper, array $counters): void{
		$counters = array_values(array_intersect($counters, self::COUNTERS));
		if (empty($libraryId) || empty($counters)){
			return;
		}

		$columns = implode(', ', $counters);
		$ones    = implode(', ', array_fill(0, count($counters), 1));
		$updates = implode(', ', array_map(fn($column) => "$column = $column + 1", $counters));

		// The default PEAR error handler displays an error page and ends the request,
		// which would leave the patron stranded mid-login
		disableErrorHandler();
		try {
			$stat      = new NewspaperLoginStat();
			$newspaper = $stat->escape($newspaper);
			$year      = (int)date('Y');
			$month     = (int)date('n');
			$result    = $stat->query("INSERT INTO newspaper_login_stats (libraryId, newspaper, year, month, $columns)"
				. " VALUES ($libraryId, '$newspaper', $year, $month, $ones)"
				. " ON DUPLICATE KEY UPDATE $updates");
			if (PEAR_Singleton::isError($result)){
				self::logError($result->getMessage(), $libraryId, $newspaper);
			}
		} catch (Throwable $e){
			self::logError($e->getMessage(), $libraryId, $newspaper);
		} finally {
			enableErrorHandler();
		}
	}

	private static function logError(string $message, int $libraryId, string $newspaper): void{
		global $pikaLogger;
		$pikaLogger?->withName(__CLASS__)->error("Could not record newspaper login stat for library $libraryId, $newspaper: $message");
	}
}
