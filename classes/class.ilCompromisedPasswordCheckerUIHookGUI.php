<?php

/**
 * This file is part of ILIAS, a powerful learning management system
 * published by ILIAS open source e-Learning e.V.
 *
 * ILIAS is licensed with the GPL-3.0,
 * see https://www.gnu.org/licenses/gpl-3.0.en.html
 * You should have received a copy of said license along with the
 * source code, too.
 *
 * If this is not the case or you just want to try ILIAS, you'll find
 * us at:
 * https://www.ilias.de
 * https://github.com/ILIAS-eLearning
 *
 *********************************************************************/

declare(strict_types=1);

require_once __DIR__ . "/../vendor/autoload.php";

use ILIAS\DI\Container;
use ILIAS\Plugin\CompromisedPasswordChecker\Utils\UiUtil;

/**
 * @ilCtrl_isCalledBy ilCompromisedPasswordCheckerUIHookGUI: ilUIPluginRouterGUI
 */
class ilCompromisedPasswordCheckerUIHookGUI extends ilUIHookPluginGUI
{
    private readonly ilCompromisedPasswordCheckerPlugin $plugin;
    private readonly Container $dic;
    private readonly ilCtrlInterface $ctrl;
    private readonly UiUtil $ui_util;

    public function __construct()
    {
        $this->plugin = ilCompromisedPasswordCheckerPlugin::getInstance();
        $this->dic = $this->plugin->dic;
        $this->ctrl = $this->dic->ctrl();
        $this->ui_util = new UiUtil();
    }

    public function checkPasswordBeforeSubmit(): void
    {
        $this->plugin->checkPasswordBeforeSubmitRequest();
    }

    public function executeCommand(): void
    {
        $cmd = $this->ctrl->getCmd();

        if (method_exists($this, $cmd) && (new ReflectionMethod($this, $cmd))->isPublic()) {
            $this->{$cmd}();
        } else {
            $this->dic->ui()->mainTemplate()->setOnScreenMessage(
                ilGlobalTemplateInterface::MESSAGE_TYPE_FAILURE,
                sprintf($this->plugin->txt("general.cmd.notFound"), $cmd),
                true
            );
            $this->plugin->redirectToHome();
        }
    }

    public function getHTML($a_comp, $a_part, $a_par = []): array
    {
        if (!isset($a_par["tpl_id"], $a_par["html"]) || !$a_par["tpl_id"] || !$a_par["html"]) {
            return $this->uiHookResponse();
        }

        $tpl_id = $a_par["tpl_id"];
        $html = $a_par["html"];

        return $this->uiHookResponse();
    }

    protected function uiHookResponse(string $mode = ilUIHookPluginGUI::KEEP, string $html = ""): array
    {
        return ["mode" => $mode, "html" => $html];
    }
}
