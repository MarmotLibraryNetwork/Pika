<?php
/**
 *
 * Class Clearview
 *
 * Methods needed for completing Clearview Library Network actions in the Polaris ILS
 *
 * @category Pika
 * @package  PatronDrivers
 * @author   Chris Froese
 * Date      6-10-2024
 *
 */


namespace Pika\PatronDrivers;

class Clearview extends Polaris
{
    /**
     * Receipt delivery choices offered on Clearview's self-registration form. Overrides the Polaris
     * defaults to drop the phone options; keys are Polaris EReceiptOptionID values.
     *
     * @var array
     */
    public array $ereceipt_options = [
        0 => "None",
        2 => "Email",
        8 => "Text Message",
        100 => "Email and Text Message",
    ];

    /**
     * Notice delivery choices offered to Clearview patrons. Limited to email and text; keys are
     * Polaris DeliveryOptionID values.
     *
     * @var array
     */
    public array $notification_options = [
        2 => "Email",
        8 => "Text Message",
    ];

	/**
	 * Return the self-registration form fields, adding the waiver confirmation when the library has a waiver URL.
	 *
	 * The waiver field is only shown when Library::$selfRegistrationWaiverUrl is set; the URL is passed
	 * through the field definition so DataObjectUtil/waiverBox.tpl can link to it.
	 *
	 * @return array[] Field definitions for DataObjectUtil/objectEditForm.tpl, in display order.
	 */
	public function getSelfRegistrationFields(): array{
		/** @var \Library $library */
		global $library;
		$fields = parent::getSelfRegistrationFields();
		if(!empty($library->selfRegistrationWaiverUrl)){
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
	 * Self register the patron, then record the waiver confirmation as a non-blocking note.
	 *
	 * Polaris' PatronRegistrationCreate has no notes element, so the note is written with a
	 * second (protected) call once the patron exists and has a barcode. When the library has a
	 * waiver URL, the registration is refused if the confirmWaiver initials are missing; a failure
	 * to write the note is only logged, since the account has already been created.
	 *
	 * @param array $extra_params Additional PatronRegistrationCreate fields, merged over the form values.
	 * @return array{success: bool, barcode: string, message?: string} Registration result for MyAccount/selfReg.tpl.
	 */
	public function selfRegister(array $extra_params = []): array{
		/** @var \Library $library */
		global $library;
		$waiverRequired = !empty($library->selfRegistrationWaiverUrl);
		$initials       = substr(strip_tags(trim($_POST['confirmWaiver'] ?? '')), 0, 20);

		if ($waiverRequired && empty($initials)){
			// The form marks the field required, but don't rely on client-side validation alone
			return ['success' => false, 'barcode' => '', 'message' => 'Please initial to confirm that you have read and signed the waiver.'];
		}

		$result = parent::selfRegister($extra_params);

		if ($waiverRequired && $result['success'] && !empty($result['barcode'])){
			$note = 'Self-registration waiver signed ' . date('Y-m-d g:i a');
			if (!$this->addNonBlockingNote($result['barcode'], $note)){
				// The account already exists at this point, so don't fail the registration; flag it for staff follow-up instead
				$this->logger->error('Self-registration waiver note could not be added', ['barcode' => $result['barcode'], 'note' => $note]);
			}
		}
		return $result;
	}

	/**
	 * Append a non-blocking note to a patron record (PAPI UpdatePatronNotesData, protected method).
	 *
	 * A non-blocking note is used so the note never stops the patron from using their account.
	 * Authenticates as the configured Polaris staff user for each call.
	 *
	 * @param string $barcode Barcode of the patron to annotate.
	 * @param string $note    Text appended to any existing non-blocking note.
	 * @return bool True if Polaris accepted the note; false if staff authentication or the request failed.
	 */
	protected function addNonBlockingNote(string $barcode, string $note): bool{
		$staff_auth = $this->authenticateStaff();
		if ($staff_auth === null){
			return false;
		}

		$workstation_id = (int)$this->configArray['Polaris']['workstationId'];
		$protected_url  = str_replace('public', 'protected', $this->ws_url);
		$request_url    = $protected_url . '/' . $staff_auth->AccessToken . '/patron/' . rawurlencode($barcode) . '/notes?wsid=' . $workstation_id;

		$body = [
			'NonBlockingNote'     => $note,
			'NonBlockingNoteMode' => 2, // 0 = replace, 1 = prepend, 2 = append
		];

		// Protected methods are signed with the staff access secret; _doRequest adds the standard headers and error checks
		$hash = $this->_createHash('PUT', $request_url, $staff_auth->AccessSecret);
		$c    = $this->_doRequest($hash, 'PUT', $request_url, $body, ['Content-Type: application/json']);
		return $c !== null;
	}
}
