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
use ILIAS\Plugin\CompromisedPasswordChecker\Enum\PluginAsset;
use ILIAS\Plugin\CompromisedPasswordChecker\Model\PluginConfig;
use ILIAS\Plugin\CompromisedPasswordChecker\Utils\UiUtil;

class ilCompromisedPasswordCheckerPlugin extends ilUserInterfaceHookPlugin
{
    /** @var string */
    public const ID = "cpc";

    private static ?self $instance = null;
    public Container $dic;
    public ilSetting $settings;
    private readonly UiUtil $ui_util;

    private ?PluginConfig $plugin_config = null;

    public function __construct(ilDBInterface $db, ilComponentRepositoryWrite $component_repository, string $id)
    {
        global $DIC;
        $this->dic = $DIC;
        $this->settings = new ilSetting(self::class);
        $this->ui_util = new UiUtil($this->dic);
        parent::__construct($db, $component_repository, $id);
    }

    public static function getInstance(): self
    {
        if (self::$instance) {
            return self::$instance;
        }

        global $DIC;

        /**
         * @var ilComponentFactory $component_factory
         */
        $component_factory = $DIC["component.factory"];
        self::$instance = $component_factory->getPlugin(self::ID);
        return self::$instance;
    }

    public function getPluginConfig(): PluginConfig
    {
        if (!$this->plugin_config) {
            $this->plugin_config = (new PluginConfig($this->settings))->load();
        }
        return $this->plugin_config;
    }

    public function redirectToHome(): void
    {
        $this->dic->ctrl()->redirectByClass("ilDashboardGUI", "show");
    }

    public function isUserAdmin(?int $user_id, ?int $role_id): bool
    {
        if ($user_id === null) {
            $user_id = $this->dic->user->getId();
        }

        if ($role_id === null) {
            if (defined("SYSTEM_ROLE_ID")) {
                $role_id = (int) SYSTEM_ROLE_ID;
            } else {
                $role_id = 2;
            }
        }

        $role_ids = [];

        foreach ($this->dic->rbac()->review()->assignedGlobalRoles($user_id) as $id) {
            $role_ids[] = (int) $id;
        }

        return in_array($role_id, $role_ids, true);
    }

    public function denyConfigIfPluginNotActive(): void
    {
        if (!$this->isActive()) {
            $this->ui_util->sendFailure($this->txt("general.plugin.notActivated"), true);
            $this->dic->ctrl()->redirectByClass(ilObjComponentSettingsGUI::class, "view");
        }
    }

    protected function beforeUninstall(): bool
    {
        $this->settings->deleteAll();
        return parent::beforeUninstall();
    }

    public function getRelativeDirectory(): string
    {
        return str_replace(ILIAS_ABSOLUTE_PATH . "/public/", "", realpath($this->getDirectory()));
    }

    public function assetsFile(PluginAsset $asset_type, string $file, bool $relative = true): string
    {
        $base_path = $relative ? $this->getRelativeDirectory() : $this->getDirectory();
        return $base_path . "/assets/" . $asset_type->value . "/" . $file;
    }
}
