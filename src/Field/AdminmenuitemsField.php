<?php

/**
 * @package     plg_system_fgadmincustom
 * @license     GNU General Public License version 2 or later
 */

declare(strict_types=1);

namespace FG\Plugin\System\AdminCustom\Field;

use FG\Plugin\System\AdminCustom\Admin\MenuFilter;
use FG\Plugin\System\AdminCustom\Helper\MenuRules;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Field\ListField;
use Joomla\CMS\Helper\ModuleHelper;
use Joomla\CMS\Language\Text;
use Joomla\Registry\Registry;

\defined('_JEXEC') or die;

/**
 * List of the pages of the administrator menu (the side menu and the System dashboard) to pick from.
 * The values are the keys of FG\...\Helper\MenuRules.
 */
class AdminmenuitemsField extends ListField
{
    protected $type = 'Adminmenuitems';

    protected function getOptions()
    {
        $options = parent::getOptions();
        $app     = Factory::getApplication();

        $was                  = MenuFilter::$suspended;
        MenuFilter::$suspended = true;

        try {
            $app->getLanguage()->load('mod_menu', JPATH_ADMINISTRATOR);
            $trans = static fn (string $key): string => Text::_($key);
            $db    = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
            $pages = [];

            $module = ModuleHelper::getModule('mod_menu');
            $menu   = new \Joomla\Module\Menu\Administrator\Menu\CssMenu($app, $db);
            $pages  = MenuFilter::options($menu->load(new Registry($module->params ?? ''), false), $trans);

            $system = \Joomla\Component\Menus\Administrator\Helper\MenusHelper::loadPreset('system');

            if ($system && $system->hasChildren()) {
                \Joomla\Module\Submenu\Administrator\Menu\Menu::preprocess($system);
                $pages += MenuFilter::options($system, $trans);
            }
        } catch (\Throwable $e) {
            $pages = [];
        } finally {
            MenuFilter::$suspended = $was;
        }

        try {
            $db    = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
            $query = $db->getQuery(true)
                ->select([$db->quoteName('id'), $db->quoteName('title'), $db->quoteName('position')])
                ->from($db->quoteName('#__modules'))
                ->where($db->quoteName('client_id') . ' = 1')
                ->where($db->quoteName('published') . ' IN (0, 1)')
                ->order([$db->quoteName('position'), $db->quoteName('ordering')]);
            $prefix = Text::_('PLG_SYSTEM_FGADMINCUSTOM_MENURULES_PANEL');

            foreach ($db->setQuery($query)->loadObjectList() as $m) {
                $key = MenuRules::moduleKey((int) $m->id);

                if ($key !== null && MenuRules::isDashboardPosition((string) $m->position)) {
                    $pages[$key] = $prefix . ' › ' . trim((string) $m->title) . ' (' . $m->position . ')';
                }
            }
        } catch (\Throwable $e) {
            // The pages alone are still useful.
        }

        foreach ($pages as $key => $label) {
            $options[] = (object) ['value' => $key, 'text' => $label, 'disable' => false, 'class' => '', 'onclick' => '', 'onchange' => ''];
        }

        return $options;
    }
}
