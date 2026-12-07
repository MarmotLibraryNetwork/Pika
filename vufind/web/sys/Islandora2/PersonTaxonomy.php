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

namespace Islandora2;

require_once ROOT_DIR . '/sys/Islandora2/I2Taxonomy.php';

/**
 * Taxonomy term object for the "person" vocabulary.
 */
class PersonTaxonomy extends I2Taxonomy
{
    protected $default_thumbnail = [
        'url'=>'/interface/themes/responsive/images/people.png',
        'mime'=>'image/png',
        'filename'=>'people.png'];

    /** @inheritDoc */
    public static function supports(array $term): bool
    {
        return ($term['vid'] ?? null) === 'person';
    }

    /** Family name / surname (field_family_name). */
    public function getFamilyName(): ?string
    {
        return $this->termWithoutFieldPrefix['family_name'] ?? null;
    }

    /** Given / first name (field_given_name). */
    public function getGivenName(): ?string
    {
        return $this->termWithoutFieldPrefix['given_name'] ?? null;
    }

    /** Middle name or initial (field_middle_name). */
    public function getMiddleName(): ?string
    {
        return $this->termWithoutFieldPrefix['middle_name'] ?? null;
    }

    /** Maiden / birth name (field_maiden_name). */
    public function getMaidenName(): ?string
    {
        return $this->termWithoutFieldPrefix['maiden_name'] ?? null;
    }

    /** Alternate or variant name(s) (field_alternate_name). May contain multiple values. */
    public function getAlternateName(): ?array
    {
        $altNames = $this->termWithoutFieldPrefix['alternate_name'] ?? null;

        if ($altNames === null)
            return null;

        if (is_string($altNames)) {
            $altNames = [$altNames];
        }

        return $altNames;
    }

    /**
     * Birth year string (field_cat_date_begin).
     */
    public function getBirthYear(): ?string
    {
        return $this->termWithoutFieldPrefix['cat_date_begin'] ?? null;
    }

    /**
     * Death year string (field_cat_date_end).
     */
    public function getDeathYear(): ?string
    {
        return $this->termWithoutFieldPrefix['cat_date_end'] ?? null;
    }

    /** Notes text for this person (field_person_notes). */
    public function getNotes(): ?string
    {
        $notes = $this->termWithoutFieldPrefix['person_notes'] ?? null;
        return (is_string($notes) && $notes !== '') ? $notes : null;
    }

    /** Race / ethnicity descriptor (field_race_ethnicity). */
    public function getRaceEthnicity(): ?string
    {
        return $this->termWithoutFieldPrefix['race_ethnicity'] ?? null;
    }

    /** Military branch of service name (field_military_branch). */
    public function getMilitaryBranch(): ?string
    {
        $raw = $this->termWithoutFieldPrefix['military_branch'] ?? null;
        if (is_array($raw)) {
            return $raw['name'] ?? null;
        }
        return is_string($raw) ? $raw : null;
    }

    /** URL to the Organization page for the military branch, or null when not a corporate_body term. */
    public function getMilitaryBranchUrl(): ?string
    {
        $raw = $this->termWithoutFieldPrefix['military_branch'] ?? null;
        if (!is_array($raw) || empty($raw['tid'])) {
            return null;
        }
        if (($raw['vocabulary'] ?? null) !== 'corporate_body') {
            return null;
        }
        return '/Archive2/Organization/' . urlencode((string)$raw['tid']);
    }

    /** Military conflict or war name (field_military_conflict). */
    public function getMilitaryConflict(): ?string
    {
        $raw = $this->termWithoutFieldPrefix['military_conflict'] ?? null;
        if (is_array($raw)) {
            return $raw['name'] ?? null;
        }
        return is_string($raw) ? $raw : null;
    }

    /** URL to the Event page for the military conflict, or null when not an event vocabulary term. */
    public function getMilitaryConflictUrl(): ?string
    {
        $raw = $this->termWithoutFieldPrefix['military_conflict'] ?? null;
        if (!is_array($raw) || empty($raw['tid'])) {
            return null;
        }
        if (($raw['vocabulary'] ?? null) !== 'event') {
            return null;
        }
        return '/Archive2/Event/' . urlencode((string)$raw['tid']);
    }

    /** Military rank (field_military_rank). */
    public function getMilitaryRank(): ?string
    {
        return $this->termWithoutFieldPrefix['military_rank'] ?? null;
    }

    /** Whether the person was a prisoner of war (field_military_pow === 'yes'). */
    public function getMilitaryIsPow(): bool
    {
        return ($this->termWithoutFieldPrefix['military_pow'] ?? null) === 'yes';
    }

    /** Military service start date (field_military_svc_date_start). */
    public function getMilitarySvcStartDate(): ?string
    {
        return $this->termWithoutFieldPrefix['military_svc_date_start'] ?? null;
    }

    /** Military service end date (field_military_svc_date_end). */
    public function getMilitarySvcEndDate(): ?string
    {
        return $this->termWithoutFieldPrefix['military_svc_date_end'] ?? null;
    }

    /**
     * Return true if any military field is populated.
     */
    public function hasMilitaryData(): bool
    {
        return $this->getMilitaryBranch() !== null
            || $this->getMilitaryConflict() !== null
            || $this->getMilitaryRank() !== null
            || $this->getMilitaryIsPow()
            || $this->getMilitarySvcStartDate() !== null
            || $this->getMilitarySvcEndDate() !== null;
    }

    /** Academic or professional position title (field_academic_position_title). */
    public function getAcademicPositionTitle(): ?string
    {
        return $this->termWithoutFieldPrefix['academic_position_title'] ?? null;
    }

    /** Start date of the academic position (field_academic_pos_start_date). */
    public function getAcademicPositionStartDate(): ?string
    {
        $val = $this->termWithoutFieldPrefix['academic_pos_start_date'] ?? null;
        return is_string($val) && $val !== '' ? $val : null;
    }

    /** End date of the academic position (field_academic_pos_end_date). */
    public function getAcademicPositionEndDate(): ?string
    {
        $val = $this->termWithoutFieldPrefix['academic_pos_end_date'] ?? null;
        return is_string($val) && $val !== '' ? $val : null;
    }

    /** Degree name (e.g. "B.A.") (field_degree_name). */
    public function getDegreeName(): ?string
    {
        $raw = $this->termWithoutFieldPrefix['degree_name'] ?? null;
        if (is_array($raw)) {
            return $raw['name'] ?? null;
        }
        return is_string($raw) ? $raw : null;
    }

    /** Degree discipline or field of study (field_degree_discipline). */
    public function getDegreeDiscipline(): ?string
    {
        $degree_discipline = null;
        if(is_array($this->termWithoutFieldPrefix['degree_discipline'])) {
            $degree_discipline = implode(', ', $this->termWithoutFieldPrefix['degree_discipline']);
        } elseif (is_string($this->termWithoutFieldPrefix['degree_discipline'])) {
            $degree_discipline = $this->termWithoutFieldPrefix['degree_discipline'];
        }
        return $degree_discipline;
    }

    /** Graduation date string (field_graduation_date). */
    public function getGraduationDate(): ?string
    {
        return $this->termWithoutFieldPrefix['graduation_date'] ?? null;
    }

    /**
     * Return true if any academic field is populated.
     */
    public function hasAcademicData(): bool
    {
        return $this->getAcademicPositionTitle() !== null
            || $this->getAcademicPositionStartDate() !== null
            || $this->getAcademicPositionEndDate() !== null
            || $this->getDegreeName() !== null
            || $this->getDegreeDiscipline() !== null
            || $this->getGraduationDate() !== null;
    }

    /**
     * Return the genealogy link as a ['uri' => ..., 'title' => ...] array, or null when absent.
     *
     * Uses the title as the display text and uri as the href.
     * Falls back to the uri as the title when the title is empty.
     */
    public function getGenealogyLink(): ?array
    {
        $raw = $this->termWithoutFieldPrefix['genealogy_link'] ?? null;
        if (!is_array($raw) || empty($raw['uri'])) {
            return null;
        }
        return [
            'uri'   => $raw['uri'],
            'title' => (isset($raw['title']) && $raw['title'] !== '') ? $raw['title'] : $raw['uri'],
        ];
    }

    /**
     * Extract the Genealogy person ID from field_genealogy_link.
     *
     * The field value is expected to be a URL matching the pattern used by
     * the old Islandora 1 marmotGenealogy linked-data type, e.g.:
     *   https://pika.example.org/Person/Home?personId=42
     * or the archive format:
     *   https://pika.example.org/Person/42
     *
     * Returns the integer personId, or null when the field is absent or
     * the URL cannot be parsed.
     *
     * @return int|null
     */
    public function getGenealogyPersonId(): ?int
    {
        $raw = $this->rawTerm['field_genealogy_link'] ?? null;
        if (empty($raw)) {
            return null;
        }
        $url = is_array($raw) ? ($raw['uri'] ?? $raw['url'] ?? '') : (string)$raw;
        // Match /Person/<digits> or personId=<digits>
        if (preg_match('/[\/=](\d+)\/?$/', $url, $m)) {
            return (int)$m[1];
        }
        return null;
    }

    /**
     * Normalize a related taxonomy term reference to a consistent array shape.
     *
     * @param mixed $raw Raw value from $termWithoutFieldPrefix.
     * @return array{tid: int, name: string, url: string, relation: string|null, relation_label: string|null}|null
     */
    private function normalizeRelatedTerm(mixed $raw): ?array
    {
        if (empty($raw)) {
            return null;
        }
        if (is_array($raw) && isset($raw['tid'])) {
            return [
                'tid'           => (int)$raw['tid'],
                'name'          => $raw['name'] ?? '',
                'url'           => $this->buildRelatedTermUrl($raw),
                'relation'      => $raw['relation'] ?? null,
                'relation_label' => $raw['relation_label'] ?? null,
            ];
        }
        return null;
    }

    /**
     * Build the Archive2 URL for a related taxonomy term reference.
     *
     * @param array $term Normalized term reference containing at least 'vocabulary' and 'tid'.
     * @return string Relative URL, or '#' when vocabulary or tid is missing.
     */
    private function buildRelatedTermUrl(array $term): string
    {
        $vocabMap = [
            'person'         => 'Person',
            'corporate_body' => 'CorporateBody',
            'geo_location'   => 'GeographicLocation',
            'event'          => 'Event',
        ];
        $vocab   = strtolower($term['vocabulary'] ?? '');
        $segment = $vocabMap[$vocab] ?? null;
        if (!$segment || empty($term['tid'])) {
            return '#';
        }
        return '/Archive2/' . $segment . '?tid=' . urlencode((string)$term['tid']);
    }
}
