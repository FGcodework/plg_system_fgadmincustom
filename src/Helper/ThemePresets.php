<?php

/**
 * @package     plg_system_fgadmincustom
 * @license     GNU General Public License version 2 or later
 *
 * Curated color combinations applied in one go: the login page and the administrator.
 */

declare(strict_types=1);

namespace FG\Plugin\System\AdminCustom\Helper;

\defined('_JEXEC') or die;

final class ThemePresets
{
    /**
     * Built-in color presets of the login page. Deliberately touch only color/background
     * fields, never layout/privacy toggles (hide_sidebar, hide_chrome, ...)
     * so applying a preset never silently changes structural behaviour the
     * admin configured separately. "reset" clears overrides back to the
     * Atum template's own colors.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        $empty = [
            'bg_type' => 'none', 'bg_color' => '', 'grad_start' => '', 'grad_end' => '',
            'card_bg' => '', 'card_text' => '', 'card_radius' => '',
            'btn_bg' => '', 'btn_hover' => '', 'btn_text' => '', 'link_color' => '',
            'header_bg' => '', 'header_text' => '', 'brand_color' => '',
        ];

        return [
            'reset' => $empty,
            'dark' => array_merge($empty, [
                'bg_type' => 'gradient', 'grad_start' => '#1a1a2e', 'grad_end' => '#0f0f1a', 'grad_angle' => 135,
                'card_bg' => '#22223b', 'card_text' => '#e0e0e0', 'card_radius' => 12,
                'btn_bg' => '#4a4e69', 'btn_hover' => '#383a5c', 'btn_text' => '#ffffff',
                'link_color' => '#9a8c98', 'header_bg' => '#0f0f1a', 'header_text' => '#e0e0e0',
            ]),
            'corporate_blue' => array_merge($empty, [
                'bg_type' => 'gradient', 'grad_start' => '#1c3d5c', 'grad_end' => '#0e1e2e', 'grad_angle' => 135,
                'card_bg' => '#ffffff', 'card_text' => '#1c2733', 'card_radius' => 8,
                'btn_bg' => '#1c3d5c', 'btn_hover' => '#14293f', 'btn_text' => '#ffffff',
                'link_color' => '#2a69b8', 'header_bg' => '#1c3d5c', 'header_text' => '#ffffff',
            ]),
            'green' => array_merge($empty, [
                'bg_type' => 'gradient', 'grad_start' => '#1b4332', 'grad_end' => '#081c15', 'grad_angle' => 135,
                'card_bg' => '#ffffff', 'card_text' => '#1b4332', 'card_radius' => 10,
                'btn_bg' => '#2d6a4f', 'btn_hover' => '#1b4332', 'btn_text' => '#ffffff',
                'link_color' => '#40916c', 'header_bg' => '#1b4332', 'header_text' => '#ffffff',
            ]),
            'orange' => array_merge($empty, [
                'bg_type' => 'gradient', 'grad_start' => '#7c2d12', 'grad_end' => '#431407', 'grad_angle' => 135,
                'card_bg' => '#ffffff', 'card_text' => '#431407', 'card_radius' => 10,
                'btn_bg' => '#c2410c', 'btn_hover' => '#9a3412', 'btn_text' => '#ffffff',
                'link_color' => '#ea580c', 'header_bg' => '#7c2d12', 'header_text' => '#ffffff',
            ]),
            'minimal' => array_merge($empty, [
                'bg_type' => 'color', 'bg_color' => '#f5f5f5',
                'card_bg' => '#ffffff', 'card_text' => '#333333', 'card_radius' => 4,
                'btn_bg' => '#333333', 'btn_hover' => '#000000', 'btn_text' => '#ffffff',
                'link_color' => '#555555', 'header_bg' => '#ffffff', 'header_text' => '#333333',
            ]),
        ];
    }

    /**
     * The same presets for the logged-in administrator: the Brand tab (the brand color drives
     * buttons, tabs, links, menu highlights and, through it, every lighter and darker shade -
     * hover colors, the page background, secondary buttons) plus header, sidebar and page
     * background. Full setting names. The header takes the start color of the login gradient,
     * the sidebar its end color, so the back-end reads as the same look in two tones.
     * "reset" hands every color back to Atum.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function admin(): array
    {
        $empty = [
            'brand_color' => '', 'card_radius' => '',
            'admin_header_color' => '', 'admin_sidebar_follow' => 1, 'admin_sidebar_color' => '', 'admin_page_bg' => '',
        ];

        $tone = static fn (string $brand, string $header, string $sidebar, int $radius): array => [
            'brand_color' => $brand, 'card_radius' => $radius,
            'admin_header_color' => $header, 'admin_sidebar_follow' => 0, 'admin_sidebar_color' => $sidebar, 'admin_page_bg' => '',
        ];

        return [
            'reset'          => $empty,
            'dark'           => $tone('#4a4e69', '#1a1a2e', '#0f0f1a', 12),
            'corporate_blue' => $tone('#2a69b8', '#1c3d5c', '#0e1e2e', 8),
            'green'          => $tone('#2d6a4f', '#1b4332', '#081c15', 10),
            'orange'         => $tone('#c2410c', '#7c2d12', '#431407', 10),
            'minimal'        => $tone('#333333', '#333333', '#222222', 4),
        ];
    }

    /**
     * Everything a preset sets, by full setting name: the login page ("login_" + name)
     * and the administrator. Null for a name that is no preset.
     *
     * @return array<string, mixed>|null
     */
    public static function params(string $name): ?array
    {
        $login = self::all();
        $admin = self::admin();

        if (!isset($login[$name], $admin[$name])) {
            return null;
        }

        $out = [];

        foreach ($login[$name] as $key => $value) {
            $out['login_' . $key] = $value;
        }

        return $out + $admin[$name];
    }
}
