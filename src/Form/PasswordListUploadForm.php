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
use ilFileInputGUI;
use ilGlobalTemplateInterface;
use ILIAS\DI\Container;
use ILIAS\Plugin\CompromisedPasswordChecker\Enum\PasswordListComparisonType;
use ILIAS\Plugin\CompromisedPasswordChecker\Enum\PasswordListType;
use ILIAS\Plugin\CompromisedPasswordChecker\Enum\PluginConfigCommand;
use ilPropertyFormGUI;
use ilRadioGroupInputGUI;
use ilRadioOption;
use ilTextAreaInputGUI;
use ilUriInputGUI;

class PasswordListUploadForm extends ilPropertyFormGUI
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
                PluginConfigCommand::SHOW_PASSWORD_LIST_UPLOAD->value
            )
        );
        $this->setId("{$this->plugin->getId()}_passwordList_upload_form");
        $this->setTitle($this->plugin->txt("config.passwordList.upload.title"));

        $method = new ilRadioGroupInputGUI(
            $this->plugin->txt("config.passwordList.upload.method"),
            "method"
        );
        $method->setRequired(true);
        $method->addOption($this->buildUrlOption());
        $method->addOption($this->buildFileOption());
        $method->addOption($this->buildManualOption());
        $method->setValue(PasswordListType::URL->value);
        $this->addItem($method);

        $comparison_type = new ilRadioGroupInputGUI(
            $this->plugin->txt("config.passwordList.upload.comparison.type.title"),
            "comparison_type"
        );

        $comparison_type->setRequired(true);
        $comparison_type->addOption($this->buildComparisonOption(PasswordListComparisonType::EQUALS));
        $comparison_type->addOption($this->buildComparisonOption(PasswordListComparisonType::CONTAINS));
        $comparison_type->setValue(PasswordListComparisonType::EQUALS->value);
        $this->addItem($comparison_type);


        $this->addCommandButton(PluginConfigCommand::SAVE_PASSWORD_LIST_UPLOAD->value, $this->lng->txt("upload"));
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

    private function buildUrlOption(): ilRadioOption
    {
        $option = new ilRadioOption(
            $this->plugin->txt("config.passwordList.upload.method.url.title"),
            PasswordListType::URL->value
        );


        $url = new ilUriInputGUI(
            $this->plugin->txt("config.passwordList.upload.method.url.title"),
            "url"
        );
        $url->setInfo($this->plugin->txt("config.passwordList.upload.method.url.info"));

        $url->setRequired(true);
        $option->addSubItem($url);

        return $option;
    }

    private function buildFileOption(): ilRadioOption
    {
        $option = new ilRadioOption(
            $this->plugin->txt("config.passwordList.upload.method.file.title"),
            PasswordListType::FILE->value
        );

        $file = new ilFileInputGUI(
            $this->plugin->txt("config.passwordList.upload.method.file.title"),
            "file"
        );
        $file->setInfo($this->plugin->txt("config.passwordList.upload.method.file.info"));

        $file->setSuffixes(["txt"]);
        $file->setRequired(true);
        $option->addSubItem($file);

        return $option;
    }

    private function buildManualOption(): ilRadioOption
    {
        $option = new ilRadioOption(
            $this->plugin->txt("config.passwordList.upload.method.manual.title"),
            PasswordListType::MANUAL->value
        );

        $entries = new ilTextAreaInputGUI(
            $this->plugin->txt("config.passwordList.upload.method.manual.entries"),
            "entries"
        );
        $entries->setInfo($this->plugin->txt("config.passwordList.upload.method.manual.info"));

        $entries->setRequired(true);
        $option->addSubItem($entries);

        return $option;
    }
}
