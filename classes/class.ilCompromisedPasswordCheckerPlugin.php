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

use ILIAS\Data\Range;
use ILIAS\DI\Container;
use ILIAS\Filesystem\Stream\Streams;
use ILIAS\Plugin\CompromisedPasswordChecker\Enum\PasswordListComparisonType;
use ILIAS\Plugin\CompromisedPasswordChecker\Enum\PasswordListType;
use ILIAS\Plugin\CompromisedPasswordChecker\Enum\PluginAsset;
use ILIAS\Plugin\CompromisedPasswordChecker\Model\PasswordList;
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
    private const string HAVE_I_BEEN_PWNED_API_REQUEST_BASE_URL = "https://api.pwnedpasswords.com/range";
    private const int HAVE_I_BEEN_PWNED_PASSWORD_HASH_PREFIX_CHAR_COUNT = 5;

    private static ?self $instance = null;
    public Container $dic;
    public ilSetting $settings;
    private readonly UiUtil $ui_util;

    private ?PluginConfig $plugin_config = null;
    private readonly ResourceStorage $resource_storage;
    private readonly ilLogger $logger;

    public function __construct(ilDBInterface $db, ilComponentRepositoryWrite $component_repository, string $id)
    {
        global $DIC;
        $this->dic = $DIC;
        $this->settings = new ilSetting(self::class);
        $this->ui_util = new UiUtil($this->dic);
        $this->resource_storage = $this->dic->resourceStorage();
        $this->logger = $this->dic->logger()->root();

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
     * @return list<string>
     */
    public function checkPassword(string $password): array
    {
        $password = trim($password);

        $errors = [];
        $password_lists = (new PasswordListRepository())->readAll(
            ["active = 1"]
        );

        if (!$password) {
            $errors[] = $this->txt("checker.failure.empty");
            return $errors;
        }

        foreach ($password_lists as $password_list) {
            if (
                $password_list->getType() === PasswordListType::HAVE_I_BEEN_PWNED
                && !$this->getPluginConfig()->isQueryHaveibeenpwned()
            ) {
                continue;
            }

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
                $compromised_password = trim($compromised_password);

                if ($compromised_password === "") {
                    continue;
                }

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
            fclose($file_stream);
        }

        if ($errors === [] && $this->getPluginConfig()->isQueryHaveibeenpwned()) {
            $errors = $this->checkPasswordHaveIBeenPwned($password);
        }

        return $errors;
    }

    /**
     * @return list<string>
     */
    private function checkPasswordHaveIBeenPwned(string $password): array
    {
        $password = trim($password);

        $errors = [];
        $sha1_hash = strtolower(sha1($password));

        $api_url = $this->getHaveIBeenPwnedApiUrl($sha1_hash);
        $sh1_hash_suffix = substr($sha1_hash, self::HAVE_I_BEEN_PWNED_PASSWORD_HASH_PREFIX_CHAR_COUNT);

        try {
            $curl = new ilCurlConnection($api_url);
            $curl->init();
            $curl->setOpt(CURLOPT_RETURNTRANSFER, true);
            $content = $curl->exec();
            $response_data = $curl->getInfo();

            $status_code = $response_data["http_code"];

            if ($status_code !== 200) {
                throw new Exception("Received response code $status_code");
            }

            $content = mb_convert_encoding($content, "UTF-8", mb_detect_encoding($content));

            if (!is_string($content)) {
                throw new Exception("Could not convert received content to UTF-8");
            }

            $hash_suffixes = explode("\n", str_replace("\r\n", "\n", strtolower($content)));
        } catch (ilCurlConnectionException|Exception $ex) {
            $this->logger->error("Checking password against haveibeenpwned API Failed with error: {$ex->getMessage()}");
            return [];
        }

        foreach ($hash_suffixes as $index => $hash_suffix) {
            if (str_starts_with($hash_suffix, $sh1_hash_suffix . ":")) {
                $errors[] = $this->txt("checker.failure.foundInPasswordList");
            }
        }

        if ($errors === []) {
            return $errors;
        }

        $password_list_repo = new PasswordListRepository($this->db);

        $password_list = $password_list_repo->readAll([
            "type = " . $this->db->quote(PasswordListType::HAVE_I_BEEN_PWNED->value, ilDBConstants::T_TEXT)
        ], new Range(0, 1))[0] ?? null;

        if (!$password_list) {
            $rid = $this->resource_storage->manage()->stream(
                Streams::ofString($password),
                new PasswordListStakeholder()
            );

            $password_list = new PasswordList(
                "haveibeenpawned.txt",
                new DateTime(),
                $rid->serialize(),
                true,
                PasswordListType::HAVE_I_BEEN_PWNED,
                PasswordListComparisonType::EQUALS,
                null
            );

            if (!$password_list_repo->create($password_list)) {
                $this->logger->error("Checking password against haveibeenpwned API was successful and password was found, however cache password list could not be created to database");
            }
        } else {
            $exploded_content = explode("\n", $password_list->getFileContent());
            $exploded_content[] = $password;

            $content = implode("\n", $exploded_content);

            $this->resource_storage->manage()->replaceWithStream(
                new ResourceIdentification($password_list->getRid()),
                Streams::ofString($content),
                new PasswordListStakeholder()
            );
        }

        return $errors;
    }

    private function getHaveIBeenPwnedApiUrl(string $sha1_hashed_password): string
    {
        return self::HAVE_I_BEEN_PWNED_API_REQUEST_BASE_URL
            . "/"
            . substr($sha1_hashed_password, 0, self::HAVE_I_BEEN_PWNED_PASSWORD_HASH_PREFIX_CHAR_COUNT);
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
