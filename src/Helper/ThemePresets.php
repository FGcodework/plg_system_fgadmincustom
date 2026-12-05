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
    /**
     * Fields whose manifest has a default color: what the form stores when a preset leaves them empty
     * (the manifest test checks that this list agrees with the manifest).
     */
    public const FORM_DEFAULTS = [
        'login_bg_color'   => '#1c3d5c',
        'login_grad_start' => '#1c3d5c',
        'login_grad_end'   => '#0e1e2e',
        'login_bg_overlay' => '#000000',
    ];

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
            'lagoon' => array_merge($empty, [
                'bg_type' => 'gradient', 'grad_start' => '#115e59', 'grad_end' => '#042f2e', 'grad_angle' => 135,
                'card_bg' => '#ffffff', 'card_text' => '#134e4a', 'card_radius' => 10,
                'btn_bg' => '#0f766e', 'btn_hover' => '#115e59', 'btn_text' => '#ffffff',
                'link_color' => '#0f766e', 'header_bg' => '#115e59', 'header_text' => '#ffffff',
            ]),
            'midnight' => array_merge($empty, [
                'bg_type' => 'gradient', 'grad_start' => '#0b1026', 'grad_end' => '#060914', 'grad_angle' => 135,
                'card_bg' => '#151a33', 'card_text' => '#e2e8f0', 'card_radius' => 12,
                'btn_bg' => '#4f46e5', 'btn_hover' => '#3730a3', 'btn_text' => '#ffffff',
                'link_color' => '#a5b4fc', 'header_bg' => '#060914', 'header_text' => '#e2e8f0',
            ]),
            'raspberry' => array_merge($empty, [
                'bg_type' => 'gradient', 'grad_start' => '#881337', 'grad_end' => '#4c0519', 'grad_angle' => 135,
                'card_bg' => '#ffffff', 'card_text' => '#4c0519', 'card_radius' => 10,
                'btn_bg' => '#be123c', 'btn_hover' => '#9f1239', 'btn_text' => '#ffffff',
                'link_color' => '#be123c', 'header_bg' => '#881337', 'header_text' => '#ffffff',
            ]),
            'plum' => array_merge($empty, [
                'bg_type' => 'gradient', 'grad_start' => '#581c87', 'grad_end' => '#3b0764', 'grad_angle' => 135,
                'card_bg' => '#ffffff', 'card_text' => '#3b0764', 'card_radius' => 10,
                'btn_bg' => '#7e22ce', 'btn_hover' => '#6b21a8', 'btn_text' => '#ffffff',
                'link_color' => '#7e22ce', 'header_bg' => '#581c87', 'header_text' => '#ffffff',
            ]),
            'honey' => array_merge($empty, [
                'bg_type' => 'gradient', 'grad_start' => '#f59e0b', 'grad_end' => '#b45309', 'grad_angle' => 135,
                'card_bg' => '#ffffff', 'card_text' => '#451a03', 'card_radius' => 8,
                'btn_bg' => '#b45309', 'btn_hover' => '#92400e', 'btn_text' => '#ffffff',
                'link_color' => '#b45309', 'header_bg' => '#f59e0b', 'header_text' => '#451a03',
            ]),
            'sand' => array_merge($empty, [
                'bg_type' => 'color', 'bg_color' => '#f3ede0',
                'card_bg' => '#ffffff', 'card_text' => '#3b3426', 'card_radius' => 6,
                'btn_bg' => '#7c5e2f', 'btn_hover' => '#5e4723', 'btn_text' => '#ffffff',
                'link_color' => '#7c5e2f', 'header_bg' => '#e7dcc8', 'header_text' => '#3b3426',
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
            'lagoon'         => $tone('#0f766e', '#115e59', '#042f2e', 10),
            'midnight'       => $tone('#4f46e5', '#0b1026', '#060914', 12),
            'raspberry'      => $tone('#be123c', '#881337', '#4c0519', 10),
            'plum'           => $tone('#7e22ce', '#581c87', '#3b0764', 10),
            'honey'          => $tone('#b45309', '#f59e0b', '#78350f', 8),
            'sand'           => $tone('#7c5e2f', '#e7dcc8', '#3f3a30', 6),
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

    /**
     * The settings that no longer have the value the preset gave them (changed by hand after the
     * preset was applied). An unknown preset has no differences to report: it returns null.
     *
     * @param array<string, mixed> $stored the stored settings
     *
     * @return string[]|null names of the settings, in the order of the preset
     */
    public static function differences(string $name, array $stored): ?array
    {
        $values = self::params($name);

        if ($values === null) {
            return null;
        }

        $norm = static fn ($v): string => strtolower(trim(\is_scalar($v) ? (string) $v : ''));
        $out  = [];

        foreach ($values as $key => $value) {
            // A preset leaves some colors empty; the form then shows (and saves) the field's own default.
            $given = $norm($stored[$key] ?? '');

            if ($given !== $norm($value) && !($norm($value) === '' && $given === $norm(self::FORM_DEFAULTS[$key] ?? ''))) {
                $out[] = $key;
            }
        }

        return $out;
    }
}
