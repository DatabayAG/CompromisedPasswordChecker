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

use ilCompromisedPasswordCheckerConfigGUI;
use ilCompromisedPasswordCheckerPlugin;
use ilGlobalTemplateInterface;
use ILIAS\DI\Container;
use ILIAS\Plugin\CompromisedPasswordChecker\Enum\PasswordListComparisonType;
use ILIAS\Plugin\CompromisedPasswordChecker\Enum\PluginConfigCommand;
use ilPropertyFormGUI;
use ilRadioGroupInputGUI;
use ilRadioOption;

class PasswordListComparisonTypeForm extends ilPropertyFormGUI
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
                PluginConfigCommand::SHOW_PASSWORD_LIST_OVERVIEW->value
            )
        );
        $this->setId("{$this->plugin->getId()}_passwordList_comparison_type_form");
        $this->setTitle($this->plugin->txt("config.passwordList.upload.comparisonType.form.title"));


        $comparison_type = new ilRadioGroupInputGUI(
            $this->plugin->txt("config.passwordList.upload.comparisonType.title"),
            "comparison_type"
        );

        foreach (PasswordListComparisonType::cases() as $comparison_type_case) {
            $comparison_type->addOption($this->buildComparisonOption($comparison_type_case));
        }
        $comparison_type->setValue(PasswordListComparisonType::EQUALS->value);
        $comparison_type->setRequired(true);
        $this->addItem($comparison_type);

        $this->addCommandButton(PluginConfigCommand::SAVE_UPDATE_PASSWORD_LIST_COMPARISON_TYPE->value, $this->lng->txt("save"));
    }

    private function buildComparisonOption(PasswordListComparisonType $comparison_type): ilRadioOption
    {
        $option = new ilRadioOption(
            $this->plugin->txt($comparison_type->toTitleTranslationKey()),
            $comparison_type->value
        );
        $option->setInfo($this->plugin->txt($comparison_type->toInfoTranslationKey()));
        return $option;
    }
}
