<?php

namespace Piwik\Plugins\RSSManager;

use Matomo\Cache\Lazy;
use Piwik\Cache;
use Piwik\Http;

class RssFetcher
{
    private string $url;
    private int $maxItems;
    private Lazy $cache;
    private const CACHE_TTL = 3600; // 1 hour

    public function __construct(string $url, int $maxItems = 10)
    {
        $this->url = $url;
        $this->maxItems = $maxItems;
        $this->cache = Cache::getLazyCache();
    }

    public function fetch(bool $useCache = true): array
    {
        $cacheId = 'RSSManager_' . md5($this->url);

        if ($useCache) {
            $cached = $this->cache->fetch($cacheId);
            if ($cached !== false) {
                return array_slice($cached, 0, $this->maxItems);
            }
        }

        $items = $this->fetchAndParse();
        $this->cache->save($cacheId, $items, self::CACHE_TTL);

        return array_slice($items, 0, $this->maxItems);
    }

    public function clearCache(): void
    {
        $cacheId = 'RSSManager_' . md5($this->url);
        $this->cache->delete($cacheId);
    }

    private function fetchAndParse(): array
    {
        $content = Http::fetchRemoteFile($this->url, null, 0, 15);

        $rss = @simplexml_load_string($content);
        if ($rss === false) {
            throw new \Exception('Failed to parse RSS feed XML.');
        }

        $items = [];

        // Handle RSS 2.0 format
        if (!empty($rss->channel->item)) {
            foreach ($rss->channel->item as $item) {
                $items[] = $this->parseItem($item);
            }
        }
        // Handle Atom format
        elseif (!empty($rss->entry)) {
            foreach ($rss->entry as $entry) {
                $items[] = $this->parseAtomEntry($entry);
            }
        }

        return $items;
    }

    private function parseItem(\SimpleXMLElement $item): array
    {
        $pubDate = (string)$item->pubDate;
        $date = $pubDate ? date('Y-m-d', strtotime($pubDate)) : date('Y-m-d');

        return [
            'title' => (string)$item->title,
            'link' => (string)$item->link,
            'description' => $this->cleanDescription((string)$item->description),
            'pubDate' => $pubDate,
            'date' => $date,
            'guid' => (string)($item->guid ?: $item->link),
        ];
    }

    private function parseAtomEntry(\SimpleXMLElement $entry): array
    {
        $link = '';
        foreach ($entry->link as $linkElement) {
            $rel = (string)$linkElement['rel'];
            if ($rel === 'alternate' || empty($rel)) {
                $link = (string)$linkElement['href'];
                break;
            }
        }

        $pubDate = (string)($entry->published ?: $entry->updated);
        $date = $pubDate ? date('Y-m-d', strtotime($pubDate)) : date('Y-m-d');

        $description = '';
        if (!empty($entry->summary)) {
            $description = (string)$entry->summary;
        } elseif (!empty($entry->content)) {
            $description = (string)$entry->content;
        }

        return [
            'title' => (string)$entry->title,
            'link' => $link,
            'description' => $this->cleanDescription($description),
            'pubDate' => $pubDate,
            'date' => $date,
            'guid' => (string)($entry->id ?: $link),
        ];
    }

    private function cleanDescription(string $description): string
    {
        // Strip tags but preserve text content
        $text = strip_tags($description);
        // Decode HTML entities
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        // Normalize whitespace
        $text = preg_replace('/\s+/', ' ', $text);
        return trim($text);
    }
}
