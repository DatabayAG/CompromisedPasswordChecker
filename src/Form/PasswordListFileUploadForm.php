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
use ILIAS\Plugin\CompromisedPasswordChecker\Enum\PluginConfigCommand;
use ilPropertyFormGUI;

class PasswordListFileUploadForm extends ilPropertyFormGUI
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
        $this->setId("{$this->plugin->getId()}_file_passwordList_upload_form");
        $this->setTitle($this->plugin->txt("config.passwordList.upload.title"));

        $file = new ilFileInputGUI(
            $this->plugin->txt("config.passwordList.upload.method.file.title"),
            "file"
        );
        $file->setInfo($this->plugin->txt("config.passwordList.upload.method.file.info"));

        $file->setSuffixes(["txt"]);
        $file->setRequired(true);
        $this->addItem($file);

        $this->addCommandButton(PluginConfigCommand::SAVE_UPDATE_FILE_PASSWORD_LIST->value, $this->lng->txt("upload"));
    }
}
