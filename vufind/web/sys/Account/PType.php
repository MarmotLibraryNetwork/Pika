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

/**
 * Table Definition for P-Type
 */
require_once 'DB/DataObject.php';

class PType extends DB_DataObject {
	public $__table = 'ptype';   // table name
	public $id;
	public $label;        // varchar(60)
	public $pType;        // varchar(45)
	public $isStaffPType; // boolean
	public $maxHolds;     // int(11)
	public $masquerade;   // varchar(45)
	public $allowMultipleCopyHolds; // tinyint(1)

	const MAX_COPIES_PER_HOLD = 30;

	static $masqueradeLevels = [
		'none'     => 'No Masquerade',
		'location' => 'Masquerade as Patrons of home branch',
		'library'  => 'Masquerade as Patrons of home library',
		'any'      => 'Masquerade as any user'
	];

	function keys(){
		return ['id'];
	}

	static function getObjectStructure(){
		$structure = [
			'id'           => ['property' => 'id', 'type' => 'label', 'label' => 'Id', 'description' => 'The unique id of the p-type within the database', 'hideInLists' => false],
			'label'        => ['property' => 'label', 'type' => 'text', 'label' => 'Label', 'description' => 'The label of the p-type.'],
			'pType'        => ['property' => 'pType', 'type' => 'text', 'label' => 'P-Type', 'description' => 'The P-Type for the patron'],
			'maxHolds'     => ['property' => 'maxHolds', 'type' => 'integer', 'label' => 'Max Holds', 'description' => 'The maximum holds that a patron can have.', 'default' => 300],
			'isStaffPType' => ['property' => 'isStaffPType', 'type' => 'checkbox', 'label' => 'Staff P-Type', 'description' => 'This is a P-Type used to designate library staff', 'default' => false],
			'masquerade'   => ['property' => 'masquerade', 'type' => 'enum', 'values' => self::$masqueradeLevels, 'label' => 'Masquerade Level', 'description' => 'The level at which this ptype can masquerade at', 'default' => 'none'],
			'allowMultipleCopyHolds' => ['property' => 'allowMultipleCopyHolds', 'type' => 'checkbox', 'label' => 'Allow multiple copy holds', 'description' => 'Patrons of this P-Type can request more than one copy (up to ' . self::MAX_COPIES_PER_HOLD . ') when placing a hold. Sierra only.', 'default' => false],
		];
		return $structure;
	}

	/**
	 * Adds a header for this object in the edit form pages
	 * @return string|null
	 */
	function label(){
		if (!empty($this->label)){
			return $this->label;
		}
		return null;
	}
}

