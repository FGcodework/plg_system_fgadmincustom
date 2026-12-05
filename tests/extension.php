<?php

/**
 * Tests of the plugin class with stand-ins for Joomla: contexts, switches,
 * recovery switch, isolation of errors, settings form (export/import/preset).
 *   php tests/extension.php
 */

declare(strict_types=1);

define('_JEXEC', 1);

require __DIR__ . '/registry_stub.php';
require __DIR__ . '/joomla_stub.php';
require __DIR__ . '/app_stub.php';
require __DIR__ . '/guard_stub.php';

foreach (['Helper/ColorHelper', 'Helper/MediaUrl', 'Helper/Schema', 'Helper/StyleContext', 'Helper/LegacyMapper', 'Helper/ContrastCheck', 'Helper/CustomCodeGuard', 'Helper/FooterSanitizer', 'Helper/SettingsSanitizer', 'Helper/ImportExport',
    'Login/BodyModifier', 'Helper/ThemePresets', 'Login/CssBuilder', 'Admin/CssBuilder', 'Admin/LogoReplacer', 'Admin/MenuScript', 'Helper/MenuRules', 'Admin/MenuFilter', 'Extension/AdminCustom'] as $f) {
    require __DIR__ . '/../src/' . $f . '.php';
}

use FG\Plugin\System\AdminCustom\Extension\AdminCustom;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Event\Event;
use Joomla\Registry\Registry;

$fail = 0;
$n    = 0;
$eq   = static function ($actual, $expected, string $name) use (&$fail, &$n): void {
    $n++;

    if ($actual !== $expected) {
        $fail++;
        echo "FAIL $name: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n";
    }
};

$plugin = static function (FakeApp $app, array|Registry $params = []): AdminCustom {
    $p = new AdminCustom(null, ['params' => $params]);
    $p->setApplication($app);

    return $p;
};

/** One request, in the order Joomla runs it: dispatch, then the message area is rendered, then the head, then the body. */
$run = static function (AdminCustom $p) {
    $app = $p->getApplication();
    $app->messagesRendered = false;
    $p->announce(new Event('onAfterDispatch'));
    $app->messagesRendered = true;
    $p->injectAssets(new Event('onBeforeCompileHead'));
    $p->modifyBody(new Event('onAfterRender'));
};

$loginHtml = '<div class="login"><div class="main-brand logo text-center"><img src="atum.svg"></div><form></form></div>';
$adminHtml = '<header id="header"><div class="logo"><img src="a.svg" class="logo"><img src="b.svg" class="logo-collapsed"></div></header>';
$params    = ['brand_color' => '#8b5a2b', 'login_logo' => 'images/login.png', 'admin_logo' => 'images/admin.png', 'admin_menu_open_first' => '1'];

// --------------------------------------------------------------- subscriptions
$eq(array_keys(AdminCustom::getSubscribedEvents()), ['onAfterRoute', 'onAfterDispatch', 'onPreprocessMenuItems', 'onAfterCleanModuleList', 'onGetIcons', 'onBeforeCompileHead', 'onAfterRender', 'onContentPrepareForm', 'onExtensionBeforeSave'], 'subscribed events');

// ---------------------------------------------------------------- login page
$app = new FakeApp('administrator', true, ['option' => 'com_login'], 'atum', $loginHtml);
$run($plugin($app, $params));
$eq(array_keys($app->doc->wa->styles), ['plg.system.fgadmincustom.login'], 'login: only the login style is added');
$eq(str_contains($app->doc->wa->styles['plg.system.fgadmincustom.login'], '#8b5a2b'), true, 'login: inherits the Brand color');
$eq(str_contains($app->body, '/site/images/login.png') && !str_contains($app->body, 'atum.svg'), true, 'login: logo replaced');
$eq($app->doc->wa->scripts, [], 'login: no script without custom JS and without the admin menu option');

$app = new FakeApp('administrator', true, ['option' => 'com_login'], 'atum', $loginHtml);
$run($plugin($app, $params + ['login_custom_js' => 'x()']));
$eq(array_keys($app->doc->wa->scripts), ['plg.system.fgadmincustom.login.js'], 'login: custom JS added');

$app = new FakeApp('administrator', true, [], 'atum', $loginHtml);
$run($plugin($app, $params));
$eq(count($app->doc->wa->styles), 1, 'login: an empty option counts as the login page');

$app = new FakeApp('administrator', true, ['option' => 'com_login', 'fgac' => 'off'], 'atum', $loginHtml);
$run($plugin($app, $params));
$eq([$app->doc->wa->styles, $app->body], [[], $loginHtml], 'login: ?fgac=off changes nothing');
$eq($app->state, [], 'login: ?fgac=off stores nothing');

$app = new FakeApp('administrator', true, ['option' => 'com_login'], 'atum', $loginHtml);
$run($plugin($app, $params + ['login_enabled' => '0']));
$eq([$app->doc->wa->styles, $app->body], [[], $loginHtml], 'login: switched off in the settings');

$app = new FakeApp('administrator', true, ['option' => 'com_content'], 'atum', $loginHtml);
$run($plugin($app, $params));
$eq($app->doc->wa->styles, [], 'guest on another component: nothing');

$app = new FakeApp('administrator', true, ['option' => 'com_login'], 'othertemplate', $loginHtml);
$run($plugin($app, $params));
$eq([$app->doc->wa->styles, $app->body], [[], $loginHtml], 'login page of another administrator template: nothing (the rules are written for Atum)');

// custom CSS cannot leave its <style> element
$app = new FakeApp('administrator', true, ['option' => 'com_login'], 'atum', $loginHtml);
$run($plugin($app, $params + ['login_custom_css' => 'a{color:red}</style><script>alert(1)</script><style>b{}']));
$css = $app->doc->wa->styles['plg.system.fgadmincustom.login'];
$eq([str_contains($css, '<'), str_contains($css, 'a{color:red}'), str_contains($css, '\\3c /style')], [false, true, true], 'login: "<" in custom CSS is escaped, so </style> cannot end the style block');

// the footer goes through the allowlist when it is printed, too
$footer = static function (string $html) use ($plugin, $run, $params, $loginHtml): string {
    $app = new FakeApp('administrator', true, ['option' => 'com_login'], 'atum', $loginHtml);
    $run($plugin($app, $params + ['login_footer_text' => $html]));

    return $app->body;
};
$eq(str_contains($footer('<script>alert(1)</script>'), 'alc-footer'), false, 'footer: a script is not printed (typed into the field, never imported)');
$eq(str_contains($footer('<a href="javascript:alert(1)">x</a>'), 'javascript'), false, 'footer: a scripting link is not printed');
$eq(str_contains($footer('<span style="x">a</span>'), 'alc-footer'), false, 'footer: a style attribute makes the value invalid');
$eq(str_contains($footer('&copy; 2026 <a href="https://example.com/p" onclick="x()">P</a>'), 'alc-footer'), false, 'footer: an event handler makes the value invalid');
$eq(str_contains($footer('Made by <a href="https://example.com/">Fero</a> &amp; co'), '<div class="alc-footer">Made by <a href="https://example.com/">Fero</a> &amp; co</div>'), true, 'footer: a plain footer is printed as rebuilt');
$eq(Log::$entries !== [], true, 'footer: the refused value is logged');
Log::$entries = [];

$app = new FakeApp('site', true, ['option' => 'com_login'], 'cassiopeia', $loginHtml);
$run($plugin($app, $params));
$eq([$app->doc->wa->styles, $app->body], [[], $loginHtml], 'frontend: nothing');

// ---------------------------------------------------------- logged-in admin
$app = new FakeApp('administrator', false, ['option' => 'com_content'], 'atum', $adminHtml);
$run($plugin($app, $params));
$eq(array_keys($app->doc->wa->styles), ['plg.system.fgadmincustom.admin'], 'admin: only the admin style is added');
$eq(str_contains($app->doc->wa->styles['plg.system.fgadmincustom.admin'], '--header-bg: #8b5a2b'), true, 'admin: Brand color');
$eq(array_keys($app->doc->wa->scripts), ['plg.system.fgadmincustom.menu'], 'admin: menu script');
$eq(str_contains($app->body, '/site/images/admin.png'), true, 'admin: header logo replaced');

$app = new FakeApp('administrator', false, ['option' => 'com_content'], 'atum', $adminHtml);
$run($plugin($app, $params + ['admin_enabled' => '0']));
$eq([$app->doc->wa->styles, $app->body], [[], $adminHtml], 'admin: switched off in the settings');

$app = new FakeApp('administrator', false, ['option' => 'com_content', 'tmpl' => 'component'], 'atum', $adminHtml);
$run($plugin($app, $params));
$eq($app->doc->wa->styles, [], 'admin: popup views untouched');

$app = new FakeApp('administrator', false, ['option' => 'com_content'], 'othertemplate', $adminHtml);
$run($plugin($app, $params));
$eq($app->doc->wa->styles, [], 'admin: other templates untouched');

// Recovery switch of the logged-in administrator lives in the session.
$app = new FakeApp('administrator', false, ['option' => 'com_content', 'fgac' => 'off'], 'atum', $adminHtml);
$pl  = $plugin($app, $params);
$run($pl);
$eq([$app->doc->wa->styles, $app->body], [[], $adminHtml], 'admin: ?fgac=off switches off');
$eq($app->messages, [['warning', 'PLG_SYSTEM_FGADMINCUSTOM_SAFE_MODE_ACTIVE']], 'admin: ?fgac=off tells the user once');
$app->query = ['option' => 'com_content'];
$app->messages = [];
$run($pl);
$eq($app->doc->wa->styles, [], 'admin: stays off for the session');
$app->query = ['option' => 'com_content', 'fgac' => 'on'];
$run($pl);
$eq(array_keys($app->doc->wa->styles), ['plg.system.fgadmincustom.admin'], 'admin: ?fgac=on switches it back on');

// ------------------------------------- a replaced plugin is still enabled
use Joomla\CMS\Plugin\PluginHelper as PH;

PH::$enabled = ['system/fgadminpagecustom'];
$warning     = ['warning', 'PLG_SYSTEM_FGADMINCUSTOM_REPLACED_PLUGIN_ENABLED|System - FG Admin Page Customizer'];
$app         = new FakeApp('administrator', false, ['option' => 'com_content'], 'atum', $adminHtml);
$pl          = $plugin($app, $params);
$run($pl);
$eq($app->messages, [$warning], 'old plugin enabled: warned on any admin page, not only in the plugin settings');
$eq($pl->languageLoads >= 1, true, 'old plugin enabled: the plugin language is loaded first (it is not outside the plugin settings)');
$run($pl);
$eq(count($app->messages), 1, 'old plugin enabled: warned once per session');
$eq(array_keys($app->doc->wa->styles), ['plg.system.fgadmincustom.admin'], 'old plugin enabled: this plugin still does its job');

$app = new FakeApp('administrator', true, ['option' => 'com_login'], 'atum', $loginHtml);
$run($plugin($app, $params));
$eq($app->messages, [], 'old plugin enabled: nothing queued on the login page (nobody to read it)');

$app = new FakeApp('administrator', false, ['option' => 'com_content', 'fgac' => 'off'], 'atum', $adminHtml);
$run($plugin($app, $params));
$eq(count($app->messages), 2, 'old plugin enabled: also warned in safe mode (safe mode message + warning)');

$app = new FakeApp('administrator', false, ['option' => 'com_content'], 'atum', $adminHtml);
$run($plugin($app, $params + ['admin_enabled' => '0']));
$eq($app->messages, [$warning], 'old plugin enabled: also warned while the admin part is switched off');

PH::$enabled = [];
$app = new FakeApp('administrator', false, ['option' => 'com_content'], 'atum', $adminHtml);
$run($plugin($app, $params));
$eq($app->messages, [], 'no old plugin enabled: no warning');

// One session: first nothing is enabled, then the old plugin is switched on (exactly what happens in the plugin list).
PH::$enabled = [];
$app = new FakeApp('administrator', false, ['option' => 'com_content'], 'atum', $adminHtml);
$pl  = $plugin($app, $params);
$run($pl);
$run($pl);
$eq($app->messages, [], 'session: nothing enabled, nothing shown');
PH::$enabled = ['system/fgadminlogincustom'];
$run($pl);
$eq(array_column($app->messages, 1), ['PLG_SYSTEM_FGADMINCUSTOM_REPLACED_PLUGIN_ENABLED|System - FG Admin Login Customizer'], 'session: switching an old plugin on later still warns');
$run($pl);
$eq(count($app->messages), 1, 'session: and only once');
PH::$enabled = ['system/fgadminlogincustom', 'system/fgadminpagecustom'];
$run($pl);
$eq(array_column($app->messages, 1)[1] ?? '', 'PLG_SYSTEM_FGADMINCUSTOM_REPLACED_PLUGIN_ENABLED|System - FG Admin Page Customizer', 'session: a second old plugin switched on later warns about that one only');
$eq(count($app->messages), 2, 'session: no repeat for the first one');
PH::$enabled = [];

// ------------------------------------------------ errors never break a page
Log::$entries = [];
$app = new FakeApp('administrator', true, ['option' => 'com_login'], 'atum', $loginHtml);
$run($plugin($app, new ExplodingRegistry($params, 'admin_')));
$eq(count($app->doc->wa->styles) === 1 && str_contains($app->body, '/site/images/login.png'), true, 'a broken admin code path does not touch the login page');
$eq(Log::$entries, [], 'login page: nothing logged');

$app = new FakeApp('administrator', false, ['option' => 'com_content'], 'atum', $adminHtml);
$thrown = null;

try {
    $run($plugin($app, new ExplodingRegistry($params, 'admin_')));
} catch (\Throwable $e) {
    $thrown = $e;
}

$eq($thrown, null, 'a fatal error in the admin code path is contained');
$eq([$app->body, count(Log::$entries) >= 1, Log::$entries[0][0] ?? ''], [$adminHtml, true, 'plg_system_fgadmincustom'], 'the admin error is logged and the page is left as it was');

Log::$entries = [];
$app = new FakeApp('administrator', true, ['option' => 'com_login'], 'atum', $loginHtml);
$thrown = null;

try {
    $run($plugin($app, new ExplodingRegistry($params, 'login_')));
} catch (\Throwable $e) {
    $thrown = $e;
}

$eq([$thrown, $app->body, count(Log::$entries) >= 1], [null, $loginHtml, true], 'a fatal error in the login code path is contained, the form stays reachable');

// ----------------------------------------------------- settings form
$form = static function (array|object $data, string $name = 'com_plugins.plugin'): Event {
    return new Event('onContentPrepareForm', ['form' => new Form($name), 'data' => $data]);
};
$formApp = static fn (): FakeApp => new FakeApp('administrator', false, ['option' => 'com_plugins'], 'atum');

$app = $formApp();
$pl  = $plugin($app, []);
$data = (object) ['element' => 'fgadmincustom', 'folder' => 'system', 'params' => ['brand_color' => '#8b5a2b', 'login_custom_js' => 'x()', 'theme_preset' => '']];
$pl->prepareAdminForm($form($data));
$export = json_decode($data->params['export_json'], true);
$eq($export['_schema'] ?? null, 'fgadmincustom/1', 'form: export carries the schema marker');
$eq(($export['brand_color'] ?? null) . '|' . ($export['login_custom_js'] ?? null), '#8b5a2b|x()', 'form: export includes the settings (and custom JS, for a deliberate transfer)');
$eq(array_key_exists('export_json', $export) || array_key_exists('import_json', $export), false, 'form: export does not contain itself');

// a form of another plugin or screen is left alone
$other = (object) ['element' => 'other', 'folder' => 'system', 'params' => ['a' => 1]];
$plugin($formApp(), [])->prepareAdminForm($form($other));
$eq($other->params, ['a' => 1], 'form: other plugin untouched');
$other = (object) ['element' => 'fgadmincustom', 'folder' => 'system', 'params' => ['a' => 1]];
$plugin($formApp(), [])->prepareAdminForm($form($other, 'com_content.article'));
$eq($other->params, ['a' => 1], 'form: other form untouched');

// the plugins this one replaces warn when still enabled
PluginHelper::$enabled = ['system/fgadminlogincustom'];
$app  = $formApp();
$data = (object) ['element' => 'fgadmincustom', 'folder' => 'system', 'params' => []];
$plugin($app, [])->prepareAdminForm($form($data));
$eq($app->messages, [['warning', 'PLG_SYSTEM_FGADMINCUSTOM_REPLACED_PLUGIN_ENABLED|System - FG Admin Login Customizer']], 'form: warns about the enabled old login plugin');
PluginHelper::$enabled = [];

// duplicate warning: the settings page and the page hook say it once in one request, in either order
PH::$enabled = ['system/fgadminlogincustom'];
$app = $formApp();
$pl  = $plugin($app, []);
$pl->prepareAdminForm($form((object) ['element' => 'fgadmincustom', 'folder' => 'system', 'params' => []]));
$pl->announce(new Event('onAfterDispatch'));
$eq(\count($app->messages), 1, 'warning: form first, then the page hook - once');
$app->messages = [];
$pl->announce(new Event('onAfterDispatch'));
$eq($app->messages, [], 'warning: the next page of the session is quiet (state recorded although the form warned)');
$app = $formApp();
$pl  = $plugin($app, []);
$pl->announce(new Event('onAfterDispatch'));
$pl->prepareAdminForm($form((object) ['element' => 'fgadmincustom', 'folder' => 'system', 'params' => []]));
$eq(\count($app->messages), 1, 'warning: page hook first, then the form - once');
$app->messages = [];
$pl->prepareAdminForm($form((object) ['element' => 'fgadmincustom', 'folder' => 'system', 'params' => []]));
$eq(\count($app->messages), 0, 'warning: the same request does not warn again');
$app = $formApp();
$plugin($app, [])->prepareAdminForm($form((object) ['element' => 'fgadmincustom', 'folder' => 'system', 'params' => []]));
$eq(\count($app->messages), 1, 'warning: the form of a later request warns again (as before)');
PH::$enabled = [];

// a stored footer the filter refuses is reported on the settings page
$app  = $formApp();
$data = (object) ['element' => 'fgadmincustom', 'folder' => 'system', 'params' => ['login_footer_text' => '<script>x()</script>']];
$plugin($app, [])->prepareAdminForm($form($data));
$eq(array_column($app->messages, 1), ['PLG_SYSTEM_FGADMINCUSTOM_FOOTER_REJECTED'], 'form: warns about a refused footer');
$app  = $formApp();
$data = (object) ['element' => 'fgadmincustom', 'folder' => 'system', 'params' => ['login_footer_text' => 'by <a href="https://example.com/">me</a>']];
$plugin($app, [])->prepareAdminForm($form($data));
$eq($app->messages, [], 'form: no warning for a valid footer');

// hard-to-read hand-picked colors are reported on the settings page
$app  = $formApp();
$data = (object) ['element' => 'fgadmincustom', 'folder' => 'system', 'params' => ['login_card_text' => '#777777', 'login_card_bg' => '#ffffff', 'login_btn_text' => '#000000', 'login_btn_bg' => '#ffffff']];
$plugin($app, [])->prepareAdminForm($form($data));
$eq(array_column($app->messages, 1), ['PLG_SYSTEM_FGADMINCUSTOM_CONTRAST_LOW|PLG_SYSTEM_FGADMINCUSTOM_LOGIN_CARD_TEXT_LABEL (4.4:1)'], 'form: warns about the pair below 4.5:1 only');
$app  = $formApp();
$data = (object) ['element' => 'fgadmincustom', 'folder' => 'system', 'params' => ['login_card_text' => '#000000', 'login_card_bg' => '#ffffff']];
$plugin($app, [])->prepareAdminForm($form($data));
$eq($app->messages, [], 'form: no contrast warning when the colors read well');
$app  = $formApp();
$data = (object) ['element' => 'fgadmincustom', 'folder' => 'system', 'params' => ['import_json' => json_encode(['_schema' => 'fgadmincustom/1', 'login_card_text' => '#eeeeee', 'login_card_bg' => '#ffffff'])]];
$plugin($app, [])->prepareAdminForm($form($data));
$eq(\in_array('warning', array_column($app->messages, 0), true) && str_contains(implode('|', array_column($app->messages, 1)), 'CONTRAST_LOW'), true, 'form: the colors of an import are judged as shown, too');
$app  = $formApp();
$data = (object) ['element' => 'fgadmincustom', 'folder' => 'system', 'params' => ['theme_preset' => 'dark']];
$plugin($app, [])->prepareAdminForm($form($data));
$eq(str_contains(implode('|', array_column($app->messages, 1)), 'CONTRAST_LOW'), false, 'form: the shipped presets read well');

// a pasted import beats a theme preset chosen in the same save
$app  = $formApp();
$data = (object) ['element' => 'fgadmincustom', 'folder' => 'system', 'params' => ['theme_preset' => 'dark', 'import_json' => json_encode(['_schema' => 'fgadmincustom/1', 'login_card_bg' => '#123456'])]];
$plugin($app, [])->prepareAdminForm($form($data));
$eq([$data->params['login_card_bg'] ?? null, $data->params['theme_preset'] ?? null], ['#123456', ''], 'form: import wins over the preset, and the preset is cleared');

// another administrator template: the form says the plugin does nothing there
$app  = new FakeApp('administrator', false, ['option' => 'com_plugins'], 'othertemplate');
$data = (object) ['element' => 'fgadmincustom', 'folder' => 'system', 'params' => []];
$plugin($app, [])->prepareAdminForm($form($data));
$eq($app->messages, [['notice', 'PLG_SYSTEM_FGADMINCUSTOM_NOT_ATUM']], 'form: notice when the administrator template is not Atum');
$app  = $formApp();
$data = (object) ['element' => 'fgadmincustom', 'folder' => 'system', 'params' => []];
$plugin($app, [])->prepareAdminForm($form($data));
$eq($app->messages, [], 'form: no notice on Atum');

// import of this plugin's own JSON (custom JS is never taken)
$app  = $formApp();
$data = (object) ['element' => 'fgadmincustom', 'folder' => 'system', 'params' => ['import_json' => json_encode([
    '_schema' => 'fgadmincustom/1', 'brand_color' => '#112233', 'ctrl_radius' => '7', 'card_radius' => '999', 'login_custom_js' => 'steal()', 'login_custom_css' => 'body{display:none}',
])]];
$plugin($app, [])->prepareAdminForm($form($data));
$eq([$data->params['brand_color'], $data->params['ctrl_radius'], $data->params['import_json']], ['#112233', 7, ''], 'import: valid values applied, field cleared');
$eq(array_key_exists('card_radius', $data->params) && $data->params['card_radius'] === 999, false, 'import: invalid value not applied');
$eq(array_key_exists('login_custom_js', $data->params) || array_key_exists('login_custom_css', $data->params), false, 'import: custom JS and CSS not applied');
$types = array_column($app->messages, 1);
$eq(\in_array('PLG_SYSTEM_FGADMINCUSTOM_IMPORT_CODE_SKIPPED|login_custom_js, login_custom_css', $types, true) && \in_array('PLG_SYSTEM_FGADMINCUSTOM_IMPORT_APPLIED', $types, true), true, 'import: user is told what happened');
$eq(str_contains(implode(' ', $types), 'IMPORT_SKIPPED|card_radius'), true, 'import: rejected keys are listed');

// import of an export of the old login plugin
$app  = $formApp();
$old  = ['brand_color' => '#1c3d5c', 'bg_type' => 'color', 'bg_color' => '#101010', 'logo' => 'images/l.png', 'hide_generator' => '1', 'use_page_style' => '0', 'custom_js' => 'steal()', 'custom_css' => 'body{display:none}', 'ctrl_radius' => '6'];
$data = (object) ['element' => 'fgadmincustom', 'folder' => 'system', 'params' => new Registry(['import_json' => json_encode($old)])];
$plugin($app, [])->prepareAdminForm($form($data));
$p = $data->params;
$eq([$p->get('login_bg_type'), $p->get('login_bg_color'), $p->get('login_logo'), $p->get('brand_color'), $p->get('login_custom_js', 'none')], ['color', '#101010', 'images/l.png', '#1c3d5c', 'none'], 'legacy import: login export converted, custom JS dropped');
$eq([$p->get('login_custom_css', 'none'), \in_array('PLG_SYSTEM_FGADMINCUSTOM_IMPORT_CODE_SKIPPED|login_custom_js, login_custom_css', array_column($app->messages, 1), true)], ['none', true], 'legacy import: the custom CSS of an old export is dropped too, and named');
$eq(\in_array('PLG_SYSTEM_FGADMINCUSTOM_IMPORT_LEGACY', array_column($app->messages, 1), true), true, 'legacy import: user is told');
$eq($p->get('login_enabled', 'untouched'), 'untouched', 'legacy import: scope switches untouched');

// invalid JSON
$app  = $formApp();
$data = (object) ['element' => 'fgadmincustom', 'folder' => 'system', 'params' => '{"import_json":"not json"}'];
$plugin($app, [])->prepareAdminForm($form($data));
$eq(array_column($app->messages, 1), ['PLG_SYSTEM_FGADMINCUSTOM_IMPORT_INVALID_JSON'], 'import: invalid JSON is reported');
$eq(\is_string($data->params) && json_decode($data->params, true)['import_json'] === '', true, 'import: JSON-string shape preserved, field cleared');

// theme preset: one choice sets the login page and the administrator
$app  = $formApp();
$data = (object) ['element' => 'fgadmincustom', 'folder' => 'system', 'params' => ['theme_preset' => 'corporate_blue', 'brand_color' => '#abcdef', 'admin_logo' => 'images/keep.png', 'login_footer_text' => 'keep', 'login_hide_sidebar' => '1']];
$plugin($app, [])->prepareAdminForm($form($data));
$eq([$data->params['login_bg_type'], $data->params['login_btn_bg'], $data->params['theme_preset']], ['gradient', '#1c3d5c', ''], 'preset: login colors set, trigger reset');
$eq([$data->params['brand_color'], $data->params['admin_header_color'], $data->params['admin_sidebar_follow'], $data->params['admin_sidebar_color'], $data->params['card_radius']], ['#2a69b8', '#1c3d5c', 0, '#0e1e2e', 8], 'preset: the administrator gets brand, header, sidebar and card radius too');
$eq([$data->params['admin_logo'], $data->params['login_footer_text'], $data->params['login_hide_sidebar']], ['images/keep.png', 'keep', '1'], 'preset: logos, footer and switches are not touched');
$eq(\in_array('PLG_SYSTEM_FGADMINCUSTOM_PRESET_APPLIED', array_column($app->messages, 1), true), true, 'preset: user is told');

$app  = $formApp();
$data = (object) ['element' => 'fgadmincustom', 'folder' => 'system', 'params' => ['theme_preset' => 'reset', 'login_brand_color' => '#123456', 'brand_color' => '#123456', 'admin_header_color' => '#222222', 'admin_sidebar_follow' => 0, 'admin_sidebar_color' => '#111111', 'admin_page_bg' => '#eeeeee', 'card_radius' => '9']];
$plugin($app, [])->prepareAdminForm($form($data));
$eq([$data->params['login_brand_color'], $data->params['login_bg_type']], ['', 'none'], 'preset reset clears the login overrides');
$eq([$data->params['brand_color'], $data->params['admin_header_color'], $data->params['admin_sidebar_follow'], $data->params['admin_sidebar_color'], $data->params['admin_page_bg'], $data->params['card_radius']], ['', '', 1, '', '', ''], 'preset reset hands the administrator back to Atum (sidebar follows the header again)');

// an unknown preset name changes nothing but is cleared
$app  = $formApp();
$data = (object) ['element' => 'fgadmincustom', 'folder' => 'system', 'params' => ['theme_preset' => 'nope', 'brand_color' => '#abcdef']];
$plugin($app, [])->prepareAdminForm($form($data));
$eq([$data->params['theme_preset'], $data->params['brand_color'], \in_array('PLG_SYSTEM_FGADMINCUSTOM_PRESET_APPLIED', array_column($app->messages, 1), true)], ['', '#abcdef', false], 'preset: an unknown name changes nothing');

// the old trigger name never ends up in an export
$app  = $formApp();
$data = (object) ['element' => 'fgadmincustom', 'folder' => 'system', 'params' => ['login_theme_preset' => '', 'theme_preset' => '', 'brand_color' => '#abcdef']];
$plugin($app, [])->prepareAdminForm($form($data));
$eq([str_contains($data->params['export_json'], 'theme_preset')], [false], 'export: neither trigger name is exported');

// a form handler that fails must not break the page
$brokenData = new class () {
    public function __get($n)
    {
        throw new \RuntimeException('boom');
    }
};
$thrown = null;

try {
    $plugin($formApp(), [])->prepareAdminForm($form($brokenData));
} catch (\Throwable $e) {
    $thrown = $e;
}

$eq($thrown, null, 'form: an unexpected data shape never breaks the page');

// ------------------------------------------- custom CSS / JS: Super Users only
use Joomla\Database\FakeParamsDb;

$msgTypes = static fn (FakeApp $a): array => array_map(static fn (array $m): string => $m[0] . ':' . $m[1], $a->messages);
$saveEvent = static function (object $table, string $context = 'com_plugins.plugin'): Event {
    return new Event('onExtensionBeforeSave', ['context' => $context, 'subject' => $table, 'isNew' => false, 'data' => []]);
};
$row = static fn (string $params): object => new class ($params) {
    public string $element = 'fgadmincustom';
    public string $folder  = 'system';
    public int $extension_id = 77;
    public string $error = '';

    public function __construct(public string $params)
    {
    }

    public function setError(string $e): void
    {
        $this->error = $e;
    }
};
$stored = json_encode(['brand_color' => '#111111', 'login_custom_js' => 'safe()', 'login_custom_css' => 'a{b:c}']);

// the form: a Super User edits, anybody else sees read-only fields and a notice
$app = $formApp();
$f   = $form((object) ['element' => 'fgadmincustom', 'folder' => 'system', 'params' => []]);
$plugin($app, [])->prepareAdminForm($f);
$eq([$f->getArgument('form')->attributes, array_filter($msgTypes($app), static fn (string $m): bool => str_contains($m, 'CUSTOM_CODE'))], [[], []], 'custom code: a Super User gets editable fields and no notice');

$app = $formApp();
$app->superUser = false;
$f = $form((object) ['element' => 'fgadmincustom', 'folder' => 'system', 'params' => []]);
$plugin($app, [])->prepareAdminForm($f);
$eq($f->getArgument('form')->attributes, ['params.login_custom_css.readonly' => 'true', 'params.login_custom_js.readonly' => 'true'], 'custom code: another administrator gets both fields read-only');
$eq(in_array('notice:PLG_SYSTEM_FGADMINCUSTOM_CUSTOM_CODE_SUPER_ONLY', $msgTypes($app), true), true, 'custom code: ... and a notice');

// the save: a Super User's values pass untouched
$app = $formApp();
FakeParamsDb::$params = $stored;
FakeParamsDb::$queries = 0;
$mine = json_encode(['brand_color' => '#222222', 'login_custom_js' => 'mine()']);
$t = $row($mine);
$plugin($app, [])->guardCustomCode($saveEvent($t));
$eq([$t->params, FakeParamsDb::$queries, $app->messages], [$mine, 0, []], 'custom code save: a Super User keeps what was posted (and the database is not even asked)');

// ... another administrator's changes of the code are undone, the rest is kept
$app = $formApp();
$app->superUser = false;
$evil = json_encode(['brand_color' => '#222222', 'login_custom_js' => 'steal()', 'login_custom_css' => 'x{y:z}']);
$t  = $row($evil);
$ev = $saveEvent($t);
$plugin($app, [])->guardCustomCode($ev);
$after = json_decode($t->params, true);
$eq([$after['brand_color'], $after['login_custom_js'], $after['login_custom_css'], $ev->results, $t->error], ['#222222', 'safe()', 'a{b:c}', [], ''], 'custom code save: posted code replaced by the stored one, other settings kept');
$eq($msgTypes($app), ['warning:PLG_SYSTEM_FGADMINCUSTOM_CUSTOM_CODE_REVERTED'], 'custom code save: the user is told');

// ... a request that leaves the fields out cannot delete the code either
$app = $formApp();
$app->superUser = false;
$t = $row(json_encode(['brand_color' => '#333333']));
$plugin($app, [])->guardCustomCode($saveEvent($t));
$after = json_decode($t->params, true);
$eq([$after['login_custom_js'] ?? null, $after['login_custom_css'] ?? null], ['safe()', 'a{b:c}'], 'custom code save: omitting the fields does not delete the code');

// ... the unchanged read-only fields (browsers send CRLF) cause no warning
$app = $formApp();
$app->superUser = false;
FakeParamsDb::$params = json_encode(['login_custom_js' => "a();\nb();"]);
$t = $row(json_encode(['login_custom_js' => "a();\r\nb();"]));
$plugin($app, [])->guardCustomCode($saveEvent($t));
$eq([json_decode($t->params, true)['login_custom_js'], $app->messages], ["a();\nb();", []], 'custom code save: a read-only field posted back with CRLF is not a change');

// ... other plugins and other contexts are not touched
$app = $formApp();
$app->superUser = false;
$other = $row($evil);
$other->element = 'somethingelse';
$plugin($app, [])->guardCustomCode($saveEvent($other));
$eq($other->params, $evil, 'custom code save: another plugin is left alone');
$t = $row($evil);
$plugin($app, [])->guardCustomCode($saveEvent($t, 'com_content.article'));
$eq($t->params, $evil, 'custom code save: another context is left alone');

// ... if the stored values cannot be read, the save is refused instead of letting the code through
$app = $formApp();
$app->superUser = false;
FakeParamsDb::$broken = true;
Log::$entries = [];
$t  = $row($evil);
$ev = $saveEvent($t);
$plugin($app, [])->guardCustomCode($ev);
FakeParamsDb::$broken = false;
$eq([$ev->results, $t->error, count(Log::$entries) >= 1], [[false], 'PLG_SYSTEM_FGADMINCUSTOM_CUSTOM_CODE_CHECK_FAILED', true], 'custom code save: the check fails closed (save refused, logged)');
Log::$entries = [];

// ... a guest has no identity rights at all
FakeParamsDb::$params = $stored;
$app = $formApp();
$app->guest     = true;
$app->superUser = false;
$t = $row($evil);
$plugin($app, [])->guardCustomCode($saveEvent($t));
$eq(json_decode($t->params, true)['login_custom_js'], 'safe()', 'custom code save: a user without the right is restricted whoever they are');

// ---------------------------------------------------------- menu by group
$mkItem = static function (string $link, string $title = 'T', string $type = 'component') {
    return new class ($link, $title, $type) {
        public Registry $p;

        public function __construct(public string $link, public string $title, public string $type)
        {
            $this->p = new Registry();
        }

        public function getParams(): Registry
        {
            return $this->p;
        }
    };
};
$menuRules = ['menu_rules' => ['r0' => ['groups' => ['7'], 'hide' => ['index.php?option=com_users&view=users', 'section:MOD_MENU_MENUS']]]];
$shown = static function (array $items): array {
    return array_map(static fn ($i) => (int) $i->p->get('menu_show', 1), $items);
};
$filter = static function (FakeApp $app, string $context = 'com_menus.administrator.module', array $params = []) use ($plugin, $mkItem, $menuRules, $shown, $run) {
    $items = [$mkItem('index.php?option=com_users&view=users'), $mkItem('index.php?option=com_content&view=articles'), $mkItem('#', 'MOD_MENU_MENUS', 'container')];
    $p     = $plugin($app, $params + $menuRules + ['admin_enabled' => '0']);
    $p->early(new Event('onAfterRoute'));
    $p->announce(new Event('onAfterDispatch'));
    $p->filterMenu(new Event('onPreprocessMenuItems', ['context' => $context, 'subject' => $items, 'params' => null, 'enabled' => false]));

    return $shown($items);
};
use Joomla\CMS\Access\Access;
use Joomla\CMS\Session\Session;

Access::$groups = [7];
$app = new FakeApp('administrator', false, ['option' => 'com_content'], 'atum', $adminHtml);
$app->superUser = false;
$eq($filter($app), [0, 1, 0], 'menu: a member of the group does not see the hidden pages and sections');
$eq($filter($app, 'administrator.module.mod_submenu'), [0, 1, 0], 'menu: the System dashboard is filtered too');
$eq($filter($app, 'something.else'), [1, 1, 1], 'menu: other contexts are left alone');
Access::$groups = [2];
$eq($filter($app), [1, 1, 1], 'menu: a user of a group without a rule sees everything');
Access::$groups = [2, 7];
$eq($filter($app), [0, 1, 0], 'menu: an extra group without a rule does not undo the rule');
Access::$groups = [7];

$app            = new FakeApp('administrator', false, ['option' => 'com_content'], 'atum', $adminHtml);
$app->superUser = true;
$eq($filter($app), [1, 1, 1], 'menu: a Super User sees everything');

$app            = new FakeApp('administrator', true, ['option' => 'com_login'], 'atum', $loginHtml);
$app->superUser = false;
$eq($filter($app), [1, 1, 1], 'menu: a guest (login page) is not filtered');

$app            = new FakeApp('administrator', false, ['option' => 'com_content', 'fgac' => 'off'], 'atum', $adminHtml);
$app->superUser = false;
$eq($filter($app), [1, 1, 1], 'menu: safe mode (?fgac=off) shows everything');

$app            = new FakeApp('administrator', false, ['option' => 'com_content'], 'atum', $adminHtml);
$app->superUser = false;
$eq($filter($app, 'com_menus.administrator.module', ['menu_rules' => 'junk']), [1, 1, 1], 'menu: broken settings hide nothing');

// the dashboard icons are hidden by CSS, also when the look of the administrator is switched off
$app            = new FakeApp('administrator', false, ['option' => 'com_cpanel'], 'atum', $adminHtml);
$app->superUser = false;
$p              = $plugin($app, $menuRules + ['admin_enabled' => '0']);
$run($p);
$eq(array_keys($app->doc->wa->styles), ['plg.system.fgadmincustom.menurules'], 'icons: only the menu rules style, with the look switched off');
$eq(str_contains($app->doc->wa->styles['plg.system.fgadmincustom.menurules'], 'option=com_users&view=users'), true, 'icons: the hidden page is in the CSS');
$app            = new FakeApp('administrator', false, ['option' => 'com_cpanel'], 'atum', $adminHtml);
$app->superUser = true;
$run($plugin($app, $menuRules + ['admin_enabled' => '0']));
$eq($app->doc->wa->styles, [], 'icons: a Super User gets no CSS');

// preview: only a Super User, only with a token
$previewState = 'plg_system_fgadmincustom.preview';
$app            = new FakeApp('administrator', false, ['option' => 'com_cpanel', 'fgac_preview' => '7'], 'atum', $adminHtml);
$app->superUser = true;
Session::$valid = true;
$plugin($app, $menuRules)->early(new Event('onAfterRoute'));
$eq($app->state[$previewState] ?? null, 7, 'preview: a Super User with a token starts it');
$app->query = ['option' => 'com_cpanel', 'fgac_preview' => '0'];
$plugin($app, $menuRules)->early(new Event('onAfterRoute'));
$eq($app->state[$previewState] ?? null, 0, 'preview: 0 ends it');
$app->state = [];
$app->query = ['option' => 'com_cpanel', 'fgac_preview' => '7'];
Session::$valid = false;
$plugin($app, $menuRules)->early(new Event('onAfterRoute'));
$eq($app->state[$previewState] ?? null, null, 'preview: without a valid token nothing happens');
Session::$valid = true;
$app->superUser = false;
$plugin($app, $menuRules)->early(new Event('onAfterRoute'));
$eq($app->state[$previewState] ?? null, null, 'preview: a user who is not a Super User cannot start it');
$app->query = ['option' => 'com_cpanel', 'fgac_preview' => '-3'];
$app->superUser = true;
$plugin($app, $menuRules)->early(new Event('onAfterRoute'));
$eq($app->state[$previewState] ?? null, 0, 'preview: a negative group counts as none');

// a Super User in a preview sees what the group sees
$app            = new FakeApp('administrator', false, ['option' => 'com_content'], 'atum', $adminHtml);
$app->superUser = true;
$app->state[$previewState] = 7;
$eq($filter($app), [0, 1, 0], 'preview: the Super User sees the menu of the group');
$app            = new FakeApp('administrator', false, ['option' => 'com_content'], 'atum', $adminHtml);
$app->superUser = false;
$app->state[$previewState] = 7;
Access::$groups = [2];
$eq($filter($app), [1, 1, 1], 'preview: a stored preview does nothing for a user who is not a Super User');

// dashboard panels
$mod = static fn (int $id, string $position, string $title = 'M') => (object) ['id' => $id, 'position' => $position, 'title' => $title];
$modsFor = static function (FakeApp $app, array $hide, array $list) use ($plugin) {
    $p = $plugin($app, ['menu_rules' => ['r' => ['groups' => ['7'], 'hide' => $hide]], 'admin_enabled' => '0']);
    $p->early(new Event('onAfterRoute'));
    $p->announce(new Event('onAfterDispatch'));
    $e = new Event('onAfterCleanModuleList', ['modules' => $list]);
    $p->filterModules($e);

    return array_map(static fn ($m) => $m->id, array_values($e->getArgument('modules')));
};
$list = [$mod(9, 'icon'), $mod(10, 'cpanel'), $mod(96, 'cpanel-content'), $mod(5, 'menu'), $mod(6, 'status')];
Access::$groups = [7];
$app = new FakeApp('administrator', false, ['option' => 'com_cpanel'], 'atum', $adminHtml);
$app->superUser = false;
$eq($modsFor($app, ['module:9', 'module:96'], $list), [10, 5, 6], 'panels: the hidden dashboard panels are taken out of the list');
$eq($modsFor($app, ['module:5', 'module:6'], $list), [9, 10, 96, 5, 6], 'panels: a module outside the dashboards is never hidden (menu, status bar)');
$eq($modsFor($app, ['section:MOD_MENU_MENUS'], $list), [9, 10, 96, 5, 6], 'panels: no panel rule, nothing taken out');
$eq($modsFor($app, ['module:9'], []), [], 'panels: an empty list stays empty');
Access::$groups = [2];
$eq($modsFor($app, ['module:9'], $list), [9, 10, 96, 5, 6], 'panels: a user of a group without a rule sees all panels');
Access::$groups = [7];
$app->superUser = true;
$eq($modsFor($app, ['module:9'], $list), [9, 10, 96, 5, 6], 'panels: a Super User sees all panels');
$app->state['plg_system_fgadmincustom.preview'] = 7;
$eq($modsFor($app, ['module:9'], $list), [10, 96, 5, 6], 'panels: a Super User in a preview sees what the group sees');
$app           = new FakeApp('site', false, ['option' => 'com_content'], 'cassiopeia', '');
$app->superUser = false;
$eq($modsFor($app, ['module:9'], $list), [9, 10, 96, 5, 6], 'panels: the site is never filtered');
$app            = new FakeApp('administrator', false, ['option' => 'com_cpanel', 'fgac' => 'off'], 'atum', $adminHtml);
$app->superUser = false;
$eq($modsFor($app, ['module:9'], $list), [9, 10, 96, 5, 6], 'panels: safe mode shows all panels');
$eq(array_keys(AdminCustom::getSubscribedEvents()), ['onAfterRoute', 'onAfterDispatch', 'onPreprocessMenuItems', 'onAfterCleanModuleList', 'onGetIcons', 'onBeforeCompileHead', 'onAfterRender', 'onContentPrepareForm', 'onExtensionBeforeSave'], 'subscribed events include the module list');

// the panels of the dashboard are loaded before onAfterDispatch: the first request of a preview / of ?fgac=off must count already
$app            = new FakeApp('administrator', false, ['option' => 'com_cpanel', 'fgac_preview' => '7'], 'atum', $adminHtml);
$app->superUser = true;
Access::$groups = [7];
$p = $plugin($app, ['menu_rules' => ['r' => ['groups' => ['7'], 'hide' => ['module:9']]], 'admin_enabled' => '0']);
$p->early(new Event('onAfterRoute'));
$e = new Event('onAfterCleanModuleList', ['modules' => [$mod(9, 'icon'), $mod(10, 'cpanel')]]);
$p->filterModules($e);
$eq(array_map(static fn ($m) => $m->id, array_values($e->getArgument('modules'))), [10], 'first request of a preview: the panel is already gone (before onAfterDispatch)');
$app->query = ['option' => 'com_cpanel', 'fgac_preview' => '0'];
$p = $plugin($app, ['menu_rules' => ['r' => ['groups' => ['7'], 'hide' => ['module:9']]], 'admin_enabled' => '0']);
$p->early(new Event('onAfterRoute'));
$e = new Event('onAfterCleanModuleList', ['modules' => [$mod(9, 'icon'), $mod(10, 'cpanel')]]);
$p->filterModules($e);
$eq(array_map(static fn ($m) => $m->id, array_values($e->getArgument('modules'))), [9, 10], 'first request after the preview ends: everything is back');
$app            = new FakeApp('administrator', false, ['option' => 'com_cpanel', 'fgac' => 'off'], 'atum', $adminHtml);
$app->superUser = false;
$p = $plugin($app, ['menu_rules' => ['r' => ['groups' => ['7'], 'hide' => ['module:9']]], 'admin_enabled' => '0']);
$p->early(new Event('onAfterRoute'));
$e = new Event('onAfterCleanModuleList', ['modules' => [$mod(9, 'icon')]]);
$p->filterModules($e);
$eq(\count($e->getArgument('modules')), 1, 'first request with ?fgac=off: nothing is hidden');

// the icon in the "3rd Party" panel of the dashboard
\Joomla\CMS\Plugin\PluginHelper::$plugin = (object) ['id' => 258];
$icons = static function (FakeApp $app, string $context = 'mod_quickicon', array $params = []) use ($plugin) {
    // like Joomla's QuickIconsEvent: the context is read with getContext(), it is not an argument
    $e = new class ('onGetIcons', [], $context) extends Event {
        public function __construct(string $name, array $args, private string $ctx)
        {
            parent::__construct($name, $args);
        }

        public function getContext(): string
        {
            return $this->ctx;
        }
    };
    $plugin($app, $params)->addDashboardIcon($e);

    return $e->getArgument('result', []);
};
$app            = new FakeApp('administrator', false, ['option' => 'com_cpanel'], 'atum', $adminHtml);
$app->superUser = true;
$r              = $icons($app);
$eq(\count($r), 1, 'icon: a Super User gets it');
$i = $r[0][0] ?? [];
$eq([$i['link'] ?? null, $i['image'] ?? null, $i['id'] ?? null, $i['access'] ?? null], ['index.php?option=com_plugins&task=plugin.edit&extension_id=258', 'icon-palette', 'plg_system_fgadmincustom_quickicon', ['core.admin']], 'icon: link to the settings, own id, Super Users only');
$eq($icons($app, 'mod_quickicon', ['admin_dashboard_icon' => '0']), [], 'icon: switched off in the settings');
$eq(\count($icons($app, 'mod_quickicon', ['admin_dashboard_icon' => '1'])), 1, 'icon: switched on explicitly');
$eq($icons($app, 'site_quickicon'), [], 'icon: other panels do not get it');
$eq($icons($app, 'update_quickicon'), [], 'icon: the Notifications panel does not get it');
$app->superUser = false;
$eq($icons($app), [], 'icon: not for a user who is not a Super User');
$guest = new FakeApp('administrator', true, ['option' => 'com_login'], 'atum', $loginHtml);
$eq($icons($guest), [], 'icon: not for a guest');
$site = new FakeApp('site', false, ['option' => 'com_content'], 'cassiopeia', '');
$site->superUser = true;
$eq($icons($site), [], 'icon: not on the site');
$app            = new FakeApp('administrator', false, ['option' => 'com_cpanel'], 'atum', $adminHtml);
$app->superUser = true;
$app->state['plg_system_fgadmincustom.preview'] = 7;
$eq($icons($app), [], 'icon: not shown in a preview of a group');
$app->state = [];
\Joomla\CMS\Plugin\PluginHelper::$plugin = null;
$eq($icons($app), [], 'icon: nothing when the plugin id is unknown');

// the preset that was applied is remembered (for the status line), and is not exported
$app  = $formApp();
$data = (object) ['element' => 'fgadmincustom', 'folder' => 'system', 'params' => ['theme_preset' => 'lagoon']];
$plugin($app, [])->prepareAdminForm($form($data));
$eq($data->params['theme_preset_applied'] ?? null, 'lagoon', 'preset: the applied preset is remembered');
$data = (object) ['element' => 'fgadmincustom', 'folder' => 'system', 'params' => ['theme_preset' => '', 'theme_preset_applied' => 'lagoon', 'brand_color' => '#123456']];
$plugin($app, [])->prepareAdminForm($form($data));
$eq($data->params['theme_preset_applied'] ?? null, 'lagoon', 'preset: later saves keep the remembered preset');
$eq(array_key_exists('theme_preset_applied', json_decode($data->params['export_json'], true)), false, 'preset: the remembered preset is not exported');
$data = (object) ['element' => 'fgadmincustom', 'folder' => 'system', 'params' => ['theme_preset' => 'nope', 'theme_preset_applied' => 'lagoon']];
$plugin($app, [])->prepareAdminForm($form($data));
$eq($data->params['theme_preset_applied'] ?? null, 'lagoon', 'preset: an unknown name does not replace the remembered one');
$data = (object) ['element' => 'fgadmincustom', 'folder' => 'system', 'params' => ['theme_preset' => 'reset', 'theme_preset_applied' => 'lagoon']];
$plugin($app, [])->prepareAdminForm($form($data));
$eq($data->params['theme_preset_applied'] ?? null, 'reset', 'preset: Default is remembered too');

echo $fail === 0 ? "OK: $n extension assertions passed\n" : "$fail of $n FAILED\n";
exit($fail === 0 ? 0 : 1);
