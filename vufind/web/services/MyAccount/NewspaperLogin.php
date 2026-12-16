<?php
/*
 * Pika Discovery Layer
 * Copyright (C) 2025  Marmot Library Network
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

require_once ROOT_DIR . '/services/MyAccount/MyAccount.php';

class NewspaperLogin extends MyAccount {

	public String $newpaperName = 'Newspaper'; // Overwrite this value in the extending class
	public String $newpaperUrl; // Set this value in the extending class

	/**
	 * The newspaper login actions, mapped to their display names. The action name is also the
	 * newspaper value stored in the newspaper_login_stats table.
	 * (index.php and MyAccount/login.tpl each repeat this list of actions.)
	 */
	const NEWSPAPERS = [
		'NYTimes' => 'New York Times',
		'WSJ'     => 'Wall Street Journal',
		'WP'      => 'Washington Post',
	];

	/**
	 * The library column holding each newspaper's subscription URL. The subclasses carry the same value
	 * in $newpaperUrl, but recordLoginAttempt() runs before any subclass is instantiated.
	 */
	const URL_COLUMNS = [
		'NYTimes' => 'nytimesUrl',
		'WSJ'     => 'wsjUrl',
		'WP'      => 'wpUrl',
	];

	/** Set once this request's login form submission has been counted, so launch() doesn't count it again */
	private static bool $loginAttemptRecorded = false;

	/**
	 * Count a submission of a newspaper page's login form. Called from index.php straight after
	 * UserAccount::login(), because a failed login never reaches this class: index.php shows the
	 * login page again itself and exits.
	 *
	 * A failure is counted against the library whose site the patron is on, since we don't know who
	 * they are. A success is counted against the patron's home library, because that is the
	 * subscription they are sent to; it only counts as a successful login when the patron is actually
	 * redirected to the newspaper, so a home library without that subscription, or a required PIN
	 * update, adds to the attempts only.
	 *
	 * @param string                $action The newspaper login action (a key of self::NEWSPAPERS)
	 * @param User|PEAR_Error|false $user   The result of UserAccount::login()
	 */
	static function recordLoginAttempt(string $action, $user): void{
		if (!isset(self::URL_COLUMNS[$action])){
			return;
		}
		self::$loginAttemptRecorded = true;
		$column = self::URL_COLUMNS[$action];

		if (empty($user) || PEAR_Singleton::isError($user)){
			/** @var Library $library */
			global $library; // The interface's library
			// Without a subscription URL the page shows No Access rather than a login form,
			// so this isn't really a newspaper login
			if (!empty($library->$column)){
				NewspaperLoginStat::increment($library->libraryId, $action, ['loginAttempts']);
			}
		} else {
			$homeLibrary = $user->getHomeLibrary();
			if (!empty($homeLibrary)){
				$counters = ['loginAttempts'];
				if (!empty($homeLibrary->$column) && !$user->pinUpdateRequired){
					$counters[] = 'successfulLogins';
				}
				NewspaperLoginStat::increment($homeLibrary->libraryId, $action, $counters);
			}
		}
	}

	function launch(){
		// Upon successful login redirect to newspaper subscription
		if (UserAccount::isLoggedIn()){
			/** @var Library $library */
			$library = UserAccount::getUserHomeLibrary();
			$column  = $this->newpaperUrl;
			if (!empty($column) && !empty($library->$column)){
				if (!self::$loginAttemptRecorded){
					// The patron was already logged in, so went straight through without the login form
					$newspaper = array_search($column, self::URL_COLUMNS);
					if ($newspaper !== false){
						NewspaperLoginStat::increment($library->libraryId, $newspaper, ['loggedInAccesses']);
					}
				}
				header('Location: ' . $library->$column);
				exit();
			} else {
				// This is for when the user has used an interface that has a subscription URL
				// (that is different their home library), but the user's home library doesn't have a
				// subscription URL
				$this->display('../NewspaperLogin/noAccess.tpl', 'No Access');
				exit;
			}
		}
	}

	public function __construct(){
		/** @var Library $library */
		global $library; // The interface's library
		$column = $this->newpaperUrl ?? null;
		if (!empty($column) && !empty($library->$column)) {
			global $interface;
			$interface->assign([
				'newspaperName'        => $this->newpaperName,
				'newspaperLibraryName' => $library->displayName,
			]);

			// Need to set the display name for the information blurb on the login page because the traditional
			// $librarySystemName template variable is set to the location display name when the location is known.
			parent::__construct();
		} else {
			$this->display('../NewspaperLogin/noAccess.tpl', 'No Access');
			exit;
		}
	}
}