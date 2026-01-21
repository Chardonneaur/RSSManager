<?php

namespace Piwik\Plugins\RSSManager;

use Piwik\Common;
use Piwik\Piwik;
use Piwik\Widget\WidgetConfig;

class RSSManager extends \Piwik\Plugin
{
    public function registerEvents()
    {
        return [
            'AssetManager.getStylesheetFiles' => 'getStylesheetFiles',
            'Widget.addWidgetConfigs' => 'addWidgetConfigs',
            'Db.getTablesInstalled' => 'getTablesInstalled',
        ];
    }

    public function getTablesInstalled(&$allTablesInstalled)
    {
        $allTablesInstalled[] = Common::prefixTable('rss_feeds');
    }

    public function getStylesheetFiles(&$stylesheets)
    {
        $stylesheets[] = 'plugins/RSSManager/stylesheets/rssmanager.less';
    }

    public function addWidgetConfigs(&$widgets)
    {
        try {
            $model = new Model();
            $feeds = $model->getAllEnabledFeeds();

            foreach ($feeds as $feed) {
                if (!Piwik::isUserHasViewAccess($feed['idsite'])) {
                    continue;
                }

                $config = new WidgetConfig();
                $config->setModule('RSSManager');
                $config->setAction('renderFeed');
                $config->setCategoryId('General_Visitors');
                $config->setSubcategoryId('General_Overview');
                $config->setName($feed['name']);
                $config->setParameters(['idFeed' => $feed['idfeed']]);
                $config->setOrder(100 + $feed['idfeed']);
                $widgets[] = $config;
            }
        } catch (\Exception $e) {
            // Table may not exist yet during installation
        }
    }

    public function install()
    {
        Model::install();
    }

    public function uninstall()
    {
        Model::uninstall();
    }

    public static function checkAccess()
    {
        Piwik::checkUserHasSomeAdminAccess();
    }
}
