<?php

namespace Piwik\Plugins\RSSManager;

use Piwik\Access;
use Piwik\Common;
use Piwik\Piwik;
use Piwik\View;
use Piwik\Plugins\Annotations\API as AnnotationsAPI;
use Piwik\Plugins\SitesManager\API as SitesManagerAPI;

class Controller extends \Piwik\Plugin\ControllerAdmin
{
    public function index(): string
    {
        RSSManager::checkAccess();

        $model = new Model();
        $feeds = $model->getAllFeeds();
        $sites = $this->getSitesWithAdminAccess();

        // Enrich feeds with site names
        foreach ($feeds as &$feed) {
            $feed['site_name'] = $sites[$feed['idsite']] ?? 'Unknown';
        }

        $view = new View('@RSSManager/index');
        $this->setBasicVariablesView($view);
        $view->feeds = $feeds;
        $view->sites = $sites;

        return $view->render();
    }

    public function viewFeed(): string
    {
        $idFeed = Common::getRequestVar('idFeed', 0, 'int');

        if ($idFeed <= 0) {
            throw new \Exception('Invalid feed ID');
        }

        $model = new Model();
        $feed = $model->getFeed($idFeed);

        if (!$feed) {
            throw new \Exception('Feed not found');
        }

        Piwik::checkUserHasViewAccess($feed['idsite']);

        $fetcher = new RssFetcher($feed['url'], $feed['max_items']);
        $items = [];
        $error = null;

        try {
            $items = $fetcher->fetch();
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        $sites = $this->getSitesWithViewAccess();

        $view = new View('@RSSManager/feedItems');
        $this->setBasicVariablesView($view);
        $view->feed = $feed;
        $view->items = $items;
        $view->error = $error;
        $view->siteName = $sites[$feed['idsite']] ?? 'Unknown';

        return $view->render();
    }

    public function add()
    {
        header('Content-Type: application/json');

        try {
            RSSManager::checkAccess();

            $name = Common::getRequestVar('name', '', 'string');
            $url = Common::getRequestVar('url', '', 'string');
            $idSite = Common::getRequestVar('idSite', 0, 'int');
            $enabled = Common::getRequestVar('enabled', '1', 'string') === '1';
            $showDescription = Common::getRequestVar('showDescription', '1', 'string') === '1';
            $maxItems = Common::getRequestVar('maxItems', 10, 'int');

            if (empty(trim($name)) || empty(trim($url)) || $idSite <= 0) {
                echo json_encode(['success' => false, 'error' => Piwik::translate('RSSManager_NameUrlSiteRequired')]);
                exit;
            }

            Piwik::checkUserHasAdminAccess($idSite);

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

            echo json_encode(['success' => true, 'idFeed' => $idFeed]);
        } catch (\Exception $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }

        exit;
    }

    public function save()
    {
        header('Content-Type: application/json');

        try {
            RSSManager::checkAccess();

            $idFeed = Common::getRequestVar('idFeed', 0, 'int');
            $name = Common::getRequestVar('name', '', 'string');
            $url = Common::getRequestVar('url', '', 'string');
            $idSite = Common::getRequestVar('idSite', 0, 'int');
            $enabled = Common::getRequestVar('enabled', '1', 'string') === '1';
            $showDescription = Common::getRequestVar('showDescription', '1', 'string') === '1';
            $maxItems = Common::getRequestVar('maxItems', 10, 'int');

            if ($idFeed <= 0) {
                echo json_encode(['success' => false, 'error' => 'Invalid feed']);
                exit;
            }

            $model = new Model();
            $feed = $model->getFeed($idFeed);

            if (!$feed) {
                echo json_encode(['success' => false, 'error' => 'Feed not found']);
                exit;
            }

            // Check access to original site and new site if changed
            Piwik::checkUserHasAdminAccess($feed['idsite']);
            if ($idSite !== $feed['idsite']) {
                Piwik::checkUserHasAdminAccess($idSite);
            }

            $model->updateFeed($idFeed, [
                'name' => $name,
                'url' => $url,
                'idsite' => $idSite,
                'enabled' => $enabled ? 1 : 0,
                'show_description' => $showDescription ? 1 : 0,
                'max_items' => max(1, min(50, $maxItems)),
            ]);

            echo json_encode(['success' => true]);
        } catch (\Exception $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }

        exit;
    }

    public function delete()
    {
        header('Content-Type: application/json');

        try {
            RSSManager::checkAccess();

            $idFeed = Common::getRequestVar('idFeed', 0, 'int');

            if ($idFeed <= 0) {
                echo json_encode(['success' => false, 'error' => 'Invalid feed']);
                exit;
            }

            $model = new Model();
            $feed = $model->getFeed($idFeed);

            if (!$feed) {
                echo json_encode(['success' => false, 'error' => 'Feed not found']);
                exit;
            }

            Piwik::checkUserHasAdminAccess($feed['idsite']);

            $model->deleteFeed($idFeed);

            echo json_encode(['success' => true]);
        } catch (\Exception $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }

        exit;
    }

    public function importItem()
    {
        header('Content-Type: application/json');

        try {
            $idFeed = Common::getRequestVar('idFeed', 0, 'int');
            $itemIndex = Common::getRequestVar('itemIndex', -1, 'int');
            $notePrefix = Common::getRequestVar('notePrefix', '', 'string');
            $starred = Common::getRequestVar('starred', '0', 'string') === '1';

            if ($idFeed <= 0 || $itemIndex < 0) {
                echo json_encode(['success' => false, 'error' => 'Invalid parameters']);
                exit;
            }

            $model = new Model();
            $feed = $model->getFeed($idFeed);

            if (!$feed) {
                echo json_encode(['success' => false, 'error' => 'Feed not found']);
                exit;
            }

            Piwik::checkUserHasViewAccess($feed['idsite']);

            $fetcher = new RssFetcher($feed['url'], $feed['max_items']);
            $items = $fetcher->fetch();

            if (!isset($items[$itemIndex])) {
                echo json_encode(['success' => false, 'error' => 'Item not found']);
                exit;
            }

            $item = $items[$itemIndex];
            $note = $this->buildAnnotationNote($item, $notePrefix);

            $api = AnnotationsAPI::getInstance();
            $result = $api->add($feed['idsite'], $item['date'], $note, $starred);

            echo json_encode(['success' => true, 'idNote' => $result['idNote']]);
        } catch (\Exception $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }

        exit;
    }

    public function importAll()
    {
        header('Content-Type: application/json');

        try {
            $idFeed = Common::getRequestVar('idFeed', 0, 'int');
            $notePrefix = Common::getRequestVar('notePrefix', '', 'string');
            $starred = Common::getRequestVar('starred', '0', 'string') === '1';

            if ($idFeed <= 0) {
                echo json_encode(['success' => false, 'error' => 'Invalid feed']);
                exit;
            }

            $model = new Model();
            $feed = $model->getFeed($idFeed);

            if (!$feed) {
                echo json_encode(['success' => false, 'error' => 'Feed not found']);
                exit;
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
                    $results[] = ['title' => $item['title'], 'success' => true, 'idNote' => $result['idNote']];
                    $successCount++;
                } catch (\Exception $e) {
                    $results[] = ['title' => $item['title'], 'success' => false, 'error' => $e->getMessage()];
                    $errorCount++;
                }
            }

            echo json_encode([
                'success' => true,
                'imported' => $successCount,
                'errors' => $errorCount,
                'results' => $results,
            ]);
        } catch (\Exception $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }

        exit;
    }

    public function importSelected()
    {
        header('Content-Type: application/json');

        try {
            $idFeed = Common::getRequestVar('idFeed', 0, 'int');
            $indices = Common::getRequestVar('indices', '', 'string');
            $notePrefix = Common::getRequestVar('notePrefix', '', 'string');
            $starred = Common::getRequestVar('starred', '0', 'string') === '1';

            if ($idFeed <= 0 || empty($indices)) {
                echo json_encode(['success' => false, 'error' => 'Invalid parameters']);
                exit;
            }

            $selectedIndices = array_map('intval', explode(',', $indices));

            $model = new Model();
            $feed = $model->getFeed($idFeed);

            if (!$feed) {
                echo json_encode(['success' => false, 'error' => 'Feed not found']);
                exit;
            }

            Piwik::checkUserHasViewAccess($feed['idsite']);

            $fetcher = new RssFetcher($feed['url'], $feed['max_items']);
            $items = $fetcher->fetch();

            $api = AnnotationsAPI::getInstance();
            $results = [];
            $successCount = 0;
            $errorCount = 0;

            foreach ($selectedIndices as $index) {
                if (!isset($items[$index])) {
                    continue;
                }

                $item = $items[$index];

                try {
                    $note = $this->buildAnnotationNote($item, $notePrefix);
                    $result = $api->add($feed['idsite'], $item['date'], $note, $starred);
                    $results[] = ['title' => $item['title'], 'success' => true, 'idNote' => $result['idNote']];
                    $successCount++;
                } catch (\Exception $e) {
                    $results[] = ['title' => $item['title'], 'success' => false, 'error' => $e->getMessage()];
                    $errorCount++;
                }
            }

            echo json_encode([
                'success' => true,
                'imported' => $successCount,
                'errors' => $errorCount,
                'results' => $results,
            ]);
        } catch (\Exception $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }

        exit;
    }

    public function renderFeed(): string
    {
        $idFeed = Common::getRequestVar('idFeed', 0, 'int');

        if ($idFeed <= 0) {
            return '<div class="alert alert-danger">Invalid feed ID</div>';
        }

        $model = new Model();
        $feed = $model->getFeed($idFeed);

        if (!$feed) {
            return '<div class="alert alert-danger">Feed not found</div>';
        }

        if (!$feed['enabled']) {
            return '<div class="alert alert-warning">Feed is disabled</div>';
        }

        Piwik::checkUserHasViewAccess($feed['idsite']);

        $fetcher = new RssFetcher($feed['url'], $feed['max_items']);
        $items = [];
        $error = null;

        try {
            $items = $fetcher->fetch();
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        $view = new View('@RSSManager/widget');
        $view->feed = $feed;
        $view->items = $items;
        $view->error = $error;

        return $view->render();
    }

    public function refreshFeed()
    {
        header('Content-Type: application/json');

        try {
            $idFeed = Common::getRequestVar('idFeed', 0, 'int');

            if ($idFeed <= 0) {
                echo json_encode(['success' => false, 'error' => 'Invalid feed']);
                exit;
            }

            $model = new Model();
            $feed = $model->getFeed($idFeed);

            if (!$feed) {
                echo json_encode(['success' => false, 'error' => 'Feed not found']);
                exit;
            }

            Piwik::checkUserHasViewAccess($feed['idsite']);

            $fetcher = new RssFetcher($feed['url'], $feed['max_items']);
            $fetcher->clearCache();
            $items = $fetcher->fetch(false);

            echo json_encode(['success' => true, 'itemCount' => count($items)]);
        } catch (\Exception $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }

        exit;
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

    private function getSitesWithAdminAccess(): array
    {
        $sites = [];

        if (Piwik::hasUserSuperUserAccess()) {
            $allSites = SitesManagerAPI::getInstance()->getAllSites();
            foreach ($allSites as $site) {
                $sites[$site['idsite']] = $site['name'];
            }
        } else {
            $siteIds = Access::getInstance()->getSitesIdWithAdminAccess();
            foreach ($siteIds as $idSite) {
                $site = SitesManagerAPI::getInstance()->getSiteFromId($idSite);
                $sites[$idSite] = $site['name'];
            }
        }

        return $sites;
    }

    private function getSitesWithViewAccess(): array
    {
        $sites = [];

        if (Piwik::hasUserSuperUserAccess()) {
            $allSites = SitesManagerAPI::getInstance()->getAllSites();
            foreach ($allSites as $site) {
                $sites[$site['idsite']] = $site['name'];
            }
        } else {
            $siteIds = Access::getInstance()->getSitesIdWithAtLeastViewAccess();
            foreach ($siteIds as $idSite) {
                $site = SitesManagerAPI::getInstance()->getSiteFromId($idSite);
                $sites[$idSite] = $site['name'];
            }
        }

        return $sites;
    }
}
