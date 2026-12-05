<?php

/**
 * @package     plg_system_fgadmincustom
 * @license     GNU General Public License version 2 or later
 */

declare(strict_types=1);

namespace FG\Plugin\System\AdminCustom\Admin;

use FG\Plugin\System\AdminCustom\Helper\MenuRules;

\defined('_JEXEC') or die;

/**
 * Hides pages of the administrator menu with the switch Joomla itself provides: a menu item whose
 * "menu_show" parameter is 0 is dropped from the menu together with everything below it, in the side
 * menu, on the System dashboard and wherever else the menu is read (the FG Command Palette included).
 */
final class MenuFilter
{
    /** Set while the settings form lists the pages, so that the list is always complete. */
    public static bool $suspended = false;

    /**
     * @param iterable<object> $items   the menu items of one level
     * @param string[]         $hidden  keys of the hidden pages
     *
     * @return int number of items hidden
     */
    public static function hide(iterable $items, array $hidden): int
    {
        if ($hidden === [] || self::$suspended) {
            return 0;
        }

        $set   = array_flip($hidden);
        $count = 0;

        foreach ($items as $item) {
            if (!\is_object($item) || !method_exists($item, 'getParams')) {
                continue;
            }

            $key = MenuRules::keyFor((string) ($item->link ?? ''), (string) ($item->title ?? ''), (string) ($item->type ?? ''));

            if ($key !== null && isset($set[$key])) {
                $item->getParams()->set('menu_show', 0);
                $count++;
            }
        }

        return $count;
    }

    /**
     * Every page of a menu tree as [key => label with the path], for the settings form.
     *
     * @return array<string, string>
     */
    public static function options(object $root, callable $translate): array
    {
        $out = [];
        self::walk($root, [], $translate, $out);

        return $out;
    }

    /**
     * @param string[]              $path
     * @param array<string, string> $out
     */
    private static function walk(object $node, array $path, callable $translate, array &$out): void
    {
        $children = method_exists($node, 'getChildren') ? $node->getChildren() : [];

        foreach (\is_array($children) ? $children : [] as $child) {
            if (!\is_object($child)) {
                continue;
            }

            $title = trim((string) $translate((string) ($child->title ?? '')));
            $key   = MenuRules::keyFor((string) ($child->link ?? ''), (string) ($child->title ?? ''), (string) ($child->type ?? ''));

            if ($key !== null && $title !== '') {
                $out[$key] ??= implode(' › ', array_merge($path, [$title]));
            }

            self::walk($child, $title !== '' ? array_merge($path, [$title]) : $path, $translate, $out);
        }
    }
}
