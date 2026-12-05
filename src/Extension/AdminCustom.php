<?php

/**
 * @package     plg_system_fgadmincustom
 * @version     1.4.2
 * @license     GNU General Public License version 2 or later
 *
 * Visual customization of the Joomla administrator (Atum template, Joomla 5/6)
 * in two contexts that share one brand: the login page and the logged-in
 * administrator.
 *
 * The plugin class only decides which context a request belongs to and wires
 * the events; the CSS and HTML work is done by the helpers in Login/ and
 * Admin/. Every handler is wrapped so that no error in one context can ever
 * break a page, least of all the login page.
 */

declare(strict_types=1);

namespace FG\Plugin\System\AdminCustom\Extension;

use FG\Plugin\System\AdminCustom\Admin\CssBuilder as AdminCssBuilder;
use FG\Plugin\System\AdminCustom\Admin\LogoReplacer;
use FG\Plugin\System\AdminCustom\Admin\MenuFilter;
use FG\Plugin\System\AdminCustom\Admin\MenuScript;
use FG\Plugin\System\AdminCustom\Helper\ContrastCheck;
use FG\Plugin\System\AdminCustom\Helper\CustomCodeGuard;
use FG\Plugin\System\AdminCustom\Helper\FooterSanitizer;
use FG\Plugin\System\AdminCustom\Helper\ImportExport;
use FG\Plugin\System\AdminCustom\Helper\LegacyMapper;
use FG\Plugin\System\AdminCustom\Helper\MediaUrl;
use FG\Plugin\System\AdminCustom\Helper\MenuRules;
use FG\Plugin\System\AdminCustom\Helper\Schema;
use FG\Plugin\System\AdminCustom\Helper\SettingsSanitizer;
use FG\Plugin\System\AdminCustom\Helper\StyleContext;
use FG\Plugin\System\AdminCustom\Helper\ThemePresets;
use FG\Plugin\System\AdminCustom\Login\BodyModifier;
use FG\Plugin\System\AdminCustom\Login\CssBuilder as LoginCssBuilder;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Session\Session;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Event\Event;
use Joomla\Event\SubscriberInterface;

\defined('_JEXEC') or die;

final class AdminCustom extends CMSPlugin implements SubscriberInterface
{
    /** Shown in the generated CSS comment. */
    public const VERSION = '1.4.2';

    /** Value of the "schema" marker in the settings export. */
    public const EXPORT_SCHEMA = 'fgadmincustom/1';

    private const CONTEXT_LOGIN = 'login';
    private const CONTEXT_ADMIN = 'admin';

    /** Session key of the recovery switch of the logged-in administrator. */
    private const SAFE_STATE = 'plg_system_fgadmincustom.safe';

    /** Session key: elements of the replaced plugins the administrator was already warned about. */
    private const WARNED_STATE = 'plg_system_fgadmincustom.warned';

    /** @var string[] Replaced plugins already warned about in THIS request (the form and the page hook both warn). */
    private array $warnedNow = [];

    /** Elements of the plugins this one replaces; both together with this one would style everything twice. */
    private const REPLACED_PLUGINS = [
        'fgadminlogincustom' => 'System - FG Admin Login Customizer',
        'fgadminpagecustom'  => 'System - FG Admin Page Customizer',
    ];

    /**
     * @return array<string, string>
     */
    public static function getSubscribedEvents(): array
    {
        return [
            'onAfterRoute'         => 'early',
            'onAfterDispatch'      => 'announce',
            'onPreprocessMenuItems' => 'filterMenu',
            'onAfterCleanModuleList' => 'filterModules',
            'onGetIcons'           => 'addDashboardIcon',
            'onBeforeCompileHead'  => 'injectAssets',
            'onAfterRender'        => 'modifyBody',
            'onContentPrepareForm' => 'prepareAdminForm',
            'onExtensionBeforeSave' => 'guardCustomCode',
        ];
    }

    // ----------------------------------------------------------------------
    // Context
    // ----------------------------------------------------------------------

    /**
     * Which context the current request belongs to: the login page (guest on
     * com_login), a normal logged-in Atum administrator page (not an
     * iframe/popup view), or null (not ours: frontend, other templates ...).
     */
    private function context(): ?string
    {
        $app = $this->getApplication();

        if (!$app instanceof CMSApplicationInterface || !$app->isClient('administrator')) {
            return null;
        }

        $identity = $app->getIdentity();

        if ($identity === null || $identity->guest) {
            $option = $app->getInput()->getCmd('option', '');

            // The login rules are written against the Atum login page and do nothing useful elsewhere.
            return ($option === '' || $option === 'com_login') && $this->adminTemplate($app) !== null ? self::CONTEXT_LOGIN : null;
        }

        if ($app->getInput()->getCmd('tmpl', '') === 'component') {
            return null;
        }

        return $this->adminTemplate($app) !== null ? self::CONTEXT_ADMIN : null;
    }

    /**
     * Name of the administrator template when it is Atum or a child template of
     * Atum (what this plugin is written for), otherwise null.
     */
    private function adminTemplate(CMSApplicationInterface $app): ?string
    {
        try {
            $template = $app->getTemplate(true);
            $names    = [(string) ($template->template ?? ''), (string) ($template->parent ?? '')];
        } catch (\Throwable $e) {
            return null;
        }

        return \in_array('atum', $names, true) ? $names[0] : null;
    }

    /**
     * Recovery switch, one parameter for both contexts.
     *
     * Login page: /administrator?fgac=off skips every customization for that
     * one request (a guest has nothing worth keeping state for).
     *
     * Logged-in administrator: ?fgac=off switches it off for the rest of the
     * session, ?fgac=on switches it back on - the state lives in the session
     * so that it survives the click from the plugin list to the plugin's own
     * settings. Nothing is ever saved.
     */
    private function isSafeMode(string $context, bool $announce = false): bool
    {
        $app   = $this->getApplication();
        $param = $app->getInput()->getCmd('fgac', '');

        if ($context === self::CONTEXT_LOGIN) {
            return $param === 'off';
        }

        if ($param === 'off' || $param === 'on') {
            $app->setUserState(self::SAFE_STATE, $param === 'off' ? 1 : 0);

            if ($announce && $param === 'off') {
                $this->loadLanguage();
                $app->enqueueMessage(Text::_('PLG_SYSTEM_FGADMINCUSTOM_SAFE_MODE_ACTIVE'), 'warning');
            }
        }

        return (int) $app->getUserState(self::SAFE_STATE, 0) === 1;
    }

    /**
     * Whether a context is switched on in the settings and not in safe mode.
     */
    private function isActive(string $context, bool $announce = false): bool
    {
        $switch = $context === self::CONTEXT_LOGIN ? 'login_enabled' : 'admin_enabled';

        return (int) $this->params->get($switch, 1) === 1 && !$this->isSafeMode($context, $announce);
    }

    /**
     * Errors in the customization must never break a page. They are written to
     * the Joomla log (category plg_system_fgadmincustom) and otherwise ignored.
     */
    private function fail(\Throwable $e): void
    {
        try {
            Log::add($e->getMessage() . ' in ' . basename($e->getFile()) . ':' . $e->getLine(), Log::WARNING, 'plg_system_fgadmincustom');
        } catch (\Throwable $ignored) {
            // Nothing else to do.
        }
    }

    // ----------------------------------------------------------------------
    // Menu by user group
    // ----------------------------------------------------------------------

    private const PREVIEW_STATE = 'plg_system_fgadmincustom.preview';

    /** @var string[]|null pages hidden for the current user, worked out once per request */
    private ?array $hiddenPages = null;

    /**
     * The group whose menu a Super User is looking at (0 = none). Only a Super User may preview.
     */
    private function previewGroup(): int
    {
        $app  = $this->getApplication();
        $user = $app->getIdentity();

        if ($user === null || $user->guest || !$user->authorise('core.admin')) {
            return 0;
        }

        return (int) $app->getUserState(self::PREVIEW_STATE, 0);
    }

    /**
     * ?fgac_preview=<group id>&<token>=1 starts the preview, ?fgac_preview=0 ends it.
     */
    private function handlePreviewRequest(): void
    {
        $app   = $this->getApplication();
        $input = $app->getInput();

        if (!$app->isClient('administrator') || !$input->exists('fgac_preview')) {
            return;
        }

        $user = $app->getIdentity();

        if ($user === null || $user->guest || !$user->authorise('core.admin') || !Session::checkToken('get')) {
            return;
        }

        $group = $input->getInt('fgac_preview', 0);
        $app->setUserState(self::PREVIEW_STATE, max(0, $group));
        $this->hiddenPages = null;
    }

    /**
     * Pages hidden from the current user by the rules of the settings. A Super User sees everything
     * (unless previewing a group), safe mode (?fgac=off) switches the rules off too.
     *
     * @return string[]
     */
    private function hiddenForUser(): array
    {
        if ($this->hiddenPages !== null) {
            return $this->hiddenPages;
        }

        $this->hiddenPages = [];
        $app               = $this->getApplication();

        try {
            $user = $app instanceof CMSApplicationInterface && $app->isClient('administrator') ? $app->getIdentity() : null;

            if ($user === null || $user->guest || (int) $app->getUserState(self::SAFE_STATE, 0) === 1) {
                return $this->hiddenPages;
            }

            $rules = MenuRules::parse($this->params->get('menu_rules'));

            if ($rules === []) {
                return $this->hiddenPages;
            }

            $preview = $this->previewGroup();

            if ($preview > 0) {
                $groups = [$preview];
            } elseif ($user->authorise('core.admin')) {
                return $this->hiddenPages;
            } else {
                $groups = array_map('intval', \Joomla\CMS\Access\Access::getGroupsByUser((int) $user->id, false));
            }

            $this->hiddenPages = MenuRules::hiddenFor($rules, $groups);
        } catch (\Throwable $e) {
            $this->fail($e);
        }

        return $this->hiddenPages;
    }

    /**
     * Joomla asks the plugins about the items of each level of the administrator menu; the pages the
     * user's group must not see get Joomla's own "do not show in menu" switch.
     */
    public function filterMenu(Event $event): void
    {
        try {
            if (!\in_array((string) $event->getArgument('context', ''), ['com_menus.administrator.module', 'administrator.module.mod_submenu'], true)) {
                return;
            }

            $hidden = $this->hiddenForUser();

            if ($hidden !== []) {
                MenuFilter::hide((array) $event->getArgument('subject', []), $hidden);
            }
        } catch (\Throwable $e) {
            $this->fail($e);
        }
    }

    /**
     * The icon of this plugin in the "3rd Party" panel of the dashboard, for Super Users only. It is
     * offered by this event on every request, so nothing is stored and an update has nothing to migrate.
     */
    public function addDashboardIcon(Event $event): void
    {
        try {
            $app = $this->getApplication();

            if (
                !$app instanceof CMSApplicationInterface || !$app->isClient('administrator')
                || (string) (method_exists($event, 'getContext') ? $event->getContext() : $event->getArgument('context', '')) !== 'mod_quickicon'
                || (int) $this->params->get('admin_dashboard_icon', 1) !== 1
            ) {
                return;
            }

            $user = $app->getIdentity();

            // A Super User only; in a preview he sees the dashboard of the group, which has no such icon.
            if ($user === null || $user->guest || !$user->authorise('core.admin') || $this->previewGroup() > 0) {
                return;
            }

            $self = PluginHelper::getPlugin('system', 'fgadmincustom');
            $id   = (int) ($self->id ?? 0);

            if ($id < 1) {
                return;
            }

            $this->loadLanguage();
            // Like the icons of Joomla's own plugins: the event's "result" argument holds a list of lists of icons.
            $result   = (array) $event->getArgument('result', []);
            $result[] = [[
                'link'   => 'index.php?option=com_plugins&task=plugin.edit&extension_id=' . $id,
                'image'  => 'icon-palette',
                'icon'   => '',
                'text'   => Text::_('PLG_SYSTEM_FGADMINCUSTOM_QUICKICON_TEXT'),
                'id'     => 'plg_system_fgadmincustom_quickicon',
                'group'  => 'MOD_QUICKICON',
                'access' => ['core.admin'],
            ]];
            $event->setArgument('result', $result);
        } catch (\Throwable $e) {
            $this->fail($e);
        }
    }

    /**
     * Takes the dashboard panels the user's group must not see out of the module list.
     */
    public function filterModules(Event $event): void
    {
        try {
            $app = $this->getApplication();

            if (!$app instanceof CMSApplicationInterface || !$app->isClient('administrator')) {
                return;
            }

            $ids = MenuRules::moduleIds($this->hiddenForUser());

            if ($ids === []) {
                return;
            }

            $set      = array_flip($ids);
            $modules  = (array) $event->getArgument('modules', []);
            $filtered = array_filter($modules, static fn ($m): bool => !(\is_object($m) && isset($set[(int) ($m->id ?? 0)]) && MenuRules::isDashboardPosition((string) ($m->position ?? ''))));

            if (\count($filtered) !== \count($modules)) {
                $event->setArgument('modules', $filtered);
            }
        } catch (\Throwable $e) {
            $this->fail($e);
        }
    }

    /**
     * Hides the dashboard icons of the hidden pages and adds the preview bar.
     */
    private function injectMenuRules(HtmlDocument $doc): void
    {
        $hidden = $this->hiddenForUser();
        $css    = MenuRules::quickIconCss($hidden);

        if ($css !== '') {
            $doc->getWebAssetManager()->addInlineStyle(
                '/* FG Admin Customizer ' . self::VERSION . " - menu by group */\n" . self::styleSafe($css),
                ['name' => 'plg.system.fgadmincustom.menurules']
            );
        }
    }

    /**
     * The bar that tells a Super User he is looking at the menu of a group, with the way back.
     */
    private function previewBar(string $body): string
    {
        $group = $this->previewGroup();

        if ($group <= 0 || !preg_match('/<body\b[^>]*>/i', $body, $m, PREG_OFFSET_CAPTURE)) {
            return $body;
        }

        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName('title'))
            ->from($db->quoteName('#__usergroups'))
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $group, ParameterType::INTEGER);
        $title = (string) $db->setQuery($query)->loadResult();

        $this->loadLanguage();
        $self = PluginHelper::getPlugin('system', 'fgadmincustom');
        $exit = htmlspecialchars(MenuRules::previewExitUrl((int) ($self->id ?? 0), Session::getFormToken()), ENT_QUOTES, 'UTF-8');
        $bar  = '<div style="position:fixed;z-index:99999;bottom:0;left:0;right:0;padding:.5rem 1rem;background:#b45309;color:#fff;text-align:center;font:600 14px/1.4 sans-serif">'
            . htmlspecialchars(Text::sprintf('PLG_SYSTEM_FGADMINCUSTOM_PREVIEW_BAR', $title !== '' ? $title : (string) $group), ENT_QUOTES, 'UTF-8')
            . ' <a href="' . $exit . '" style="color:#fff;text-decoration:underline;margin-inline-start:.75rem">'
            . htmlspecialchars(Text::_('PLG_SYSTEM_FGADMINCUSTOM_PREVIEW_EXIT'), ENT_QUOTES, 'UTF-8') . '</a></div>';
        $at = $m[0][1] + \strlen($m[0][0]);

        return substr($body, 0, $at) . $bar . substr($body, $at);
    }

    // ----------------------------------------------------------------------
    // Page output
    // ----------------------------------------------------------------------

    /**
     * Messages for the logged-in administrator. They have to be queued here:
     * Joomla renders the message area before the page head, so a message
     * queued in onBeforeCompileHead (where the CSS is added) is too late and
     * is never shown.
     */
    public function early(Event $event): void
    {
        try {
            $this->handlePreviewRequest();

            // The recovery switch has to count from the first request too: the dashboard panels are
            // loaded while the component runs, before onAfterDispatch.
            $app   = $this->getApplication();
            $param = $app instanceof CMSApplicationInterface && $app->isClient('administrator') ? $app->getInput()->getCmd('fgac', '') : '';

            if ($param === 'off' || $param === 'on') {
                $app->setUserState(self::SAFE_STATE, $param === 'off' ? 1 : 0);
            }

            $this->hiddenPages = null;
        } catch (\Throwable $e) {
            $this->fail($e);
        }
    }

    public function announce(Event $event): void
    {
        try {
            if ($this->context() !== self::CONTEXT_ADMIN) {
                return;
            }

            // The recovery switch announces itself on the request that carries it.
            $this->isSafeMode(self::CONTEXT_ADMIN, true);
            $this->warnAboutReplacedPlugins();
        } catch (\Throwable $e) {
            $this->fail($e);
        }
    }

    /**
     * Injects the inline CSS (and the optional scripts) of the current context.
     */
    public function injectAssets(Event $event): void
    {
        try {
            $context = $this->context();

            if ($context === null) {
                return;
            }

            $doc = $this->getApplication()->getDocument();

            if ($doc instanceof HtmlDocument && $context === self::CONTEXT_ADMIN) {
                $this->injectMenuRules($doc);
            }

            if (!$doc instanceof HtmlDocument || !$this->isActive($context)) {
                return;
            }

            if ($context === self::CONTEXT_LOGIN) {
                $this->injectLogin($doc);
            } else {
                $this->injectAdmin($doc);
            }
        } catch (\Throwable $e) {
            $this->fail($e);
        }
    }

    /**
     * On any page of the logged-in administrator (not only on this plugin's own
     * settings): a replaced plugin is enabled. Each plugin is mentioned once per
     * session - and only once it really is enabled, so switching it on later in
     * the same session still warns.
     */
    private function warnAboutReplacedPlugins(): void
    {
        $app    = $this->getApplication();
        $warned = array_filter(explode(',', (string) $app->getUserState(self::WARNED_STATE, '')));
        $new    = [];

        foreach (self::REPLACED_PLUGINS as $replaced => $name) {
            if (\in_array($replaced, $warned, true) || !PluginHelper::isEnabled('system', $replaced)) {
                continue;
            }

            // The settings page may have said it already in this very request.
            if (!\in_array($replaced, $this->warnedNow, true)) {
                $this->loadLanguage();
                $app->enqueueMessage(Text::sprintf('PLG_SYSTEM_FGADMINCUSTOM_REPLACED_PLUGIN_ENABLED', $name), 'warning');
                $this->warnedNow[] = $replaced;
            }

            $new[] = $replaced;
        }

        if ($new !== []) {
            $app->setUserState(self::WARNED_STATE, implode(',', array_merge($warned, $new)));
        }
    }

    private function warnReplacedPluginsEnabled(CMSApplicationInterface $app): void
    {
        // On this page every time - but not twice in one request, which announce() would otherwise do.
        foreach (self::REPLACED_PLUGINS as $replaced => $name) {
            if (!\in_array($replaced, $this->warnedNow, true) && PluginHelper::isEnabled('system', $replaced)) {
                $app->enqueueMessage(Text::sprintf('PLG_SYSTEM_FGADMINCUSTOM_REPLACED_PLUGIN_ENABLED', $name), 'warning');
                $this->warnedNow[] = $replaced;
            }
        }
    }

    /**
     * "<" never occurs in the CSS this plugin builds or in a stylesheet worth writing; as
     * the CSS escape \3c it cannot close the <style> element (</style><script>...).
     */
    private static function styleSafe(string $css): string
    {
        return str_replace('<', '\\3c ', $css);
    }

    private function injectLogin(HtmlDocument $doc): void
    {
        $wa  = $doc->getWebAssetManager();
        $css = (new LoginCssBuilder(StyleContext::login($this->params)))->build();

        if ($css !== '') {
            $wa->addInlineStyle(
                '/* FG Admin Customizer ' . self::VERSION . " - login */\n" . self::styleSafe($css),
                ['name' => 'plg.system.fgadmincustom.login']
            );
        }

        $js = trim((string) $this->params->get('login_custom_js', ''));

        if ($js !== '') {
            // Printed in the page head, so it runs before the page body exists (an inline script
            // cannot be deferred): code that touches the page waits for DOMContentLoaded itself.
            $wa->addInlineScript($js, ['name' => 'plg.system.fgadmincustom.login.js']);
        }
    }

    private function injectAdmin(HtmlDocument $doc): void
    {
        $wa  = $doc->getWebAssetManager();
        $css = (new AdminCssBuilder(StyleContext::admin($this->params)))->build();

        if ($css !== '') {
            $wa->addInlineStyle(
                '/* FG Admin Customizer ' . self::VERSION . " - admin */\n" . self::styleSafe($css),
                ['name' => 'plg.system.fgadmincustom.admin']
            );
        }

        if ((int) $this->params->get('admin_menu_open_first', 0) === 1) {
            $wa->addInlineScript(
                MenuScript::build(),
                ['name' => 'plg.system.fgadmincustom.menu'],
                ['defer' => false]
            );
        }
    }

    /**
     * Server-side body modifications (no JS = no flicker): the login logo and
     * footer text, or the header logos of the administrator.
     */
    public function modifyBody(Event $event): void
    {
        try {
            $context = $this->context();

            if ($context === self::CONTEXT_ADMIN && $this->previewGroup() > 0) {
                $app  = $this->getApplication();
                $with = $this->previewBar((string) $app->getBody());
                $app->setBody($with);
            }

            if ($context === null || !$this->isActive($context)) {
                return;
            }

            $app  = $this->getApplication();
            $body = $app->getBody();

            if (!\is_string($body) || $body === '') {
                return;
            }

            if ($context === self::CONTEXT_LOGIN) {
                $newBody = BodyModifier::apply(
                    $body,
                    MediaUrl::clean((string) $this->params->get('login_logo', '')),
                    MediaUrl::clean((string) $this->params->get('login_logo_dark', '')),
                    $this->footer()
                );
            } else {
                $logos = [
                    'expanded'  => MediaUrl::clean((string) $this->params->get('admin_logo', '')),
                    'collapsed' => MediaUrl::clean((string) $this->params->get('admin_logo_small', '')),
                ];

                $newBody = $logos['expanded'] === '' && $logos['collapsed'] === ''
                    ? null
                    : LogoReplacer::replace($body, $logos);
            }

            if ($newBody !== null) {
                $app->setBody($newBody);
            }
        } catch (\Throwable $e) {
            $this->fail($e);
        }
    }

    /**
     * The footer HTML of the login page as the allowlist sanitizer rebuilds it. Typed into
     * the field or imported, it goes through the same filter before it is printed; a value
     * the filter refuses is not printed at all (the settings page says so).
     */
    private function footer(): string
    {
        $raw = trim((string) $this->params->get('login_footer_text', ''));

        if ($raw === '') {
            return '';
        }

        $clean = FooterSanitizer::sanitize($raw);

        if ($clean === null) {
            $this->fail(new \RuntimeException('The footer text of the login page contains markup that is not allowed and is not shown'));

            return '';
        }

        return $clean;
    }

    // ----------------------------------------------------------------------
    // Plugin settings form: export, import, theme preset
    // ----------------------------------------------------------------------

    /**
     * Populates the read-only "Export" field with the plugin's current
     * settings as JSON, and applies a previously pasted+saved "Import" JSON
     * (or a chosen theme preset) onto the other fields' displayed values (the
     * admin still needs to hit Save again to persist the applied values).
     *
     * IMPORTANT: values are written onto the `data` argument, NOT via
     * `$form->setValue()`. onContentPrepareForm fires while the form is being
     * loaded, and the caller binds `$data` onto the form immediately
     * afterwards - that later bind() silently overwrites anything set directly
     * on the Form object. Writing onto `$data` (mutated in place, shape
     * preserved) is the reliable way to influence what is displayed.
     *
     * Export, import and presets deliberately do not depend on a save event (the
     * login plugin's history says such events were unreliable). Only the custom code
     * limit does, see guardCustomCode(); the form is the first layer of that limit
     * (read-only fields) and the save event the second.
     *
     * A literal script tag in a field description would corrupt this form
     * (it broke the Save toolbar once, see the login plugin's history), so
     * descriptions never contain angle brackets.
     */
    public function prepareAdminForm(Event $event): void
    {
        try {
            $this->doPrepareAdminForm($event);
        } catch (\Throwable $e) {
            // Never break the admin page around the form.
            $this->fail($e);
        }
    }

    /**
     * @see prepareAdminForm()
     */
    private function doPrepareAdminForm(Event $event): void
    {
        $form = $event->getArgument('form');
        $data = $event->getArgument('data');

        if (!$form instanceof Form || $form->getName() !== 'com_plugins.plugin') {
            return;
        }

        $isDataArray = \is_array($data);
        $element     = $isDataArray ? ($data['element'] ?? '') : ($data->element ?? '');
        $folder      = $isDataArray ? ($data['folder'] ?? '') : ($data->folder ?? '');

        if ($element !== 'fgadmincustom' || $folder !== 'system') {
            return;
        }

        $app = $this->getApplication();

        // The plugins this one replaces would style everything a second time.
        $this->warnReplacedPluginsEnabled($app);

        // Written for Atum: on another administrator template the settings of the logged-in
        // administrator do nothing, and the plugin stays silent - so say it here.
        if ($this->adminTemplate($app) === null) {
            $app->enqueueMessage(Text::_('PLG_SYSTEM_FGADMINCUSTOM_NOT_ATUM'), 'notice');
        }

        // Custom CSS and JavaScript: Super Users only (see CustomCodeGuard).
        if (!$this->canEditCustomCode($app)) {
            foreach (CustomCodeGuard::KEYS as $key) {
                $form->setFieldAttribute($key, 'readonly', 'true', 'params');
            }

            $app->enqueueMessage(Text::_('PLG_SYSTEM_FGADMINCUSTOM_CUSTOM_CODE_SUPER_ONLY'), 'notice');
        }

        $paramsData = $isDataArray ? ($data['params'] ?? null) : ($data->params ?? null);
        $params     = ImportExport::paramsToArray($paramsData);

        // A footer the allowlist filter refuses is not printed on the login page.
        $storedFooter = trim((string) ($params['login_footer_text'] ?? ''));

        if ($storedFooter !== '' && FooterSanitizer::sanitize($storedFooter) === null) {
            $app->enqueueMessage(Text::_('PLG_SYSTEM_FGADMINCUSTOM_FOOTER_REJECTED'), 'warning');
        }

        // ------------------------------------------------------------------
        // Export: always reflect the currently stored settings.
        // ------------------------------------------------------------------
        $exportable = $params;
        unset($exportable['export_json'], $exportable['import_json'], $exportable['theme_preset'], $exportable['theme_preset_applied'], $exportable['login_theme_preset']);
        ksort($exportable);

        $updates = [
            'export_json' => json_encode(
                ['_schema' => self::EXPORT_SCHEMA] + $exportable,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
            ),
        ];

        // ------------------------------------------------------------------
        // Theme preset: a curated color combination for the login page and the administrator.
        // ------------------------------------------------------------------
        $preset = trim((string) ($params['theme_preset'] ?? ''));

        if ($preset !== '') {
            $values = ThemePresets::params($preset);

            if ($values !== null) {
                foreach ($values as $key => $value) {
                    $updates[$key] = $value;
                }

                $updates['theme_preset_applied'] = $preset;
                $app->enqueueMessage(Text::_('PLG_SYSTEM_FGADMINCUSTOM_PRESET_APPLIED'), 'message');
            }

            $updates['theme_preset'] = '';
        }

        // ------------------------------------------------------------------
        // Import: a pasted JSON is applied onto the fields now and the field
        // is cleared so it does not reapply forever.
        // ------------------------------------------------------------------
        $importRaw = trim((string) ($params['import_json'] ?? ''));

        if ($importRaw !== '') {
            $updates = $this->applyImport($importRaw, $updates);
        }

        ImportExport::applyValuesToData($data, $updates);

        // What the form now shows: hand-picked text and background colors that are hard to read together.
        $this->warnLowContrast($app, $updates + $params);
    }

    /**
     * Joomla fires onExtensionBeforeSave from the plugin model after the posted
     * values are bound to the plugin row and before the row is stored. Whoever is
     * not a Super User cannot change the custom CSS and JavaScript: their values
     * are replaced with the stored ones, whatever the posted form said (a crafted
     * request included). If that cannot be done the save is refused - the custom
     * code never passes through unchecked.
     */
    public function guardCustomCode(Event $event): void
    {
        $table = null;

        try {
            $context = (string) $event->getArgument('context');
            $table   = $event->getArgument('subject');

            if ($context !== 'com_plugins.plugin' || !\is_object($table)
                || ($table->element ?? '') !== 'fgadmincustom' || ($table->folder ?? '') !== 'system') {
                return;
            }

            $app = $this->getApplication();

            if ($this->canEditCustomCode($app)) {
                return;
            }

            $new = $table->params ?? '';
            $new = \is_string($new) ? $new : (string) json_encode($new);

            [$params, $reverted] = CustomCodeGuard::restore($new, $this->storedParams((int) ($table->extension_id ?? 0)));

            $table->params = $params;

            if ($reverted) {
                $app->enqueueMessage(Text::_('PLG_SYSTEM_FGADMINCUSTOM_CUSTOM_CODE_REVERTED'), 'warning');
            }
        } catch (\Throwable $e) {
            $this->fail($e);

            // Fail closed: without the stored values the custom code cannot be kept safe.
            if (\is_object($table) && method_exists($table, 'setError')) {
                $table->setError(Text::_('PLG_SYSTEM_FGADMINCUSTOM_CUSTOM_CODE_CHECK_FAILED'));
            }

            if (method_exists($event, 'addResult')) {
                $event->addResult(false);
            }
        }
    }

    /**
     * Only users with the global "core.admin" right (Super Users) may change custom code.
     */
    private function canEditCustomCode(CMSApplicationInterface $app): bool
    {
        $user = $app->getIdentity();

        return $user !== null && $user->authorise('core.admin') === true;
    }

    /**
     * The params of this plugin as they are stored now.
     */
    private function storedParams(int $extensionId): string
    {
        if ($extensionId < 1) {
            return '{}';
        }

        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName('params'))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('extension_id') . ' = :id')
            ->bind(':id', $extensionId, ParameterType::INTEGER);

        return (string) $db->setQuery($query)->loadResult();
    }

    /**
     * @param array<string, mixed> $shown
     */
    private function warnLowContrast(CMSApplicationInterface $app, array $shown): void
    {
        $low = ContrastCheck::low($shown);

        if ($low === []) {
            return;
        }

        $list = array_map(
            static fn (array $pair): string => Text::_($pair['label']) . ' (' . $pair['ratio'] . ':1)',
            $low
        );

        $app->enqueueMessage(Text::sprintf('PLG_SYSTEM_FGADMINCUSTOM_CONTRAST_LOW', implode(', ', $list)), 'warning');
    }

    /**
     * @param array<string, mixed> $updates
     * @return array<string, mixed>
     */
    private function applyImport(string $importRaw, array $updates): array
    {
        $app      = $this->getApplication();
        $imported = json_decode($importRaw, true);

        $updates['import_json'] = '';

        if (!\is_array($imported) || json_last_error() !== JSON_ERROR_NONE) {
            $app->enqueueMessage(Text::_('PLG_SYSTEM_FGADMINCUSTOM_IMPORT_INVALID_JSON'), 'warning');

            return $updates;
        }

        unset($imported['export_json'], $imported['import_json'], $imported['_schema']);

        // Custom JavaScript and custom CSS are typed in by hand, never imported. An import
        // is typically a settings blob passed between people and sites, so the admin pasting
        // it has usually not read every value in it: script would run on the login screen
        // next to the username and password fields, and style can turn that screen into a
        // look-alike without anything a filter could recognise. Every other setting is
        // declarative and validated one by one.
        $skippedCode = [];

        foreach (Schema::NOT_IMPORTABLE as $codeKey) {
            if (\array_key_exists($codeKey, $imported)) {
                $skippedCode[] = str_starts_with($codeKey, 'login_') ? $codeKey : 'login_' . $codeKey;
                unset($imported[$codeKey]);
            }
        }

        $skippedCode = array_values(array_unique($skippedCode));

        // JSON exported by one of the two plugins this one replaces.
        $legacy = LegacyMapper::fromLegacyJson($imported);

        if ($legacy !== null) {
            $imported = $legacy['params'];
            $app->enqueueMessage(Text::_('PLG_SYSTEM_FGADMINCUSTOM_IMPORT_LEGACY'), 'message');
        }

        // Only this plugin's own settings are accepted, each one validated.
        $result  = SettingsSanitizer::sanitize($imported);
        $updates = $result['values'] + $updates;   // what was pasted beats a preset chosen in the same save

        $app->enqueueMessage(Text::_('PLG_SYSTEM_FGADMINCUSTOM_IMPORT_APPLIED'), 'message');

        if ($result['rejected'] !== []) {
            $app->enqueueMessage(
                Text::sprintf('PLG_SYSTEM_FGADMINCUSTOM_IMPORT_SKIPPED', implode(', ', $result['rejected'])),
                'warning'
            );
        }

        if ($skippedCode !== []) {
            $app->enqueueMessage(Text::sprintf('PLG_SYSTEM_FGADMINCUSTOM_IMPORT_CODE_SKIPPED', implode(', ', $skippedCode)), 'warning');
        }

        return $updates;
    }
}
