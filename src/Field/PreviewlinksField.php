<?php

/**
 * @package     plg_system_fgadmincustom
 * @license     GNU General Public License version 2 or later
 */

declare(strict_types=1);

namespace FG\Plugin\System\AdminCustom\Field;

use FG\Plugin\System\AdminCustom\Helper\MenuRules;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormField;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Session\Session;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;

\defined('_JEXEC') or die;

/**
 * Buttons "see the administrator as the group X" for each group that has a rule (from the saved
 * settings). Nothing is stored by this field.
 */
class PreviewlinksField extends FormField
{
    protected $type = 'Previewlinks';

    protected function getInput()
    {
        $plugin = PluginHelper::getPlugin('system', 'fgadmincustom');
        $rules  = MenuRules::parse((new Registry($plugin->params ?? ''))->get('menu_rules'));
        $ids    = [];

        foreach ($rules as $rule) {
            foreach ($rule['groups'] as $g) {
                $ids[$g] = $g;
            }
        }

        if ($ids === []) {
            return '<p class="text-muted mb-0">' . Text::_('PLG_SYSTEM_FGADMINCUSTOM_PREVIEW_NONE') . '</p>';
        }

        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select([$db->quoteName('id'), $db->quoteName('title')])
            ->from($db->quoteName('#__usergroups'))
            ->whereIn($db->quoteName('id'), array_values($ids));
        $token = Session::getFormToken();
        $html  = '<div class="d-flex flex-wrap gap-2">';

        foreach ($db->setQuery($query)->loadObjectList() as $group) {
            $href  = 'index.php?fgac_preview=' . (int) $group->id . '&amp;' . $token . '=1';
            $html .= '<a class="btn btn-outline-primary" href="' . $href . '">'
                . htmlspecialchars(Text::sprintf('PLG_SYSTEM_FGADMINCUSTOM_PREVIEW_AS', $group->title), ENT_QUOTES, 'UTF-8') . '</a>';
        }

        return $html . '</div>';
    }
}
