<?php

/**
 * @package     plg_system_fgadmincustom
 * @license     GNU General Public License version 2 or later
 */

declare(strict_types=1);

namespace FG\Plugin\System\AdminCustom\Helper;

\defined('_JEXEC') or die;

/**
 * Rules "this user group does not see these pages of the administrator menu". Pure logic; the
 * Joomla side (reading the menu, the form fields) lives elsewhere.
 *
 * A page has a key: its link ("index.php?option=com_users&view=users") or, for a section that has no
 * link of its own, "section:" and the language key of its title. The settings form saves rules as the
 * rows of a subform: {"menu_rules0": {"groups": ["6"], "hide": ["index.php?..."]}, ...}.
 *
 * This is tidiness, not security: a hidden page still opens for anyone who knows its address, and the
 * access rights of Joomla are what forbids it.
 */
final class MenuRules
{
    private const MAX_RULES = 50;

    private const MAX_KEYS = 400;

    /** A link written the way Joomla writes it in its menus. */
    private const KEY = '~^(?:index\.php\?[A-Za-z0-9_\-.:?&=%\[\]/,]{1,300}|section:[A-Za-z0-9_.\-]{1,100}|module:[1-9][0-9]{0,8})$~';

    /**
     * Key of a menu item: its link, or "section:" + the title key. Null for an item that cannot be hidden
     * (a separator, a link that leads out of the administrator, an empty one).
     */
    public static function keyFor(string $link, string $title, string $type = ''): ?string
    {
        if ($type === 'separator') {
            return null;
        }

        $link = trim(html_entity_decode($link, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        if ($link !== '' && $link !== '#') {
            return self::clean($link);
        }

        return self::clean('section:' . trim($title));
    }

    /**
     * Where "End the preview" leads: ends it and opens the settings of this plugin again (the preview
     * is started from there), or the start page when the plugin's id is not known.
     */
    public static function previewExitUrl(int $pluginId, string $token): string
    {
        $token = preg_match('/^[A-Za-z0-9]{1,64}$/', $token) === 1 ? $token : '';
        $edit  = $pluginId > 0 ? 'option=com_plugins&task=plugin.edit&extension_id=' . $pluginId . '&' : '';

        return 'index.php?' . $edit . 'fgac_preview=0' . ($token !== '' ? '&' . $token . '=1' : '');
    }

    /**
     * Key of a dashboard panel (an administrator module).
     */
    public static function moduleKey(int $id): ?string
    {
        return $id > 0 ? 'module:' . $id : null;
    }

    /**
     * Ids of the administrator modules among the hidden keys.
     *
     * @param string[] $hidden
     *
     * @return int[]
     */
    public static function moduleIds(array $hidden): array
    {
        $ids = [];

        foreach ($hidden as $key) {
            if (\is_string($key) && preg_match('~^module:([1-9][0-9]{0,8})$~', $key, $m) === 1) {
                $ids[(int) $m[1]] = (int) $m[1];
            }
        }

        return array_values($ids);
    }

    /**
     * Positions of the dashboards: the panels there may be hidden (the menu, the toolbar and the like never).
     */
    public static function isDashboardPosition(string $position): bool
    {
        return preg_match('~^(?:icon|cpanel(?:-[a-z0-9_]+)*)$~', $position) === 1;
    }

    public static function clean(mixed $key): ?string
    {
        if (!\is_string($key)) {
            return null;
        }

        $key = trim(html_entity_decode($key, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        return preg_match(self::KEY, $key) === 1 ? $key : null;
    }

    /**
     * Rules from whatever the settings hold (an array, an object, a JSON string): a list of
     * ['groups' => int[], 'hide' => string[]], with bad entries dropped and rules without groups or
     * without pages left out.
     *
     * @return array<int, array{groups: int[], hide: string[]}>
     */
    public static function parse(mixed $raw): array
    {
        if (\is_string($raw)) {
            $raw = json_decode($raw, true);
        }

        if (\is_object($raw)) {
            $raw = json_decode((string) json_encode($raw), true);
        }

        if (!\is_array($raw)) {
            return [];
        }

        $rules = [];

        foreach ($raw as $row) {
            if (!\is_array($row) || \count($rules) >= self::MAX_RULES) {
                continue;
            }

            $groups = [];

            foreach ((array) ($row['groups'] ?? []) as $g) {
                if (\is_scalar($g) && preg_match('/^\d{1,9}$/', (string) $g) === 1 && (int) $g > 0) {
                    $groups[(int) $g] = (int) $g;
                }
            }

            $hide = [];

            foreach ((array) ($row['hide'] ?? []) as $k) {
                $key = self::clean($k);

                if ($key !== null && \count($hide) < self::MAX_KEYS) {
                    $hide[$key] = $key;
                }
            }

            if ($groups && $hide) {
                $rules[] = ['groups' => array_values($groups), 'hide' => array_values($hide)];
            }
        }

        return $rules;
    }

    /**
     * Pages hidden for a user in the given groups. The pages of every group that has a rule are collected
     * (several rows for one group add up); a page is hidden only when each of the user's groups that has a
     * rule hides it. A group without a rule says nothing, so an extra base group does not undo the rules.
     * A user in no group with a rule sees everything.
     *
     * @param array<int, array{groups: int[], hide: string[]}> $rules
     * @param int[]                                            $userGroups
     *
     * @return string[]
     */
    public static function hiddenFor(array $rules, array $userGroups): array
    {
        $perGroup = [];

        foreach ($rules as $rule) {
            foreach ($rule['groups'] as $g) {
                if (\in_array($g, $userGroups, true)) {
                    $perGroup[$g] = array_merge($perGroup[$g] ?? [], $rule['hide']);
                }
            }
        }

        if ($perGroup === []) {
            return [];
        }

        $hidden = null;

        foreach ($perGroup as $keys) {
            $hidden = $hidden === null ? $keys : array_intersect($hidden, $keys);
        }

        return array_values(array_unique($hidden ?? []));
    }

    /**
     * CSS that hides the dashboard icons whose link is one of the hidden pages (a group of an icon and its
     * "add" button disappears when the main link is hidden; a hidden "add" page hides only the button).
     *
     * @param string[] $hidden
     */
    public static function quickIconCss(array $hidden): string
    {
        $rules = [];

        foreach ($hidden as $key) {
            // The keys come from parse(), but they end up inside CSS: check them once more.
            $key = self::clean($key);

            if ($key === null || !str_starts_with($key, 'index.php?')) {
                continue;
            }

            $query = substr($key, \strlen('index.php?'));
            $match = 'a[href$="' . $query . '"], a[href*="' . $query . '&"], a[href*="' . $query . '#"]';
            $rules[] = '.quick-icons li.quickicon-single:has(' . $match . ')';
            $rules[] = '.quick-icons li.quickicon-group:has(.quickicon ' . $match . ')';
            $rules[] = '.quick-icons li.quickicon-linkadd:has(' . $match . ')';
        }

        return $rules === [] ? '' : implode(",\n", $rules) . ' { display: none !important; }';
    }
}
