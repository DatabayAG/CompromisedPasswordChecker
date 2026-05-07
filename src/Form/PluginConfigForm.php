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

namespace ILIAS\Plugin\CompromisedPasswordChecker\Form;

use ilCheckboxInputGUI;
use ilCompromisedPasswordCheckerConfigGUI;
use ilCompromisedPasswordCheckerPlugin;
use ilGlobalTemplateInterface;
use ILIAS\DI\Container;
use ILIAS\Plugin\CompromisedPasswordChecker\Enum\PasswordListType;
use ILIAS\Plugin\CompromisedPasswordChecker\Enum\PluginConfigCommand;
use ilPropertyFormGUI;

class PluginConfigForm extends ilPropertyFormGUI
{
    private readonly ilCompromisedPasswordCheckerPlugin $plugin;
    private readonly Container $dic;
    private readonly ilGlobalTemplateInterface $main_tpl;

    public function __construct()
    {
        parent::__construct();
        $this->plugin = ilCompromisedPasswordCheckerPlugin::getInstance();
        $this->dic = $this->plugin->dic;
        $this->main_tpl = $this->dic->ui()->mainTemplate();

        $this->setFormAction(
            $this->ctrl->getFormActionByClass(
                ilCompromisedPasswordCheckerConfigGUI::class,
                PluginConfigCommand::SHOW_SETTINGS->value
            )
        );
        $this->setId("{$this->plugin->getId()}_plugin_config_form");
        $this->setTitle($this->plugin->txt("general.plugin.settings"));

        $query_haveibeenpwned = new ilCheckboxInputGUI(
            $this->plugin->txt("config.general.haveibeenpwned.title"),
            "query_haveibeenpwned",
        );
        $query_haveibeenpwned->setInfo(
            sprintf(
                $this->plugin->txt("config.general.haveibeenpwned.info"),
                $this->ctrl->getLinkTargetByClass(
                    ilCompromisedPasswordCheckerConfigGUI::class,
                    PluginConfigCommand::SHOW_PASSWORD_LIST_OVERVIEW->value,
                ),
                PasswordListType::MANUAL->value
            )
        );
        $this->addItem($query_haveibeenpwned);

        $this->addCommandButton(PluginConfigCommand::SAVE_SETTINGS->value, $this->lng->txt("save"));
    }
}
