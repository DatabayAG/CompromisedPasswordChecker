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
use ILIAS\Plugin\CompromisedPasswordChecker\Enum\PasswordListComparisonType;
use ILIAS\Plugin\CompromisedPasswordChecker\Enum\PluginAsset;
use ILIAS\Plugin\CompromisedPasswordChecker\Model\PluginConfig;
use ILIAS\Plugin\CompromisedPasswordChecker\Renderer\CompromisedPasswordCheckerRenderer;
use ILIAS\Plugin\CompromisedPasswordChecker\Repository\PasswordListRepository;
use ILIAS\Plugin\CompromisedPasswordChecker\Stakeholder\PasswordListStakeholder;
use ILIAS\Plugin\CompromisedPasswordChecker\Utils\CoreRequestForwarder;
use ILIAS\Plugin\CompromisedPasswordChecker\Utils\UiUtil;
use ILIAS\ResourceStorage\Identification\ResourceIdentification;
use ILIAS\ResourceStorage\Services as ResourceStorage;

class ilCompromisedPasswordCheckerPlugin extends ilUserInterfaceHookPlugin
{
    /** @var string */
    public const ID = "cpc";

    private static ?self $instance = null;
    public Container $dic;
    public ilSetting $settings;
    private readonly UiUtil $ui_util;

    private ?PluginConfig $plugin_config = null;
    private readonly ResourceStorage $resource_storage;

    public function __construct(ilDBInterface $db, ilComponentRepositoryWrite $component_repository, string $id)
    {
        global $DIC;
        $this->dic = $DIC;
        $this->settings = new ilSetting(self::class);
        $this->ui_util = new UiUtil($this->dic);
        $this->resource_storage = $this->dic->resourceStorage();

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

    /**
     * @throws Exception
     */
    public function downloadUrlPasswordListContent(string $url): string
    {
        $url = trim($url);

        try {
            $curl = new ilCurlConnection($url);
            $curl->init();
            $curl->setOpt(CURLOPT_RETURNTRANSFER, true);
            $content = $curl->exec();
            $response_data = $curl->getInfo();

            $status_code = $response_data["http_code"];

            if ($status_code !== 200) {
                $error_message = $this->txt("config.passwordList.upload.failure.code.$status_code");
                if (str_starts_with($error_message, "-ui_uihk_")) {
                    $error_message = $this->txt("config.passwordList.upload.failure");
                }
                throw new Exception($error_message);
            }

            $content = mb_convert_encoding($content, "UTF-8", mb_detect_encoding($content));

            if ($content === false) {
                throw new Exception($this->txt("config.passwordList.upload.failure.invalidContentType"));
            }

            if ($content === "") {
                throw new Exception($this->txt("config.passwordList.upload.failure.empty"));
            }

            return str_replace("\r\n", "\n", $content);
        } catch (ilCurlConnectionException) {
            throw new Exception($this->txt("config.passwordList.upload.failure"));
        }
    }

    /**
     * @return list<string>
     */
    public function checkPassword(string $password): array
    {
        $errors = [];
        $password_lists = (new PasswordListRepository())->readAll(
            ["active = 1"]
        );

        if ($password_lists === []) {
            return $errors;
        }


        foreach ($password_lists as $password_list) {
            $comparison_type = $password_list->getComparisonType();
            try {
                $file_stream = $this->resource_storage->consume()->stream(
                    new ResourceIdentification($password_list->getRid())
                );
            } catch (Throwable $ex) {
                $this->dic->logger()->root()->error(sprintf(
                    "An error occurred attempting to get password list file stream. The file may not exist in the resource storage. Skipping password list. Ex.: %s",
                    $ex->getMessage()
                ));
                continue;
            }

            $file_stream = $file_stream->getStream()->detach();

            if (!$file_stream) {
                $this->dic->logger()->root()->error(
                    "An error occurred attempting to open password list file stream. Skipping password list"
                );
                continue;
            }

            while (($compromised_password = fgets($file_stream, 4096)) !== false) {
                $password_found = false;
                $password = trim($password);
                $compromised_password = trim($compromised_password);
                switch ($comparison_type) {
                    case PasswordListComparisonType::EQUALS:
                        if ($password === $compromised_password) {
                            $password_found = true;
                        }
                        break;
                    case PasswordListComparisonType::CONTAINS:
                        if (str_contains($password, $compromised_password)) {
                            $password_found = true;
                        }
                        break;
                }

                if ($password_found) {
                    $errors[] = $this->txt("checker.failure.foundInPasswordList");
                    fclose($file_stream);
                    break 2;
                }
            }
        }

        return $errors;
    }

    public function checkPasswordBeforeSubmitRequest(): void
    {
        $http_wrapper = $this->dic->http()->wrapper();
        $refinery = $this->dic->refinery();
        $ctrl = $this->dic->ctrl();

        $new_password_field_name = $http_wrapper->post()->retrieve(
            "{$this->getId()}_new_password_field_name",
            $refinery->byTrying([
                $refinery->kindlyTo()->string(),
                $refinery->always(null)
            ])
        );

        $post_url = $http_wrapper->post()->retrieve(
            "{$this->getId()}_post_url",
            $refinery->byTrying([
                $refinery->kindlyTo()->string(),
                $refinery->always(null)
            ])
        );

        $fallback_url = $http_wrapper->post()->retrieve(
            "{$this->getId()}_fallback_url",
            $refinery->byTrying([
                $refinery->kindlyTo()->string(),
                $refinery->always(null)
            ])
        );

        if (!$fallback_url) {
            $ilias_http_path = trim(str_replace($this->getRelativeDirectory(), "", ilUtil::_getHttpPath()), "/");
            $fallback_url = $ilias_http_path . "/" . $this->dic->ctrl()->getLinkTargetByClass(ilDashboardGUI::class, "show");
        }

        if (!$new_password_field_name) {
            $this->ui_util->sendFailure(sprintf(
                $this->txt("general.plugin.requiredParameterMissing"),
                "new_password_field_name"
            ), true);
            $ctrl->redirectToURL($fallback_url);
        }

        if (!$post_url) {
            $this->ui_util->sendFailure(sprintf(
                $this->txt("general.plugin.requiredParameterMissing"),
                "post_url"
            ), true);
            $ctrl->redirectToURL($fallback_url);
        }

        $password = $http_wrapper->post()->retrieve(
            $new_password_field_name,
            $refinery->byTrying([
                $refinery->kindlyTo()->string(),
                $refinery->always(null)
            ])
        );

        if (!$password) {
            $this->ui_util->sendFailure(sprintf(
                $this->txt("general.plugin.requiredParameterMissing"),
                "password"
            ), true);
            $ctrl->redirectToURL($fallback_url);
        }

        $cpc_plugin_errors = $this->checkPassword($password);

        if ($cpc_plugin_errors === []) {
            $core_request_forwarder = new CoreRequestForwarder($ctrl, $this->dic->http());
            $core_request_forwarder->forwardPostUrl(
                $post_url,
                null,
                [
                    "{$this->getId()}_new_password_field_name",
                    "{$this->getId()}_post_url"
                ]
            );
        }

        $error_message = implode("<br>", $cpc_plugin_errors);

        $this->ui_util->sendFailure($error_message, true);
        $ctrl->redirectToURL($fallback_url);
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
        $password_list_repo = new PasswordListRepository();
        foreach ($password_list_repo->readAll() as $password_list) {
            $this->resource_storage->manage()->remove(
                new ResourceIdentification($password_list->getRid()),
                new PasswordListStakeholder()
            );
        }
        $this->db->dropTable(PasswordListRepository::TABLE_NAME);

        $this->settings->deleteAll();

        return parent::beforeUninstall();
    }

    public function exchangeUIRendererAfterInitialization(Container $dic): Closure
    {
        $renderer = $dic->raw("ui.renderer");
        if (!$this->isActive()) {
            return $renderer;
        }

        return static function () use ($dic, $renderer): CompromisedPasswordCheckerRenderer {
            return new CompromisedPasswordCheckerRenderer($dic, $renderer);
        };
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
