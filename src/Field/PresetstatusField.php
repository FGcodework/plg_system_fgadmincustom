<?php

/**
 * @package     plg_system_fgadmincustom
 * @license     GNU General Public License version 2 or later
 */

declare(strict_types=1);

namespace FG\Plugin\System\AdminCustom\Field;

use FG\Plugin\System\AdminCustom\Helper\ThemePresets;
use Joomla\CMS\Form\FormField;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Registry\Registry;

\defined('_JEXEC') or die;

/**
 * Tells which preset was applied last and whether its values have been changed by hand since.
 * Read-only: nothing is posted from here.
 */
class PresetstatusField extends FormField
{
    protected $type = 'Presetstatus';

    protected function getInput()
    {
        // What the form shows now (a preset that was just applied is in the form before it is stored);
        // the stored settings only when the form has no data.
        $stored = [];

        if ($this->form !== null) {
            $data   = $this->form->getData();
            $params = $data ? $data->get('params') : null;
            $stored = $params instanceof Registry ? $params->toArray() : (array) json_decode((string) json_encode($params), true);
        }

        if ($stored === []) {
            $plugin = PluginHelper::getPlugin('system', 'fgadmincustom');
            $stored = (new Registry($plugin->params ?? ''))->toArray();
        }

        $applied = (string) ($stored['theme_preset_applied'] ?? '');
        $diff    = $applied !== '' ? ThemePresets::differences($applied, $stored) : null;

        if ($diff === null) {
            return '<p class="mb-0 text-muted">' . Text::_('PLG_SYSTEM_FGADMINCUSTOM_PRESET_STATUS_NONE') . '</p>';
        }

        $key  = 'PLG_SYSTEM_FGADMINCUSTOM_THEME_PRESET_' . strtoupper($applied);
        $name = Text::_($key);
        $name = $name === $key ? $applied : $name;
        $esc  = static fn (string $t): string => htmlspecialchars($t, ENT_QUOTES, 'UTF-8');

        if ($diff === []) {
            return '<p class="mb-0"><strong>' . $esc($name) . '</strong> <span class="badge bg-success">'
                . $esc(Text::_('PLG_SYSTEM_FGADMINCUSTOM_PRESET_STATUS_UNCHANGED')) . '</span></p>';
        }

        $shown = \array_slice($diff, 0, 8);
        $more  = \count($diff) - \count($shown);

        return '<p class="mb-0"><strong>' . $esc($name) . '</strong> <span class="badge bg-warning text-dark">'
            . $esc(Text::sprintf('PLG_SYSTEM_FGADMINCUSTOM_PRESET_STATUS_MODIFIED', \count($diff))) . '</span></p>'
            . '<p class="small text-muted mb-0">' . $esc(implode(', ', $shown)) . ($more > 0 ? $esc(' +' . $more) : '') . '</p>';
    }
}
