<?php

namespace Piwik\Plugins\RSSManager;

use Piwik\Menu\MenuAdmin;
use Piwik\Piwik;

class Menu extends \Piwik\Plugin\Menu
{
    public function configureAdminMenu(MenuAdmin $menu)
    {
        if (!Piwik::hasUserSuperUserAccess() && !Piwik::isUserHasSomeAdminAccess()) {
            return;
        }

        $menu->addPlatformItem(
            'RSSManager_RSSFeeds',
            $this->urlForAction('index'),
            50
        );
    }
}
