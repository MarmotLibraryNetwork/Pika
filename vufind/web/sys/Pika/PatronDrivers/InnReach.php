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
 * Class InnReach
 *
 * Connection to Sierra DNA to extract INNReach holds and checkouts info.
 *
 * @category Pika
 * @package  PatronDrivers
 * @author   Chris Froese
 * Date      7/30/19
 *
 */

namespace Pika\PatronDrivers;

use Pika\Logger;

class InnReach
{
    private $connectionString;
    private $configArray;
    private $logger;
    private $connectionError = false;

    public function __construct()
    {
        global $configArray;
        $this->configArray = $configArray;
        $this->connectionString = $configArray['Catalog']['sierra_conn_php'];
        $this->logger = new Logger(__CLASS__);
    }

    /**
     * @param  integer $holdId
     * @return array   Array(title=>{title}, author=>{author}
     */
    public function getHoldTitleAuthor($holdId)
    {
        $sql = <<<EOT
SELECT 
  bib_record_property.best_title as title,
  bib_record_property.best_author as author,
  --hold.status, -- this shows sierra hold status not inn-reach status
  bib_record_property.best_title_norm as sort_title
FROM 
  sierra_view.hold, 
  sierra_view.bib_record_item_record_link, 
  sierra_view.bib_record_property
WHERE 
  hold.id = $1
  AND hold.is_ir=true
  AND hold.record_id = bib_record_item_record_link.item_record_id
  AND bib_record_item_record_link.bib_record_id = bib_record_property.bib_record_id
EOT;
        return $this->_fetchFirstRow($sql, array($holdId));

    }

    public function getCheckoutTitleAuthor($checkoutId)
    {
        $sql = <<<EOT
SELECT 
  bib_record_property.best_title as title,
  bib_record_property.best_author as author,
  bib_record_property.best_title_norm as sort_title
FROM 
  sierra_view.checkout, 
  sierra_view.bib_record_item_record_link, 
  sierra_view.bib_record_property
WHERE 
  checkout.id = $1
  AND checkout.item_record_id = bib_record_item_record_link.item_record_id
  AND bib_record_item_record_link.bib_record_id = bib_record_property.bib_record_id
EOT;
        return $this->_fetchFirstRow($sql, array($checkoutId));

    }

    /**
     * Run a query against Sierra DNA and return the first row.
     *
     * @param  string $sql
     * @param  array  $params
     * @return array|false First row, or false if the connection or query fails or there are no rows
     */
    private function _fetchFirstRow($sql, $params)
    {
        $con = $this->_connect();
        if (!$con) {
            $this->connectionError = true;
            $this->logger->error('Unable to connect to Sierra DNA for INN-Reach lookup.');
            return false;
        }
        $res = pg_query_params($con, $sql, $params);
        if (!$res) {
            $this->logger->error('INN-Reach Sierra DNA query failed: ' . pg_last_error($con));
            pg_close($con);
            return false;
        }
        $row = pg_fetch_array($res);
        pg_close($con);
        return $row;
    }

    /**
     * Triggers message on Holds page.
     * 
     * @return bool True if a lookup failed because Sierra DNA could not be reached
     */
    public function hasConnectionError()
    {
        return $this->connectionError;
    }

    private function _connect()
    {
        if (empty($this->connectionString)) {
            return false;
        }
        try {
            // Suppress the connection warning; failure is handled and logged by the caller.
            return @\pg_connect($this->connectionString);
        } catch (\Throwable $e) {
            // A missing PHP PostgreSQL extension surfaces as "Call to undefined function pg_connect()"
            if (!function_exists('pg_connect')) {
                $this->logger->error('INN-Reach cannot query Sierra DNA: the PHP PostgreSQL extension is not installed. Install the php-pgsql package for this PHP version and restart the web server.');
            } else {
                $this->logger->error('INN-Reach Sierra DNA connection error: ' . $e->getMessage());
            }
            return false;
        }
    }

    public function getInnReachCover()
    {
        global $library;
        $coverUrl = '';
        // grab the theme for Inn reach cover
        // start with the base theme and work up to local theme checking for image
        if (!empty($library)) {
            $themeParts = explode(',', $library->themeName);
        } else {
            $themeParts = explode(',', $this->configArray['Site']['theme']);
        }
        $themeParts = array_reverse($themeParts);
        $path = $this->configArray['Site']['local'];
        foreach ($themeParts as $themePart) {
            $themePart = trim($themePart);
            $imagePath = $path . '/interface/themes/' . $themePart . '/images/InnReachCover.png';
            if (file_exists($imagePath)) {
                $coverUrl = '/interface/themes/' . $themePart . '/images/InnReachCover.png';
            }
        }
        return $coverUrl;
    }

}
