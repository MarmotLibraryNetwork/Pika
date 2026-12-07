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

namespace Archive2;

require_once ROOT_DIR . '/sys/Islandora2/TaxonomyFactory.php';
require_once ROOT_DIR . '/sys/Islandora2/Request.php';
require_once ROOT_DIR . '/sys/Islandora2/TaxonomyObjectInterface.php';
require_once ROOT_DIR . '/sys/Islandora2/Functions.php';

use Islandora2\TaxonomyFactory;
use Islandora2\TaxonomyObjectInterface;
use Islandora2\Request;
use Pika\Logger;

/**
 * Base controller for all Archive2 taxonomy term display pages.
 *
 * Mirrors the role of ArchiveObject but for taxonomy terms fetched from
 * /pika-json/taxonomy/{tid} rather than /pika-json/node/{nid}.
 */
class TaxonomyObject extends \Action
{
    protected ?TaxonomyObjectInterface $taxonomyObject = null;
    protected int $tid;
    protected Logger $logger;

    public function __construct()
    {
        $this->logger = new Logger(__CLASS__);
        $this->tid    = (int)($_GET['id'] ?? 0);

        if ($this->tid <= 0) {
            $this->logger->warning('Invalid or missing tid in request.', ['tid' => $_GET['id'] ?? null]);
            return;
        }

	    $factory              = new TaxonomyFactory();
	    $this->taxonomyObject = $factory->fromTid($this->tid);

        if ($this->taxonomyObject === null) {
            $this->logger->error('Failed to create taxonomy object for tid.', ['tid' => $this->tid]);
        }
    }

    public function display($mainContentTemplate, $pageTitle = null, $sidebarTemplate = 'Search/home-sidebar.tpl')
    {
        if ($this->taxonomyObject === null) {
            return;
        }

        $pageTitle = $pageTitle ?? $this->taxonomyObject->getTitle() ?? 'Archive Term';

        parent::display($mainContentTemplate, $pageTitle, $sidebarTemplate);
    }

    public function launch()
    {
        global $interface;
        global $configArray;

        if ($this->taxonomyObject === null) {
            $this->logger->error('Attempted to launch Archive2 taxonomy page with null taxonomyObject; archive may be unreachable.', [
                'tid'   => $this->tid,
                'class' => static::class,
            ]);
            parent::display('unavailable.tpl', 'Archive Term Unavailable');
            die();
        }

        // Display hints
        $interface->assign('is_object_display', false);
        $interface->assign('is_taxonomy_display', true);

        // Maps key
        $mapsKey = $configArray['Maps']['apiKey'] ?? '';

        // Expose all term fields (with field_ prefix stripped) to templates.
        $termData = $this->taxonomyObject->getTermWithoutFieldPrefix();
        foreach ($termData as $field => $value) {
            $interface->assign($field, $value);
        }

        // Named variables for templates.
        $interface->assign('tid',                    $this->taxonomyObject->getTid());
        $interface->assign('term_title',             $this->taxonomyObject->getTitle()); // Gets translated to html entities
        $interface->assign('term_description',       $this->taxonomyObject->getDescription());
        $interface->assign('vocabulary_name',        $this->taxonomyObject->getVocabularyName());
        $vocabularyMachineName = $this->taxonomyObject->getVocabularyMachineName();
        $interface->assign('vocabulary_machine_name', $vocabularyMachineName);
        $interface->assign('vocabulary_label', \getTaxonomyVocabularyLabel($vocabularyMachineName));
        // The id the Add to favorites button hands back to Archive2 AJAX. It matches what
        // Islandora2TaxonomyTermDriver::getUniqueID() emits in search results, so both routes
        // into showSaveToListForm() normalize to the same stored tax_{vocabulary}:{tid}.
        $interface->assign('termListEntryDomId', 'islandora2-term-' . ($vocabularyMachineName ?: 'term') . '-' . $this->taxonomyObject->getTid());
        $interface->assign('is_shown_in_search',     $this->taxonomyObject->isShownInSearch());
        //$interface->assign('pika_usage',             $this->taxonomyObject->getPikaUsage());
        $interface->assign('pid',                    $this->taxonomyObject->getPid());
        $interface->assign('thumbnail',              $this->taxonomyObject->getThumbnail());
        $interface->assign('breadcrumbText',         $this->taxonomyObject->getTitle());
        $interface->assign('lastsearch',             $_SESSION['lastArchive2SearchURL'] ?? false);
        \assignArchive2SearchResultsNavigation();
        $interface->assign('archivePage',            true);
        $interface->assign('showExploreMore',        true);
        $interface->assign('maps_key',               $mapsKey);
        // Shared fields
        $interface->assign('geolocation',            $this->taxonomyObject->getGeolocation());
        // Related terms, including reverse links from other terms (Place.php re-assigns related_place).
        $interface->assign('related_place',          $this->taxonomyObject->getRelatedPlace());
        $interface->assign('related_organization',   $this->taxonomyObject->getRelatedOrganization());
        $interface->assign('related_person',         $this->taxonomyObject->getRelatedPerson());
        $interface->assign('related_event',          $this->taxonomyObject->getRelatedEvent());
        $interface->assign('related_reverse_more',   $this->taxonomyObject->getReverseOverflowCounts());
        // subjects
        if($this->taxonomyObject->termWithoutFieldPrefix['vocabulary'] != "person") {
            $interface->assign('subjects',               $this->taxonomyObject->getSubjects());
        }

        // External links — normalize and assign for all taxonomy types
        $externalLinks = $this->taxonomyObject->getExternalLink();
        $links = [];
        if (is_array($externalLinks)) {
            foreach ($externalLinks as $raw) {
                if (!empty($raw['uri'])) {
                    $links[] = [
                        'uri'   => $raw['uri'],
                        'title' => (isset($raw['title']) && $raw['title'] !== '') ? $raw['title'] : $raw['uri'],
                    ];
                }
            }
        }
        $interface->assign('links', $links ?: null);
        $this->loadWikipediaData(is_array($externalLinks) ? $externalLinks : []);

        // Staff view
        $isStaffUser = \UserAccount::userHasRole('archives')
            || \UserAccount::userHasRole('opacAdmin')
            || \UserAccount::userHasRole('libraryAdmin');
        $interface->assign('isStaffUser', $isStaffUser);

        $islandoraBaseUrl = rtrim($configArray['Islandora2']['url'] ?? '', '/');
        $interface->assign('islandora_taxonomy_url',          $islandoraBaseUrl . '/taxonomy/term/' . $this->tid);
        $interface->assign('islandora_taxonomy_pika_json_url', $islandoraBaseUrl . '/pika-json/taxonomy/' . $this->tid);

        $cacheReloadUrl = getTaxonomyAbsoluteUrl($this->taxonomyObject) . '?reload=true';
        $interface->assign('cache_reload_url', $cacheReloadUrl);

    }

    /**
     * Called by typed subclasses (Person, Organization, Place, Event) when the
     * resolved taxonomyObject's type does not match the controller's expected type.
     *
     * Redirects to the correct controller when the term's vocabulary maps to a
     * displayable URL segment (mirrors Term::__construct()); otherwise falls back
     * to the unavailable.tpl error page instead of leaving the response blank.
     */
    protected function handleTaxonomyTypeMismatch(): void
    {
        if ($this->taxonomyObject !== null) {
            $vocab = strtolower($this->taxonomyObject->getVocabularyMachineName() ?? '');
            if (isset(ISLANDORA2_VOCAB_URL_MAP[$vocab])) {
                http_response_code(301);
                header('Location: ' . getTaxonomyAbsoluteUrl($this->taxonomyObject));
                exit();
            }
        }

        $this->logger->error(static::class . ' controller received wrong taxonomy type.', [
            'tid'      => $this->tid,
            'received' => $this->taxonomyObject ? get_class($this->taxonomyObject) : 'null',
        ]);
        http_response_code(404);
        parent::display('unavailable.tpl', 'Archive Term Unavailable');
        die();
    }

    /**
     * Scans external links for a Wikipedia URL and, if found, fetches the article
     * via the Wikipedia API and assigns `wikipediaData` and `wiki_lang` to the template.
     * Mirrors the approach used in ArchiveObject::loadWikipediaData().
     */
    private function loadWikipediaData(array $externalLinks): void {
        global $interface, $configArray;
        foreach ($externalLinks as $link) {
            $uri = $link['uri'] ?? '';
            if (!str_contains($uri, 'wikipedia.org/wiki/')) {
                continue;
            }
            $lang       = preg_match('|https?://([a-z]{2,3})\.wikipedia\.org/wiki/|', $uri, $m) ? $m[1] : 'en';
            $searchTerm = preg_replace('|https?://[a-z]{2,3}\.wikipedia\.org/wiki/|', '', $uri);
            require_once ROOT_DIR . '/sys/ExternalEnrichment/WikipediaParser.php';
            $parser = new \ExternalEnrichment\WikipediaParser($lang);
            $apiUrl = "http://{$lang}.wikipedia.org/w/api.php?action=query&prop=revisions&rvprop=content&format=json&titles=" . urlencode(urldecode($searchTerm));
            $data   = $parser->getWikipediaPage($apiUrl);
            if ($data) {
                $interface->assign('wikipediaData', $data);
                $interface->assign('wiki_lang', substr($configArray['Site']['language'], 0, 2));
            }
            break;
        }
    }

    /**
     * Fetch nodes that reference this taxonomy term and return them as a
     * simple array of display-ready maps.
     *
     * @return array  Each entry has 'nid', 'title', 'url', 'thumbnailUrl'.
     */
    protected function loadRelatedObjects(): array
    {
        $request = new Request();
        $raw     = $request->fetchRelatedNodes($this->tid);

        if (empty($raw)) {
            return [];
        }

        $objects = [];
        foreach ($raw as $node) {
            if (empty($node['nid'])) {
                continue;
            }

            $nid          = (int)$node['nid'];
            $title        = $node['title'] ?? '';
            $displayModel = strtolower($node['display_model'] ?? $node['field_model']['name'] ?? '');
            $urlSegment   = ISLANDORA2_DISPLAY_MODEL_URL_MAP[$displayModel] ?? null;
            $url          = $urlSegment ? '/Archive2/' . $urlSegment . '/' . $nid : '#';
            $thumbnailUrl = $node['thumbnail_url'] ?? null;

            $objects[] = [
                'nid'          => $nid,
                'title'        => $title,
                'url'          => $url,
                'thumbnailUrl' => $thumbnailUrl,
            ];
        }

        return $objects;
    }
}
