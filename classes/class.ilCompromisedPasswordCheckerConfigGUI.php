<?php

/**
 * This file is part of ILIAS, a powerful learning management system
 * published by ILIAS open source e-Learning e.V.
 * ILIAS is licensed with the GPL-3.0,
 * see https://www.gnu.org/licenses/gpl-3.0.en.html
 * You should have received a copy of said license along with the
 * source code, too.
 * If this is not the case or you just want to try ILIAS, you'll find
 * us at:
 * https://www.ilias.de
 * https://github.com/ILIAS-eLearning
 *********************************************************************/

declare(strict_types=1);

use ILIAS\Certificate\Overview\PasswordListOverviewTable;
use ILIAS\DI\Container;
use ILIAS\HTTP\Services;
use ILIAS\Plugin\CompromisedPasswordChecker\Enum\PluginConfigCommand;
use ILIAS\Plugin\CompromisedPasswordChecker\Enum\PluginConfigTab;
use ILIAS\Plugin\CompromisedPasswordChecker\Form\PluginConfigForm;
use ILIAS\Plugin\CompromisedPasswordChecker\Utils\UiUtil;
use ILIAS\Refinery\Factory;

require_once __DIR__ . "/../vendor/autoload.php";

/**
 * @ilCtrl_IsCalledBy ilCompromisedPasswordCheckerConfigGUI: ilObjComponentSettingsGUI
 */
class ilCompromisedPasswordCheckerConfigGUI extends ilPluginConfigGUI
{
    protected ilCompromisedPasswordCheckerPlugin|ilPlugin $plugin;
    protected ilTabsGUI $tabs;
    protected Container $dic;
    protected ilGlobalTemplateInterface $main_tpl;
    private readonly ilCtrlInterface $ctrl;
    private readonly UiUtil $ui_util;
    private readonly Services $http;
    private readonly Factory $refinery;
    private readonly ilLanguage $lng;

    public function __construct()
    {
        global $DIC;
        $this->dic = $DIC;
        $this->ctrl = $this->dic->ctrl();
        $this->main_tpl = $this->dic->ui()->mainTemplate();
        $this->tabs = $this->dic->tabs();
        $this->ui_util = new UiUtil();
        $this->http = $this->dic->http();
        $this->refinery = $this->dic->refinery();
        $this->lng = $this->dic->language();

        $this->plugin = ilCompromisedPasswordCheckerPlugin::getInstance();
    }

    public function showSettings(?PluginConfigForm $form = null): void
    {
        $this->injectTabs(PluginConfigTab::SETTINGS);
        if ($form === null) {
            $form = new PluginConfigForm();

            $plugin_config = $this->plugin->getPluginConfig();

            $form->setValuesByArray($plugin_config->toArray(), true);
        }

        $this->main_tpl->setContent($form->getHTML());
    }

    public function saveSettings(): void
    {
        $form = new PluginConfigForm();

        if (!$form->checkInput()) {
            $this->ui_util->sendFailure($this->plugin->txt("general.update.failed"));
            $form->setValuesByPost();
            $this->showSettings($form);
            return;
        }

        $form->setValuesByPost();

        $plugin_config = $this->plugin->getPluginConfig();

        //ToDo: save into plugin_config

        $plugin_config->save();
        $this->ui_util->sendSuccess($this->plugin->txt("general.update.success"), true);
        $this->ctrl->redirectByClass(self::class, PluginConfigCommand::SHOW_SETTINGS->value);
    }

    public function showPasswordListOverview(): void
    {
        $this->injectTabs(PluginConfigTab::PASSWORD_LIST, PluginConfigTab::SUB_PASSWORD_LIST_OVERVIEW);

        $table = new PasswordListOverviewTable();

        $this->main_tpl->setContent($table->render());
    }

    public function injectTabs(?PluginConfigTab $tab_id = null, ?PluginConfigTab $sub_tab_id = null): void
    {
        $this->tabs->clearTargets();
        $this->tabs->setForcePresentationOfSingleTab(true);

        $this->tabs->addTab(
            PluginConfigTab::SETTINGS->value,
            $this->plugin->txt("general.plugin.settings"),
            $this->ctrl->getLinkTargetByClass(self::class, PluginConfigCommand::SHOW_SETTINGS->value)
        );

        $this->tabs->addTab(
            PluginConfigTab::PASSWORD_LIST->value,
            $this->plugin->txt("config.tab.passwordList.main"),
            $this->ctrl->getLinkTargetByClass(self::class, PluginConfigCommand::SHOW_PASSWORD_LIST_OVERVIEW->value)
        );

        if ($tab_id === PluginConfigTab::PASSWORD_LIST) {
            $this->tabs->addSubTab(
                PluginConfigTab::SUB_PASSWORD_LIST_OVERVIEW->value,
                $this->plugin->txt("config.tab.passwordList.overview"),
                $this->ctrl->getLinkTargetByClass(self::class, PluginConfigCommand::SHOW_PASSWORD_LIST_OVERVIEW->value)
            );
        }

        if ($tab_id) {
            $this->tabs->activateTab($tab_id->value);
        }

        if ($sub_tab_id) {
            $this->tabs->activateSubTab($sub_tab_id->value);
        }
    }

    public function performCommand(string $cmd): void
    {
        $cmd = $cmd === "configure" ? $this->getDefaultCommand() : $cmd;

        if (method_exists($this, $cmd) && (new ReflectionMethod($this, $cmd))->isPublic()) {
            $this->{$cmd}();
        } else {
            $this->ui_util->sendFailure(sprintf($this->plugin->txt("general.cmd.notFound"), $cmd), true);
            $this->plugin->redirectToHome();
        }
    }

    protected function getDefaultCommand(): string
    {
        return PluginConfigCommand::SHOW_SETTINGS->value;
    }
}
