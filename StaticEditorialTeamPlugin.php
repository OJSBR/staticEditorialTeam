<?php

/**
 * @file plugins/generic/staticEditorialTeam/StaticEditorialTeamPlugin.php
 *
 * Copyright (c) 2026 OJSBR (https://ojsbr.com)
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class StaticEditorialTeamPlugin
 *
 * @brief Restores the static Editorial Team page: the page shows the journal's
 *        free-text setting again (renamed to "Editorial History" in OJS 3.5)
 *        instead of the dynamic listing built from user roles.
 */

namespace APP\plugins\generic\staticEditorialTeam;

use APP\core\Application;
use APP\notification\NotificationManager;
use PKP\config\Config;
use PKP\core\JSONMessage;
use PKP\linkAction\LinkAction;
use PKP\linkAction\request\AjaxModal;
use PKP\plugins\GenericPlugin;
use PKP\plugins\Hook;

class StaticEditorialTeamPlugin extends GenericPlugin
{
    /** Core template holding the dynamic editorial masthead listing. */
    public const MASTHEAD_TEMPLATE = 'frontend/pages/editorialMasthead.tpl';

    /** Core template of the editorial history page. */
    public const HISTORY_TEMPLATE = 'frontend/pages/editorialHistory.tpl';

    /** Start of the id of the role the journal text takes the place of. */
    public const MARKER = 'ojsbrStaticEditorialTeam';

    /** Identifier of the Settings > Journal > Editorial Team form. */
    public const MASTHEAD_FORM_ID = 'masthead';

    /** Context field holding the free text (named `editorialTeam` up to 3.4). */
    public const CONTENT_FIELD = 'editorialHistory';

    /**
     * Tags the journal text may use on top of the site's `allowed_html`: the headings, rules, quotes
     * and tables an editorial board is organised with. strip_unsafe_html alone removed the headings,
     * and without the table tags a board pasted from Word turned into one paragraph per cell. The
     * table keeps no width or border attributes: css/editorialTeam.css fits it to the column.
     */
    public const EXTRA_ALLOWED_HTML = 'h1[style],h2[style],h3[style],h4[style],h5[style],h6[style],hr,blockquote,span[style],'
        . 'table[style],caption,colgroup[span],col[span],thead,tbody,tfoot,'
        . 'tr[style],th[colspan|rowspan|scope|style],td[colspan|rowspan|style]';

    /** CSS the text may keep (the colours and alignment set in the editor), nothing that moves the layout. */
    public const ALLOWED_CSS = ['color', 'text-align', 'font-weight', 'font-style', 'text-decoration'];

    /** Static content only (the behaviour of earlier versions). */
    public const MODE_STATIC_ONLY = 'staticOnly';

    /** Static content above the dynamic listing. */
    public const MODE_STATIC_FIRST = 'staticFirst';

    /** Static content below the dynamic listing. */
    public const MODE_STATIC_LAST = 'staticLast';

    /**
     * @copydoc Plugin::register()
     *
     * @param null|mixed $mainContextId
     */
    public function register($category, $path, $mainContextId = null): bool
    {
        if (!parent::register($category, $path, $mainContextId)) {
            return false;
        }
        if (Application::isUnderMaintenance() || !$this->getEnabled($mainContextId)) {
            return true;
        }

        // Adjust the Editorial Team and Editorial History pages of the theme before they are rendered.
        Hook::add('TemplateManager::display', $this->handleTemplateDisplay(...));

        // Relabel the settings field so it states where the text is published.
        Hook::add('Form::config::after', $this->relabelMastheadField(...));

        return true;
    }

    /**
     * Hook TemplateManager::display — the page stays the one of the theme (or of the core, for
     * the default theme and its children): Classic, Health Sciences, Bootstrap 3, Pragma and
     * Immersion have their own Editorial Team and Editorial History pages, with their own layout,
     * and the plugin only changes what those pages print. On the Editorial Team page the journal
     * text takes the place of a role that is added to the listing for it (first or last, or alone
     * in the static-only mode), so it lands where the theme puts its content; the history link and
     * the reviewers are taken out of the output when the journal does not want them. On the
     * Editorial History page the journal text is taken out of the output, when asked.
     *
     * @param array $args [$templateMgr, &$template, &$output]
     */
    public function handleTemplateDisplay(string $hookName, array $args): bool
    {
        $templateMgr = $args[0];
        $template = $args[1];

        if (!is_string($template)) {
            return Hook::CONTINUE;
        }
        if ($template !== self::MASTHEAD_TEMPLATE && $template !== self::HISTORY_TEMPLATE) {
            return Hook::CONTINUE;
        }

        $context = $this->currentContext();
        if (!$context) {
            return Hook::CONTINUE;
        }
        $contextId = (int) $context->getId();

        if ($template === self::HISTORY_TEMPLATE) {
            // The text moved to the Editorial Team page; do not repeat it here.
            $text = $this->contentFor($context);
            if ($this->getHideOnHistoryPage($contextId) && trim($text) !== '') {
                $templateMgr->registerFilter('output', fn (string $output): string => $this->removeHistoryText($output, $text), 'staticEditorialTeamHistory');
            }
            return Hook::CONTINUE;
        }

        $mode = $this->getMode($contextId);
        $templateMgr->addStyleSheet(
            'staticEditorialTeam',
            Application::get()->getRequest()->getBaseUrl() . '/' . $this->getPluginPath() . '/css/editorialTeam.css?v=5.0.1.0',
            ['contexts' => 'frontend']
        );

        // The journal text, rendered before the page so that the page's own output filter
        // (registered below) does not run on it.
        $templateMgr->assign('staticEditorialTeamContent', $this->purify($this->contentFor($context)));
        $text = (string) $templateMgr->fetch($this->getTemplateResource('frontend/editorialTeamText.tpl'));

        // The role that the theme prints, as it prints every role, where the text goes.
        $marker = self::MARKER . bin2hex(random_bytes(8));
        $roles = $mode === self::MODE_STATIC_ONLY ? [] : $this->rolesOf($templateMgr->getTemplateVars('mastheadRoles'));
        $markerRole = new class ($marker) {
            public function __construct(public string $id)
            {
            }

            public function getLocalizedData($key, $locale = null)
            {
                return $this->id;
            }

            public function getData($key, $locale = null)
            {
                return $this->id;
            }
        };
        $roles = $mode === self::MODE_STATIC_LAST ? $roles + [$marker => $markerRole] : [$marker => $markerRole] + $roles;
        $users = (array) ($templateMgr->getTemplateVars('mastheadUsers') ?? []);
        $users[$marker] = [];

        $showReviewers = $this->getShowReviewers($contextId);
        $templateMgr->assign([
            'mastheadRoles' => collect($roles),
            'mastheadUsers' => $users,
        ]);
        if (!$showReviewers) {
            $templateMgr->assign('reviewers', collect());
        }

        $historyLink = $this->getShowHistoryLink($contextId)
            ? null
            : __('about.editorialMasthead.linkToEditorialHistory', ['url' => $this->historyUrl()]);
        $reviewersTitle = $showReviewers ? null : __('common.editorialMasthead.peerReviewers');
        $templateMgr->registerFilter(
            'output',
            fn (string $output): string => $this->filterMasthead($output, $marker, $text, $historyLink, $reviewersTitle),
            'staticEditorialTeamMasthead'
        );

        return Hook::CONTINUE;
    }

    /**
     * The address of the Editorial History page, as the page links to it.
     */
    protected function historyUrl(): string
    {
        $request = Application::get()->getRequest();
        return $request->getDispatcher()->url($request, Application::ROUTE_PAGE, null, 'about', 'editorialHistory');
    }

    /**
     * The masthead roles as an array keyed by role id (the handler assigns a collection).
     */
    protected function rolesOf(mixed $roles): array
    {
        if ($roles instanceof \Illuminate\Support\Enumerable) {
            return $roles->all();
        }
        if ($roles instanceof \Traversable) {
            return iterator_to_array($roles, true);
        }
        return (array) ($roles ?? []);
    }

    /**
     * The Editorial Team page as the theme printed it, with the journal text in place of the
     * marker role, and without the history link or the reviewers when they are not wanted.
     *
     * @param ?string $historyLink The history link text as the page prints it, to take out; null keeps it
     * @param ?string $reviewersTitle The title of the reviewers section, to take out; null keeps it
     */
    public function filterMasthead(string $output, string $marker, string $text, ?string $historyLink, ?string $reviewersTitle): string
    {
        // Taken out first, so that nothing in the journal text can be taken for them.
        if ($historyLink !== null && $historyLink !== '') {
            $count = 0;
            $output = preg_replace('#<p\b[^>]*>\s*' . preg_quote($historyLink, '#') . '\s*</p>\s*#', '', $output, 1, $count);
            if (!$count) {
                $output = $this->replaceOnce($output, $historyLink, '');
            }
        }
        if ($reviewersTitle !== null && $reviewersTitle !== '') {
            // Themes that test the list with empty() print the title of an empty list.
            $output = preg_replace('#(?:<hr\b[^>]*>\s*)?<h2\b[^>]*>\s*' . preg_quote($reviewersTitle, '#') . '\s*</h2>.*?</ul>\s*#s', '', $output, 1);
        }

        // The marker role: its title and its empty list, whatever tags the theme gives them.
        $count = 0;
        $output = preg_replace_callback(
            '#<(h[1-6])\b[^>]*>\s*' . preg_quote($marker, '#') . '\s*</\1>\s*(?:<(ul|ol|div)\b[^>]*>\s*</\2>)?#',
            fn (): string => $text,
            $output,
            1,
            $count
        );
        if (!$count) {
            $output = $this->replaceOnce($output, $marker, $text);
        }
        // A theme that also prints the role names elsewhere (a menu of the page) gets nothing there.
        return str_replace($marker, '', $output);
    }

    /**
     * The Editorial History page without the journal text, which the themes and the core print
     * as it is stored (the last occurrence: the text closes the page).
     */
    public function removeHistoryText(string $output, string $text): string
    {
        $position = strrpos($output, $text);
        return $position === false ? $output : substr_replace($output, '', $position, strlen($text));
    }

    /**
     * The first occurrence of $search replaced.
     */
    protected function replaceOnce(string $subject, string $search, string $replace): string
    {
        $position = strpos($subject, $search);
        return $position === false ? $subject : substr_replace($subject, $replace, $position, strlen($search));
    }

    /**
     * Hook Form::config::after — relabels the `editorialHistory` field in the
     * Settings > Journal > Editorial Team form, making it clear that the
     * content is published on the Editorial Team page again.
     *
     * @param array $args [&$config, $form]
     */
    public function relabelMastheadField(string $hookName, array $args): bool
    {
        $config = &$args[0];
        $form = $args[1];

        if (!isset($form->id) || $form->id !== self::MASTHEAD_FORM_ID) {
            return Hook::CONTINUE;
        }

        $context = $this->currentContext();
        if (!$context || !$this->getRelabelField((int) $context->getId())) {
            return Hook::CONTINUE;
        }
        if (empty($config['fields']) || !is_array($config['fields'])) {
            return Hook::CONTINUE;
        }

        foreach ($config['fields'] as $index => $field) {
            $name = is_array($field) ? ($field['name'] ?? null) : ($field->name ?? null);
            if ($name !== self::CONTENT_FIELD) {
                continue;
            }
            $label = __('plugins.generic.staticEditorialTeam.fieldLabel');
            $description = __('plugins.generic.staticEditorialTeam.fieldDescription');
            if (is_array($field)) {
                $config['fields'][$index]['label'] = $label;
                $config['fields'][$index]['description'] = $description;
            } else {
                $config['fields'][$index]->label = $label;
                $config['fields'][$index]->description = $description;
            }
            break;
        }

        return Hook::CONTINUE;
    }

    /**
     * The journal's or press's free text, in the language of the page.
     */
    protected function contentFor(\PKP\context\Context $context): string
    {
        return (string) $context->getLocalizedData(self::CONTENT_FIELD);
    }

    /**
     * The journal text made safe to print: the site's allowed_html plus the headings of
     * EXTRA_ALLOWED_HTML, through the HTMLPurifier OJS ships. Scripts, event handlers and any
     * other tag stay out, as with strip_unsafe_html.
     */
    public function purify(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }
        static $purifier;
        if (!isset($purifier)) {
            $config = \HTMLPurifier_Config::createDefault();
            $config->set('Core.Encoding', 'utf-8');
            $config->set('HTML.Doctype', 'HTML 4.01 Transitional');
            $config->set('HTML.Allowed', trim((string) Config::getVar('security', 'allowed_html') . ',' . self::EXTRA_ALLOWED_HTML, ','));
            $config->set('CSS.AllowedProperties', self::ALLOWED_CSS);
            $config->set('Cache.SerializerPath', 'cache');
            $config->set('Attr.AllowedFrameTargets', ['_blank']);
            $purifier = new \HTMLPurifier($config);
        }
        return $purifier->purify($html);
    }

    /**
     * The journal of the request.
     */
    protected function currentContext(): ?\PKP\context\Context
    {
        return Application::get()->getRequest()->getContext();
    }

    /**
     * Display mode configured for the context.
     */
    public function getMode(int $contextId): string
    {
        $mode = $this->getSetting($contextId, 'mode');
        return in_array($mode, [self::MODE_STATIC_ONLY, self::MODE_STATIC_FIRST, self::MODE_STATIC_LAST], true)
            ? $mode
            : self::MODE_STATIC_ONLY;
    }

    /**
     * Whether to list last year's peer reviewers on the Editorial Team page.
     */
    public function getShowReviewers(int $contextId): bool
    {
        return (bool) $this->getSetting($contextId, 'showReviewers');
    }

    /**
     * Whether to display the link to the Editorial History page.
     */
    public function getShowHistoryLink(int $contextId): bool
    {
        return (bool) $this->getSetting($contextId, 'showHistoryLink');
    }

    /**
     * Whether to hide the static text on the Editorial History page (default: yes).
     */
    public function getHideOnHistoryPage(int $contextId): bool
    {
        $value = $this->getSetting($contextId, 'hideOnHistoryPage');
        return $value === null ? true : (bool) $value;
    }

    /**
     * Whether to relabel the field in the journal settings form (default: yes).
     */
    public function getRelabelField(int $contextId): bool
    {
        $value = $this->getSetting($contextId, 'relabelField');
        return $value === null ? true : (bool) $value;
    }

    /**
     * @copydoc Plugin::getContextSpecificPluginSettingsFile()
     */
    public function getContextSpecificPluginSettingsFile(): string
    {
        return $this->getPluginPath() . '/settings.xml';
    }

    /**
     * @copydoc Plugin::getActions()
     */
    public function getActions($request, $verb): array
    {
        $actions = parent::getActions($request, $verb);
        if (!$this->getEnabled()) {
            return $actions;
        }
        $router = $request->getRouter();
        $url = $router->url($request, null, null, 'manage', null, ['verb' => 'settings', 'plugin' => $this->getName(), 'category' => 'generic']);
        array_unshift($actions, new LinkAction('settings', new AjaxModal($url, $this->getDisplayName()), __('manager.plugins.settings')));
        return $actions;
    }

    /**
     * @copydoc Plugin::manage()
     */
    public function manage($args, $request): JSONMessage
    {
        if ($request->getUserVar('verb') !== 'settings') {
            return parent::manage($args, $request);
        }

        $form = new StaticEditorialTeamSettingsForm($this, $request->getContext()->getId());
        if (!$request->getUserVar('save')) {
            $form->initData();
            return new JSONMessage(true, $form->fetch($request));
        }

        $form->readInputData();
        if (!$form->validate()) {
            return new JSONMessage(true, $form->fetch($request));
        }

        $form->execute();
        $notificationManager = new NotificationManager();
        $notificationManager->createTrivialNotification($request->getUser()->getId());
        return new JSONMessage(true);
    }

    /**
     * @copydoc Plugin::getDisplayName()
     */
    public function getDisplayName(): string
    {
        return __('plugins.generic.staticEditorialTeam.displayName');
    }

    /**
     * @copydoc Plugin::getDescription()
     */
    public function getDescription(): string
    {
        return __('plugins.generic.staticEditorialTeam.description');
    }
}

if (!PKP_STRICT_MODE) {
    class_alias('\APP\plugins\generic\staticEditorialTeam\StaticEditorialTeamPlugin', '\StaticEditorialTeamPlugin');
}
