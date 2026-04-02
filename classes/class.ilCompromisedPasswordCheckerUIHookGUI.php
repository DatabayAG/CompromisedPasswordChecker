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

/**
 * @ilCtrl_isCalledBy ilCompromisedPasswordCheckerUIHookGUI: ilUIPluginRouterGUI
 */
class ilCompromisedPasswordCheckerUIHookGUI extends ilUIHookPluginGUI
{
    private readonly ilCompromisedPasswordCheckerPlugin $plugin;
    private readonly Container $dic;
    private readonly ilCtrlInterface $ctrl;

    public function __construct()
    {
        $this->plugin = ilCompromisedPasswordCheckerPlugin::getInstance();
        $this->dic = $this->plugin->dic;
        $this->ctrl = $this->dic->ctrl();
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
