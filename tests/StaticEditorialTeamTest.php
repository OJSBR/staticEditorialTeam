<?php

/**
 * @file plugins/generic/staticEditorialTeam/tests/StaticEditorialTeamTest.php
 *
 * Copyright (c) 2026 OJSBR (https://ojsbr.com)
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class StaticEditorialTeamTest
 *
 * @brief Settings defaults, the Editorial Team and Editorial History pages of the theme adjusted
 *        by output filters, the relabelled field, and what the plugin relies on in the core
 *        templates of the installed PKP.
 */

namespace APP\plugins\generic\staticEditorialTeam\tests;

use APP\core\Application;
use PKP\context\Context;
use APP\plugins\generic\staticEditorialTeam\StaticEditorialTeamPlugin;
use PHPUnit\Framework\Attributes\CoversClass;
use PKP\tests\PKPTestCase;

#[CoversClass(StaticEditorialTeamPlugin::class)]
class StaticEditorialTeamTest extends PKPTestCase
{
    /**
     * A plugin whose settings and journal are the given ones.
     */
    protected function plugin(array $settings, ?Context $journal = null): StaticEditorialTeamPlugin
    {
        return new class ($settings, $journal) extends StaticEditorialTeamPlugin {
            public function __construct(private array $settings, private ?Context $journal)
            {
                parent::__construct();
            }

            public function getSetting($contextId, $name)
            {
                return $this->settings[$name] ?? null;
            }

            protected function currentContext(): ?\PKP\context\Context
            {
                return $this->journal;
            }

            // Localized data reads the request's locale, which the command line does not have.
            protected function contentFor(\PKP\context\Context $context): string
            {
                return (string) $context->getData(StaticEditorialTeamPlugin::CONTENT_FIELD, 'en');
            }

            public function getTemplateResource($template = null, $inCore = false)
            {
                return 'plugin:' . $template;
            }

            protected function historyUrl(): string
            {
                return 'https://journal.example/index.php/j/about/editorialHistory';
            }
        };
    }

    protected function journal(): Context
    {
        // The journal or press of the installation the suite runs on.
        $journal = Application::getContextDAO()->newDataObject();
        $journal->setId(3);
        $journal->setData(StaticEditorialTeamPlugin::CONTENT_FIELD, '<p>Board</p>', 'en');
        return $journal;
    }

    /**
     * A template manager that keeps what is assigned, the style sheets added, the templates
     * fetched and the output filters registered.
     */
    protected function templateManager(array $vars = []): object
    {
        return new class ($vars) {
            public array $styleSheets = [];
            public array $fetched = [];
            public array $filters = [];

            public function __construct(public array $vars)
            {
            }

            public function assign($vars, $value = null)
            {
                $this->vars = array_merge($this->vars, is_array($vars) ? $vars : [$vars => $value]);
            }

            public function getTemplateVars($name = null)
            {
                return $name === null ? $this->vars : ($this->vars[$name] ?? null);
            }

            public function addStyleSheet($name, $style, $args = [])
            {
                $this->styleSheets[$name] = ['style' => $style, 'args' => $args];
            }

            public function fetch($template)
            {
                $this->fetched[] = $template;
                return '<div class="editorial_team_content">' . $this->vars['staticEditorialTeamContent'] . '</div>';
            }

            public function registerFilter($type, $callback, $name = null)
            {
                $this->filters[$name] = [$type, $callback];
            }
        };
    }

    /** A role of the masthead, as the theme reads it. */
    protected function role(int $id, string $name): object
    {
        return new class ($id, $name) {
            public function __construct(public int $id, private string $name)
            {
            }

            public function getLocalizedData($key, $locale = null)
            {
                return $this->name;
            }
        };
    }

    /**
     * The Editorial Team page as the core template prints it (Classic, Immersion and Health
     * Sciences differ in the wrapper and print the reviewers title over an empty list).
     */
    protected function renderMasthead(array $vars, bool $reviewersTitleWhenEmpty = false): string
    {
        $html = '<main class="page page_masthead"><h1>Editorial Masthead</h1>';
        foreach ($vars['mastheadRoles'] as $role) {
            if (array_key_exists($role->id, $vars['mastheadUsers'])) {
                $html .= "\n\t<h2>" . htmlspecialchars($role->getLocalizedData('name')) . "</h2>\n\t<ul class=\"user_listing\" role=\"list\">";
                foreach ($vars['mastheadUsers'][$role->id] as $user) {
                    $html .= '<li><span class="name">' . $user . '</span></li>';
                }
                $html .= "\n\t</ul>";
            }
        }
        $html .= "\n\t<p>\n\t\t" . __('about.editorialMasthead.linkToEditorialHistory', ['url' => 'https://journal.example/index.php/j/about/editorialHistory']) . "\n\t</p>\n\t<hr>";
        if ($reviewersTitleWhenEmpty || count($vars['reviewers'])) {
            $html .= '<h2>' . __('common.editorialMasthead.peerReviewers') . '</h2><p>Description</p><ul class="user_listing" role="list">';
            foreach ($vars['reviewers'] as $reviewer) {
                $html .= '<li><span class="name">' . $reviewer . '</span></li>';
            }
            $html .= '</ul>';
        }
        return $html . '</main>';
    }

    /** The variables the core handler assigns to the Editorial Team page. */
    protected function mastheadVars(): array
    {
        return [
            'mastheadRoles' => collect([5 => $this->role(5, 'Editor'), 7 => $this->role(7, 'Section editor')]),
            'mastheadUsers' => [5 => ['Ada Editor'], 7 => ['Bob Section']],
            'reviewers' => collect(['Rita Reviewer']),
        ];
    }

    /**
     * The page the theme prints with the plugin on: the hook, the template rendered with the
     * variables as the plugin left them, and the output filter.
     */
    protected function displayMasthead(array $settings, bool $reviewersTitleWhenEmpty = false): array
    {
        $templateMgr = $this->templateManager($this->mastheadVars());
        $template = StaticEditorialTeamPlugin::MASTHEAD_TEMPLATE;
        $output = null;
        $this->plugin($settings, $this->journal())->handleTemplateDisplay('TemplateManager::display', [$templateMgr, &$template, &$output]);
        $html = $this->renderMasthead($templateMgr->vars, $reviewersTitleWhenEmpty);
        foreach ($templateMgr->filters as [$type, $filter]) {
            $html = $filter($html);
        }
        return [$html, $template, $templateMgr];
    }

    public function testUnknownOrMissingSettingsFallBackToTheSafeDefaults(): void
    {
        $plugin = $this->plugin(['mode' => 'somethingElse']);
        $this->assertSame(StaticEditorialTeamPlugin::MODE_STATIC_ONLY, $plugin->getMode(1));
        $this->assertTrue($plugin->getHideOnHistoryPage(1));
        $this->assertTrue($plugin->getRelabelField(1));
        $this->assertFalse($plugin->getShowReviewers(1));
        $this->assertFalse($plugin->getShowHistoryLink(1));

        $plugin = $this->plugin(['mode' => StaticEditorialTeamPlugin::MODE_STATIC_LAST, 'hideOnHistoryPage' => false, 'relabelField' => false]);
        $this->assertSame(StaticEditorialTeamPlugin::MODE_STATIC_LAST, $plugin->getMode(1));
        $this->assertFalse($plugin->getHideOnHistoryPage(1));
        $this->assertFalse($plugin->getRelabelField(1));
    }

    public function testTheThemeKeepsItsPageAndTheTextIsWhereTheListingIs(): void
    {
        [$html, $template, $templateMgr] = $this->displayMasthead(['mode' => StaticEditorialTeamPlugin::MODE_STATIC_FIRST, 'showReviewers' => true, 'showHistoryLink' => true]);

        // The page stays the theme's: no template of the plugin in its place.
        $this->assertSame(StaticEditorialTeamPlugin::MASTHEAD_TEMPLATE, $template);
        $this->assertSame(['plugin:frontend/editorialTeamText.tpl'], $templateMgr->fetched);
        $this->assertMatchesRegularExpression('#^<main class="page page_masthead"><h1>Editorial Masthead</h1>\s*<div class="editorial_team_content"><p>Board</p></div>\s*<h2>Editor</h2>#', $html);
        $this->assertLessThan(strpos($html, '<h2>Editor</h2>'), strpos($html, 'editorial_team_content'));
        $this->assertStringContainsString('about/editorialHistory', $html);
        $this->assertStringContainsString('Rita Reviewer', $html);
        $this->assertStringNotContainsString(StaticEditorialTeamPlugin::MARKER, $html);
        $this->assertStringContainsString('/css/editorialTeam.css?v=', $templateMgr->styleSheets['staticEditorialTeam']['style']);
        $this->assertSame(['contexts' => 'frontend'], $templateMgr->styleSheets['staticEditorialTeam']['args']);

        // With every option on, the page is the theme's own page plus the text.
        $spaces = fn (string $html): string => preg_replace('/\s+/', ' ', $html);
        $native = $this->renderMasthead($this->mastheadVars());
        $this->assertSame($spaces($native), $spaces(str_replace('<div class="editorial_team_content"><p>Board</p></div>', '', $html)));
    }

    public function testTheTextGoesAfterTheListing(): void
    {
        [$html] = $this->displayMasthead(['mode' => StaticEditorialTeamPlugin::MODE_STATIC_LAST, 'showReviewers' => true, 'showHistoryLink' => true]);
        $text = strpos($html, 'editorial_team_content');
        $this->assertGreaterThan(strpos($html, 'Bob Section'), $text);
        $this->assertLessThan(strpos($html, 'about/editorialHistory'), $text);
    }

    public function testTheStaticOnlyPageHasNoListingLinkNorReviewers(): void
    {
        foreach ([false, true] as $reviewersTitleWhenEmpty) {
            [$html] = $this->displayMasthead([], $reviewersTitleWhenEmpty);
            $this->assertStringContainsString('<div class="editorial_team_content"><p>Board</p></div>', $html);
            $this->assertStringNotContainsString('Ada Editor', $html);
            $this->assertStringNotContainsString('<h2>', $html);
            $this->assertStringNotContainsString('about/editorialHistory', $html);
            $this->assertStringNotContainsString(__('common.editorialMasthead.peerReviewers'), $html);
            $this->assertStringNotContainsString(StaticEditorialTeamPlugin::MARKER, $html);
        }
    }

    public function testTheMarkerIsReplacedWhateverTagsTheThemeUses(): void
    {
        $plugin = $this->plugin([]);
        $marker = StaticEditorialTeamPlugin::MARKER . 'abc';
        $text = '<div class="editorial_team_content">T</div>';
        $this->assertSame('<h1>X</h1>' . $text . '<p>after</p>', $plugin->filterMasthead('<h1>X</h1><h3 class="role">' . $marker . '</h3><div class="users"></div><p>after</p>', $marker, $text, null, null));
        // A theme printing the roles some other way still gets the text, once.
        $this->assertSame('<dl><dt>' . $text . '</dt></dl><nav></nav>', $plugin->filterMasthead('<dl><dt>' . $marker . '</dt></dl><nav>' . $marker . '</nav>', $marker, $text, null, null));
    }

    public function testTheHistoryPageDropsTheTextOnlyWhenAsked(): void
    {
        $page = '<main class="page page_masthead"><h1>History</h1><ul></ul><p>Board</p></main>';
        foreach ([[[], '<main class="page page_masthead"><h1>History</h1><ul></ul></main>'], [['hideOnHistoryPage' => false], $page]] as [$settings, $expected]) {
            $templateMgr = $this->templateManager();
            $template = StaticEditorialTeamPlugin::HISTORY_TEMPLATE;
            $output = null;
            $this->plugin($settings, $this->journal())->handleTemplateDisplay('TemplateManager::display', [$templateMgr, &$template, &$output]);
            $this->assertSame(StaticEditorialTeamPlugin::HISTORY_TEMPLATE, $template);
            $html = $page;
            foreach ($templateMgr->filters as [$type, $filter]) {
                $this->assertSame('output', $type);
                $html = $filter($html);
            }
            $this->assertSame($expected, $html);
        }
    }

    public function testOtherTemplatesAndPagesWithoutAJournalAreLeftAlone(): void
    {
        $output = null;
        $templateMgr = $this->templateManager();
        $template = 'frontend/pages/about.tpl';
        $this->plugin([], $this->journal())->handleTemplateDisplay('TemplateManager::display', [$templateMgr, &$template, &$output]);
        $this->assertSame('frontend/pages/about.tpl', $template);

        $template = StaticEditorialTeamPlugin::MASTHEAD_TEMPLATE;
        $this->plugin([])->handleTemplateDisplay('TemplateManager::display', [$templateMgr, &$template, &$output]);
        $this->assertSame(StaticEditorialTeamPlugin::MASTHEAD_TEMPLATE, $template);
        $this->assertSame([], $templateMgr->filters);
        $this->assertSame([], $templateMgr->vars);
    }

    public function testOnlyTheTextFieldOfTheMastheadFormIsRelabelled(): void
    {
        $config = ['fields' => [['name' => 'editorialTeam', 'label' => 'x'], ['name' => StaticEditorialTeamPlugin::CONTENT_FIELD, 'label' => 'History']]];
        $form = (object) ['id' => StaticEditorialTeamPlugin::MASTHEAD_FORM_ID];

        $this->plugin([], $this->journal())->relabelMastheadField('Form::config::after', [&$config, $form]);
        $this->assertSame('x', $config['fields'][0]['label']);
        $this->assertSame(__('plugins.generic.staticEditorialTeam.fieldLabel'), $config['fields'][1]['label']);

        $other = ['fields' => [['name' => StaticEditorialTeamPlugin::CONTENT_FIELD, 'label' => 'History']]];
        $this->plugin([], $this->journal())->relabelMastheadField('Form::config::after', [&$other, (object) ['id' => 'contact']]);
        $this->assertSame('History', $other['fields'][0]['label']);
    }

    public function testTheCoreTemplatesStillPrintWhatThePluginReliesOn(): void
    {
        // The plugin changes what the page of the theme prints. The core templates (and the PKP
        // themes, which follow them) print each role with its name as a title, the history link
        // with this locale key, the reviewers under this title and the journal text as stored.
        $root = dirname(__DIR__, 4);
        $masthead = (string) file_get_contents($root . '/lib/pkp/templates/' . StaticEditorialTeamPlugin::MASTHEAD_TEMPLATE);
        $this->assertStringContainsString('{foreach from=$mastheadRoles item="mastheadRole"}', $masthead);
        $this->assertStringContainsString('{if array_key_exists($mastheadRole->id, $mastheadUsers)}', $masthead);
        $this->assertStringContainsString("<h2>{\$mastheadRole->getLocalizedData('name')|escape}</h2>", $masthead);
        $this->assertMatchesRegularExpression('#<p>\s*\{capture assign=editorialHistoryUrl\}[^\n]*\{/capture\}\s*\{translate key="about.editorialMasthead.linkToEditorialHistory" url=\$editorialHistoryUrl\}\s*</p>#', $masthead);
        $this->assertStringContainsString('<h2>{translate key="common.editorialMasthead.peerReviewers"}</h2>', $masthead);
        $history = (string) file_get_contents($root . '/lib/pkp/templates/' . StaticEditorialTeamPlugin::HISTORY_TEMPLATE);
        $this->assertStringContainsString("{\$currentContext->getLocalizedData('editorialHistory')}", $history);
    }

    public function testTheTextTemplatePrintsTheTextThePluginPurified(): void
    {
        $this->assertFileDoesNotExist(dirname(__DIR__) . '/templates/frontend/editorialTeam.tpl', 'No copy of a core page.');
        $this->assertFileDoesNotExist(dirname(__DIR__) . '/templates/frontend/editorialHistory.tpl', 'No copy of a core page.');
        $text = (string) file_get_contents(dirname(__DIR__) . '/templates/frontend/editorialTeamText.tpl');
        $this->assertSame(1, substr_count($text, '{$staticEditorialTeamContent}'));
        $this->assertStringNotContainsString('{$staticEditorialTeamContent|', $text);
        $this->assertStringContainsString('<div class="editorial_team_content">', $text);
    }

    public function testTheJournalTextKeepsItsHeadingsAndLosesScripts(): void
    {
        $html = $this->plugin([])->purify(
            '<h1 style="color: #ed694b;">Subject editors</h1><h2>By taxonomic expertise:</h2>'
            . '<ul><li><strong>Aculifera:</strong> M. S. Miranda</li></ul>'
            . '<script>window.x = 1;</script><p onclick="alert(1)">Board</p><h3 style="position: fixed;">Note</h3>'
        );
        $this->assertStringContainsString('<h1 style="color:#ed694b;">Subject editors</h1>', $html);
        $this->assertStringContainsString('<h2>By taxonomic expertise:</h2>', $html);
        $this->assertStringContainsString('<strong>Aculifera:</strong>', $html);
        $this->assertStringContainsString('<h3>Note</h3>', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('onclick', $html);
        $this->assertStringNotContainsString('position', $html);
        $this->assertSame('', $this->plugin([])->purify('   '));
    }

    public function testTheJournalTextKeepsItsTables(): void
    {
        $html = $this->plugin([])->purify(
            '<table border="1" style="width: 100%;"><thead><tr><th colspan="2">EDITORA-CHEFE</th></tr></thead>'
            . '<tbody><tr><td style="text-align: center;" onmouseover="alert(1)">1</td><td>Chrislene Carvalho</td></tr></tbody></table>'
        );
        $this->assertStringContainsString('<table>', $html);
        $this->assertStringContainsString('<th colspan="2">EDITORA-CHEFE</th>', $html);
        $this->assertStringContainsString('<td style="text-align:center;">1</td>', $html);
        $this->assertStringContainsString('<td>Chrislene Carvalho</td>', $html);
        $this->assertStringNotContainsString('onmouseover', $html);
        $this->assertStringNotContainsString('width', $html);
        $this->assertStringNotContainsString('border', $html);
    }

    public function testTheTablesHaveTheirStyleSheet(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__) . '/css/editorialTeam.css');
        $this->assertStringContainsString('.editorial_team_content table', $css);
        $copy = (string) file_get_contents(dirname(__DIR__) . '/StaticEditorialTeamPlugin.php');
        $this->assertStringContainsString("/css/editorialTeam.css?v=", $copy);
    }
}
