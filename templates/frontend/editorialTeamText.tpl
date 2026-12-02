{**
 * plugins/generic/staticEditorialTeam/templates/frontend/editorialTeamText.tpl
 *
 * Copyright (c) 2026 OJSBR (https://ojsbr.com)
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @brief The journal's Editorial Team text, put by the plugin into the Editorial Team page of
 *        the theme (or of the core), where the theme prints its content.
 *
 * @uses $staticEditorialTeamContent string Free text configured in the journal, already purified
 *}
<div class="editorial_team_content">
	{* Already purified by the plugin (StaticEditorialTeamPlugin::purify): allowed_html plus headings,
	   which strip_unsafe_html dropped (h1-h6 are not in the default allowed_html). *}
	{$staticEditorialTeamContent}
	{include file="frontend/components/editLink.tpl" page="management" op="settings" path="context" anchor="masthead" sectionTitleKey="common.editorialMasthead"}
</div>
