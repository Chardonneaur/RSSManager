<?php

namespace Piwik\Plugins\RSSManager;

use Piwik\Piwik;
use Piwik\Plugins\Annotations\API as AnnotationsAPI;

/**
 * API for RSS Manager plugin. Provides methods to manage RSS feeds and import items as annotations.
 *
 * @method static API getInstance()
 */
class API extends \Piwik\Plugin\API
{
    /**
     * Get all configured RSS feeds.
     *
     * @return array List of feeds
     */
    public function getFeeds(): array
    {
        Piwik::checkUserHasSomeAdminAccess();

        $model = new Model();
        return $model->getAllFeeds();
    }

    /**
     * Get a specific RSS feed by ID.
     *
     * @param int $idFeed Feed ID
     * @return array|null Feed data or null if not found
     */
    public function getFeed(int $idFeed): ?array
    {
        $model = new Model();
        $feed = $model->getFeed($idFeed);

        if ($feed) {
            Piwik::checkUserHasViewAccess($feed['idsite']);
        }

        return $feed;
    }

    /**
     * Add a new RSS feed.
     *
     * @param string $name Feed name
     * @param string $url Feed URL
     * @param int $idSite Associated site ID
     * @param bool $enabled Whether the feed is enabled
     * @param bool $showDescription Whether to show descriptions
     * @param int $maxItems Maximum items to display
     * @return array Array with idFeed of the created feed
     */
    public function addFeed(
        string $name,
        string $url,
        int $idSite,
        bool $enabled = true,
        bool $showDescription = true,
        int $maxItems = 10
    ): array {
        Piwik::checkUserHasAdminAccess($idSite);

        if (empty(trim($name))) {
            throw new \Exception(Piwik::translate('RSSManager_NameRequired'));
        }

        if (empty(trim($url))) {
            throw new \Exception(Piwik::translate('RSSManager_UrlRequired'));
        }

        $model = new Model();
        $idFeed = $model->createFeed([
            'name' => $name,
            'url' => $url,
            'idsite' => $idSite,
            'enabled' => $enabled ? 1 : 0,
            'show_description' => $showDescription ? 1 : 0,
            'max_items' => max(1, min(50, $maxItems)),
            'created_by' => Piwik::getCurrentUserLogin(),
        ]);

        return ['idFeed' => $idFeed];
    }

    /**
     * Update an existing RSS feed.
     *
     * @param int $idFeed Feed ID
     * @param string|null $name Feed name
     * @param string|null $url Feed URL
     * @param int|null $idSite Associated site ID
     * @param bool|null $enabled Whether the feed is enabled
     * @param bool|null $showDescription Whether to show descriptions
     * @param int|null $maxItems Maximum items to display
     * @return array Success status
     */
    public function updateFeed(
        int $idFeed,
        ?string $name = null,
        ?string $url = null,
        ?int $idSite = null,
        ?bool $enabled = null,
        ?bool $showDescription = null,
        ?int $maxItems = null
    ): array {
        $model = new Model();
        $feed = $model->getFeed($idFeed);

        if (!$feed) {
            throw new \Exception('Feed not found');
        }

        Piwik::checkUserHasAdminAccess($feed['idsite']);

        if ($idSite !== null && $idSite !== $feed['idsite']) {
            Piwik::checkUserHasAdminAccess($idSite);
        }

        $values = [];

        if ($name !== null) {
            $values['name'] = $name;
        }
        if ($url !== null) {
            $values['url'] = $url;
        }
        if ($idSite !== null) {
            $values['idsite'] = $idSite;
        }
        if ($enabled !== null) {
            $values['enabled'] = $enabled ? 1 : 0;
        }
        if ($showDescription !== null) {
            $values['show_description'] = $showDescription ? 1 : 0;
        }
        if ($maxItems !== null) {
            $values['max_items'] = max(1, min(50, $maxItems));
        }

        if (!empty($values)) {
            $model->updateFeed($idFeed, $values);
        }

        return ['success' => true];
    }

    /**
     * Delete an RSS feed.
     *
     * @param int $idFeed Feed ID
     * @return array Success status
     */
    public function deleteFeed(int $idFeed): array
    {
        $model = new Model();
        $feed = $model->getFeed($idFeed);

        if (!$feed) {
            throw new \Exception('Feed not found');
        }

        Piwik::checkUserHasAdminAccess($feed['idsite']);

        $model->deleteFeed($idFeed);

        return ['success' => true];
    }

    /**
     * Get items from an RSS feed.
     *
     * @param int $idFeed Feed ID
     * @param bool $useCache Whether to use cache
     * @return array Feed items
     */
    public function getFeedItems(int $idFeed, bool $useCache = true): array
    {
        $model = new Model();
        $feed = $model->getFeed($idFeed);

        if (!$feed) {
            throw new \Exception('Feed not found');
        }

        Piwik::checkUserHasViewAccess($feed['idsite']);

        $fetcher = new RssFetcher($feed['url'], $feed['max_items']);
        return $fetcher->fetch($useCache);
    }

    /**
     * Import a single RSS item as an annotation.
     *
     * @param int $idFeed Feed ID
     * @param int $itemIndex Index of the item in the feed
     * @param string $notePrefix Optional prefix for the note
     * @param bool $starred Whether the annotation should be starred
     * @return array Result with idNote
     */
    public function importItemAsAnnotation(
        int $idFeed,
        int $itemIndex,
        string $notePrefix = '',
        bool $starred = false
    ): array {
        $model = new Model();
        $feed = $model->getFeed($idFeed);

        if (!$feed) {
            throw new \Exception('Feed not found');
        }

        Piwik::checkUserHasViewAccess($feed['idsite']);

        $fetcher = new RssFetcher($feed['url'], $feed['max_items']);
        $items = $fetcher->fetch();

        if (!isset($items[$itemIndex])) {
            throw new \Exception('Item not found at index ' . $itemIndex);
        }

        $item = $items[$itemIndex];
        $note = $this->buildAnnotationNote($item, $notePrefix);

        $api = AnnotationsAPI::getInstance();
        $result = $api->add($feed['idsite'], $item['date'], $note, $starred);

        return ['idNote' => $result['idNote'], 'note' => $note];
    }

    /**
     * Import all RSS items as annotations.
     *
     * @param int $idFeed Feed ID
     * @param string $notePrefix Optional prefix for the notes
     * @param bool $starred Whether the annotations should be starred
     * @return array Results with counts and details
     */
    public function importAllItemsAsAnnotations(
        int $idFeed,
        string $notePrefix = '',
        bool $starred = false
    ): array {
        $model = new Model();
        $feed = $model->getFeed($idFeed);

        if (!$feed) {
            throw new \Exception('Feed not found');
        }

        Piwik::checkUserHasViewAccess($feed['idsite']);

        $fetcher = new RssFetcher($feed['url'], $feed['max_items']);
        $items = $fetcher->fetch();

        $api = AnnotationsAPI::getInstance();
        $results = [];
        $successCount = 0;
        $errorCount = 0;

        foreach ($items as $item) {
            try {
                $note = $this->buildAnnotationNote($item, $notePrefix);
                $result = $api->add($feed['idsite'], $item['date'], $note, $starred);
                $results[] = [
                    'title' => $item['title'],
                    'success' => true,
                    'idNote' => $result['idNote'],
                ];
                $successCount++;
            } catch (\Exception $e) {
                $results[] = [
                    'title' => $item['title'],
                    'success' => false,
                    'error' => $e->getMessage(),
                ];
                $errorCount++;
            }
        }

        return [
            'imported' => $successCount,
            'errors' => $errorCount,
            'total' => count($items),
            'results' => $results,
        ];
    }

    /**
     * Refresh the cache for a feed.
     *
     * @param int $idFeed Feed ID
     * @return array Result with new item count
     */
    public function refreshFeedCache(int $idFeed): array
    {
        $model = new Model();
        $feed = $model->getFeed($idFeed);

        if (!$feed) {
            throw new \Exception('Feed not found');
        }

        Piwik::checkUserHasViewAccess($feed['idsite']);

        $fetcher = new RssFetcher($feed['url'], $feed['max_items']);
        $fetcher->clearCache();
        $items = $fetcher->fetch(false);

        return ['itemCount' => count($items)];
    }

    private function buildAnnotationNote(array $item, string $prefix = ''): string
    {
        $note = '';
        if (!empty($prefix)) {
            $note = trim($prefix) . ': ';
        }
        $note .= $item['title'];
        if (!empty($item['link'])) {
            $note .= ' - ' . $item['link'];
        }
        return $note;
    }
}
