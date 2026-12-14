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

/**
 *
 *
 * @category Pika
 * @author   Chris Froese
 * Date: 12/10/19
 *
 */
namespace Pika\PatronDrivers;

use Location;

class MLN2 extends Sierra {
	public function getSelfRegistrationFields(){
		global $library;

		$libSubDomain = strtolower($library->subdomain);

		$fields   = [];
		$fields[] = [
			'property'     => 'firstname',
			'type'         => 'text',
			'label'        => 'First name',
			'description'  => 'Your first name',
			'maxLength'    => 50,
			'required'     => true,
			'autocomplete' => 'given-name',
		];
		$fields[] = [
			'property'     => 'middlename',
			'type'         => 'text',
			'label'        => 'Middle name',
			'description'  => 'Your middle name or initial',
			'maxLength'    => 30,
			'required'     => false,
			'autocomplete' => 'additional-name',
		];
		$fields[] = [
			'property'     => 'lastname',
			'type'         => 'text',
			'label'        => 'Last name',
			'description'  => 'Your last name (surname)',
			'maxLength'    => 30,
			'required'     => true,
			'autocomplete' => 'family-name',
		];

		if ($libSubDomain == 'clearview'){
			// For Clearview, provide home pickup options to select from

			// get the valid home/pickup locations
			$homeLocations = $this->getSelfRegHomeLocations($library);

			$fields[] = [
				'property'    => 'homelibrarycode',
				'type'        => 'enum',
				'label'       => 'Home Library/Preferred pickup location',
				'description' => 'Your home library and preferred pickup location.',
				'values'      => $homeLocations,
				'required'    => true
			];

		} else {
			// For other libraries, set home library as first location (for the library)
			// as a hidden form field

			// get library code
			$location            = new Location();
			$location->libraryId = $library->libraryId;
			$location->find(true);
			if (!$location){
				return ['success' => false, 'barcode' => ''];
			}
			$homeLibraryCode = $location->code;

			// Preset the self reg user's homelibarycode to the first location for the library
			$fields[] = [
				'property' => 'homelibrarycode',
				'type'     => 'hidden',
				'default'  => $homeLibraryCode
			];
		}

		// if library would like a birthdate
		if (isset($library) && $library->promptForBirthDateInSelfReg){
			$fields[] = [
				'property'     => 'birthdate',
				'type'         => 'date',
				'label'        => 'Date of Birth (MM-DD-YYYY)',
				'description'  => 'Date of birth',
				'maxLength'    => 10,
				'required'     => true,
				'autocomplete' => 'bday',
			];
			if ($libSubDomain == 'broomfield'){
				$fields[] = [
					'property'        => 'guardianName',
					'type'            => 'text',
					'label'           => 'Name(s) of ALL Parent(s)/Legal Guardian(s)',
					'description'     => 'If under 16, please also complete parent/guardian field.',
					'showDescription' => true,
					'required'        => false,
					'autocomplete'    => 'off',
				];
			}
		}
		$fields[] = [
			'property'     => 'address',
			'type'         => 'text',
			'label'        => 'Mailing Address',
			'description'  => 'Mailing Address',
			'maxLength'    => 128,
			'required'     => true,
			'autocomplete' => 'shipping street-address',
		];
		$fields[] = [
			'property'     => 'city',
			'type'         => 'text',
			'label'        => 'City',
			'description'  => 'City',
			'maxLength'    => 48,
			'required'     => true,
			'autocomplete' => 'address-level2',
		];
		$fields[] = [
			'property'     => 'state',
			'type'         => 'text',
			'label'        => 'State',
			'description'  => 'State',
			'maxLength'    => 32,
			'required'     => true,
			'autocomplete' => 'address-level1',
		];
		$fields[] = [
			'property'     => 'zip',
			'type'         => 'text',
			'label'        => 'Zip Code',
			'description'  => 'Zip Code',
			'maxLength'    => 32,
			'required'     => true,
			'autocomplete' => 'postal-code',
		];
		$fields[] = [
			'property'      => 'primaryphone',
			//'type'         => 'tel', // Confirmed iPhones don't allow dashes on type telephone (at least IOS 18.7.1) See D-5229
			'type'          => 'text',
			'label'         => 'Phone Number (xxx-xxx-xxxx)',
			'simplePhoneUS' => true, // Enforces the xxx-xxx-xxxx format
			'description'   => 'Phone Number',
			'maxLength'     => 16,
			'required'      => true,
			'autocomplete'  => 'tel-national',
		];
		$fields[] = [
			'property'     => 'email',
			'type'         => 'email',
			'label'        => 'E-Mail',
			'description'  => 'E-Mail',
			'maxLength'    => 128,
			'required'     => in_array($libSubDomain, ['boulder', 'longmont']), // Required for boulder and longmont
			'autocomplete' => 'email',
		];

		if ($libSubDomain == 'broomfield'){
//			$fields[] = [
//				'property'     => 'notices',
//				'type'         => 'enum',
//				'label'        => 'Notification Preference',
//				'values' => [
//					// Default labels for the sierra options
//					//'-' => 'No Preference',
//					'z' => 'E-mail',
//					't' => 'Text',
//					'p' => 'Phone',
//					//'a' => 'Mail',
//				]
//			];
//			$fields[] = [
//				'property'     => 'langPref',
//				'type'         => 'enum',
//				'label'        => 'Notification Language Preference',
//				'values' => [
//					'eng' => 'English',
//					'spi' => 'Spanish',
//				]
//			];
			$fields[] = [
				'property'     => 'textInSpanish',
				'type'         => 'checkbox',
				'label'        => 'Use Spanish for text message notices?',
				'boldTheLabel' => true,

			];

		}
		// Username and PIN
		// allow usernames?
		if ($this->hasUsernameField()){
			$fields[] = [
				'property'     => 'username',
				'type'         => 'text',
				'label'        => 'Username',
				'description'  => 'Set an optional username.',
				'maxLength'    => 20,
				'required'     => false,
				'autocomplete' => 'username',
			];
		}
		// if library uses pins
		if ($this->accountProfile->usingPins()){
			$PIN = translate('PIN');
			$fields[]  = [
				'property'        => 'pin',
				'type'            => 'pin',
				'label'           => $PIN,
				//'description'     => "Please set a $PIN. <br>Your $PIN must be at least 4 characters long. Do not repeat a number or letter more than two times in a row (<kbd>1112</kbd> or <kbd>zeee</kbd> will not work). Do not repeat the same two numbers or letters in a row (<kbd>1212</kbd> or <kbd>bebe</kbd> will not work).",
				//'showDescription' => true,
				'maxLength'       => 10,
				'required'        => true
			];

			$fields[] = [
				'property'                 => 'pinconfirm',
				'type'                     => 'pin',
				'label'                    => 'Confirm ' . $PIN,
				'description'              => "Please confirm your $PIN.",
				'showPasswordRequirements' => true,
				'required'                 => true
			];
		}

		if (!empty($library->selfRegistrationWaiverUrl)){
			$fields[] = [
				'property'    => 'confirmWaiver',
				'type'        => 'waiverBox',
				'waiverUrl'   => $library->selfRegistrationWaiverUrl,
				'label'       => translate('Initial to confirm waiver signature'),
				'description' => translate('Please enter your initials to confirm that you have read and signed our waiver.'),
				'maxLength'   => 20,
				'required'    => true,
			];
		}

		return $fields;
	}

	/**
	 * @param \Library $library
	 * @return array
	 */
/*  Commented out to test new setting

 * 	protected function getSelfRegHomeLocations(\Library $library): array{
		$homeLocations = parent::getSelfRegHomeLocations($library);
		if ($library->subdomain == 'clearview' && !empty($homeLocations)){
			// For Clearview, remove admin and bookmobile
			$homeLocations = array_filter($homeLocations, fn($code) => !in_array($code, ['ca', 'cb',]), ARRAY_FILTER_USE_KEY);
		}
		return $homeLocations;
	}*/

	function selfRegister($extraSelfRegParams = false){
		global $library;
		$libSubDomain       = strtolower($library->subdomain);
		$extraSelfRegParams = [];

		if (!empty($library->selfRegistrationWaiverUrl)){
			if (empty(trim($_POST['confirmWaiver'] ?? ''))){
				// The form marks the field required, but don't rely on client-side validation alone
				return ['success' => false, 'barcode' => '', 'message' => 'Please initial to confirm that you have read and signed the waiver.'];
			}
			// Sierra note (x) field, sent with the registration itself
			$extraSelfRegParams['varFields'][] = ['fieldTag' => 'x', 'content' => 'Self-registration waiver signed ' . date('Y-m-d g:i a')];
		}

		// set boulder home location code
		if ($libSubDomain == 'boulder'){
			$extraSelfRegParams['homeLibraryCode'] = 'bm';
			if (isset($_POST['homelibrarycode'])){
				unset($_POST['homelibrarycode']);
			}
		}

		if (in_array($libSubDomain, ['boulder', 'broomfield'])){
			$this->capitalizeAllSelfRegistrationInputs(/*[Any fields that shouldn't be capitalized]*/);
		} elseif ($libSubDomain != 'longmont') {
			// Capitalize Mailing address
			$_POST['address'] = strtoupper($_POST['address']);
			$_POST['city']    = strtoupper($_POST['city']);
			$_POST['state']   = strtoupper($_POST['state']);
			$_POST['zip']     = strtoupper($_POST['zip']);
		}

		if ($libSubDomain == 'broomfield'){
			// MLN2 uses variable field i = spi for shoutbomb to use spanish
			if (!empty($_REQUEST['textInSpanish'])){
				$extraSelfRegParams['varFields'][] = ['fieldTag' => 'i', 'content'  => 'spi'];
			}

			// Set this field after capitalization above
			if (!empty($_REQUEST['guardianName'])){
				$extraSelfRegParams['varFields'][] = ['fieldTag' => 'g', 'content'  => trim($_POST['guardianName'])];
			}
		}

		$extraSelfRegParams['varFields'][] = ['fieldTag' => 'x', 'content'  => 'Created Online'];
		$extraSelfRegParams['pMessage']    = 'o';

		return parent::selfRegister($extraSelfRegParams);
	}
}
