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

use ILIAS\DI\Container;
use ILIAS\Filesystem\Stream\Streams;
use ILIAS\FileUpload\Exception\IllegalStateException;
use ILIAS\FileUpload\FileUpload;
use ILIAS\HTTP\Services;
use ILIAS\Plugin\CompromisedPasswordChecker\Enum\PasswordListComparisonType;
use ILIAS\Plugin\CompromisedPasswordChecker\Enum\PasswordListType;
use ILIAS\Plugin\CompromisedPasswordChecker\Enum\PluginConfigCommand;
use ILIAS\Plugin\CompromisedPasswordChecker\Enum\PluginConfigTab;
use ILIAS\Plugin\CompromisedPasswordChecker\Form\PasswordListComparisonTypeForm;
use ILIAS\Plugin\CompromisedPasswordChecker\Form\PasswordListFileUploadForm;
use ILIAS\Plugin\CompromisedPasswordChecker\Form\PasswordListManualUploadForm;
use ILIAS\Plugin\CompromisedPasswordChecker\Form\PasswordListUploadForm;
use ILIAS\Plugin\CompromisedPasswordChecker\Form\PluginConfigForm;
use ILIAS\Plugin\CompromisedPasswordChecker\Model\PasswordList;
use ILIAS\Plugin\CompromisedPasswordChecker\Repository\PasswordListRepository;
use ILIAS\Plugin\CompromisedPasswordChecker\Stakeholder\PasswordListStakeholder;
use ILIAS\Plugin\CompromisedPasswordChecker\Table\PasswordListOverviewTable;
use ILIAS\Plugin\CompromisedPasswordChecker\Utils\UiUtil;
use ILIAS\Refinery\Factory;
use ILIAS\ResourceStorage\Identification\ResourceIdentification;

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
    private readonly PasswordListRepository $password_list_repo;
    private readonly ILIAS\ResourceStorage\Services $resource_storage;
    private readonly FileUpload $upload;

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
        $this->resource_storage = $this->dic->resourceStorage();
        $this->upload = $this->dic->upload();

        $this->plugin = ilCompromisedPasswordCheckerPlugin::getInstance();
        $this->password_list_repo = new PasswordListRepository();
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

        $plugin_config->setQueryHaveibeenpwned((bool) $form->getInput("query_haveibeenpwned"));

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

    public function showConfirmDeletePasswordList(): void
    {
        $password_lists = $this->getPasswordListsFromRequest();

        $confirmation = new ilConfirmationGUI();
        $confirmation->setFormAction(
            $this->ctrl->getFormActionByClass(
                self::class,
                PluginConfigCommand::SHOW_PASSWORD_LIST_OVERVIEW->value
            )
        );

        foreach ($password_lists as $password_list) {
            $password_list_id = (string) $password_list->getId();
            $confirmation->addItem(
                ilCompromisedPasswordCheckerPlugin::ID . "_pass_list_id[]",
                $password_list_id,
                $password_list->__toString()
            );
        }

        $confirmation->setHeaderText($this->plugin->txt("config.passwordList.overview.action.delete.confirm"));
        $confirmation->setConfirm(
            $this->lng->txt("confirm"),
            PluginConfigCommand::DELETE_PASSWORD_LIST->value
        );
        $confirmation->setCancel(
            $this->lng->txt("cancel"),
            PluginConfigCommand::SHOW_PASSWORD_LIST_OVERVIEW->value,
        );
        $this->main_tpl->setContent($confirmation->getHTML());
    }

    public function deletePasswordList(): void
    {
        $password_lists = $this->getPasswordListsFromRequest();

        $ids_deleted = [];
        $ids_not_deleted = [];

        foreach ($password_lists as $password_list) {
            $password_list_id = $password_list->getId();
            $this->resource_storage->manage()->remove(
                new ResourceIdentification($password_list->getRid()),
                new PasswordListStakeholder()
            );

            if (!$this->password_list_repo->delete($password_list_id)) {
                $ids_not_deleted[] = $password_list_id;
                continue;
            }
            $ids_deleted[] = $password_list_id;
        }

        if ($ids_not_deleted !== []) {
            $this->ui_util->sendFailure(sprintf(
                $this->plugin->txt("config.passwordList.overview.action.delete.failure"),
                implode("<br>", array_map(static fn(int $id): string => "<li>$id</li>", $ids_not_deleted))
            ), true);
        }

        if ($ids_deleted !== []) {
            $this->ui_util->sendSuccess(sprintf(
                $this->plugin->txt("config.passwordList.overview.action.delete.success"),
                implode("<br>", array_map(static fn(int $id): string => "<li>$id</li>", $ids_deleted))
            ), true);
        }

        $this->ctrl->redirectByClass(self::class, PluginConfigCommand::SHOW_PASSWORD_LIST_OVERVIEW->value);
    }

    public function activatePasswordList(): void
    {
        if ($this->setPasswordListActive(true)) {
            $this->ui_util->sendSuccess($this->plugin->txt("general.update.success"), true);
        } else {
            $this->ui_util->sendFailure($this->plugin->txt("general.update.failed"), true);
        }

        $this->ctrl->redirectByClass(self::class, PluginConfigCommand::SHOW_PASSWORD_LIST_OVERVIEW->value);
    }

    public function deactivatePasswordList(): void
    {
        if ($this->setPasswordListActive(false)) {
            $this->ui_util->sendSuccess($this->plugin->txt("general.update.success"), true);
        } else {
            $this->ui_util->sendFailure($this->plugin->txt("general.update.failed"), true);
        }

        $this->ctrl->redirectByClass(self::class, PluginConfigCommand::SHOW_PASSWORD_LIST_OVERVIEW->value);
    }

    private function setPasswordListActive(bool $active): bool
    {
        $success = true;
        foreach ($this->getPasswordListsFromRequest([PasswordListType::HAVE_I_BEEN_PWNED], true) as $password_list) {
            if (!$this->password_list_repo->update($password_list->setActive($active))) {
                $success = false;
            }
        }

        return $success;
    }

    public function updateUrlPasswordList(): void
    {
        $password_lists = $this->getPasswordListsFromRequest([PasswordListType::URL]);

        $password_list_with_changes = [];

        foreach ($password_lists as $password_list) {
            try {
                $content = $this->downloadUrlPasswordListContent($password_list->getUrl());
            } catch (Exception $ex) {
                $this->dic->logger()->root()->error(
                    "Downloading url password list content failed with error: {$ex->getMessage()}"
                );
                continue;
            }
            $current_content = $password_list->getFileContent();

            if ($content === $current_content) {
                continue;
            }


            $password_list_with_changes[] = $password_list;

            $this->resource_storage->manage()->replaceWithStream(
                new ResourceIdentification($password_list->getRid()),
                Streams::ofString($content),
                new PasswordListStakeholder()
            );
        }

        if ($password_list_with_changes === []) {
            $this->ui_util->sendSuccess(
                $this->plugin->txt("config.passwordList.overview.action.update.passwordList.url.success.noChanges"),
                true
            );
            $this->ctrl->redirectByClass(self::class, PluginConfigCommand::SHOW_PASSWORD_LIST_OVERVIEW->value);
        }

        $this->ui_util->sendSuccess(sprintf(
            $this->plugin->txt("config.passwordList.overview.action.update.passwordList.url.success"),
            implode(
                "",
                array_map(static function (PasswordList $password_list): string {
                    return "<li>{$password_list->__toString()}</li>";
                }, $password_list_with_changes)
            )
        ), true);

        $this->ctrl->redirectByClass(self::class, PluginConfigCommand::SHOW_PASSWORD_LIST_OVERVIEW->value);
    }

    public function showUpdateFilePasswordList(?PasswordListFileUploadForm $form = null): void
    {
        $this->injectTabs(PluginConfigTab::PASSWORD_LIST, PluginConfigTab::SUB_PASSWORD_LIST_OVERVIEW);

        $password_lists = $this->getPasswordListsFromRequest([PasswordListType::FILE]);

        if ($password_lists === []) {
            $this->ui_util->sendFailure($this->plugin->txt("passwordLists.notFound"), true);
            $this->ctrl->redirectByClass(self::class, PluginConfigCommand::SHOW_PASSWORD_LIST_OVERVIEW->value);
        }

        $password_list = current($password_lists);

        if (!$form) {
            $this->ctrl->setParameterByClass(
                self::class,
                ilCompromisedPasswordCheckerPlugin::ID . "_pass_list_id",
                $password_list->getId()
            );
            $form = new PasswordListFileUploadForm();
        }

        $this->main_tpl->setContent($form->getHTML());
    }

    public function saveUpdateFilePasswordList(): void
    {
        $password_lists = $this->getPasswordListsFromRequest([PasswordListType::FILE]);

        if ($password_lists === []) {
            $this->ui_util->sendFailure($this->plugin->txt("passwordLists.notFound"), true);
            $this->ctrl->redirectByClass(self::class, PluginConfigCommand::SHOW_PASSWORD_LIST_OVERVIEW->value);
        }

        $password_list = current($password_lists);

        $form = new PasswordListFileUploadForm();
        if (!$form->checkInput()) {
            $this->ui_util->sendFailure($this->plugin->txt("general.update.failed"));
            $form->setValuesByPost();
            $this->showUpdateFilePasswordList($form);
            return;
        }

        $form->setValuesByPost();

        $file_info = $this->retrieveFilePasswordListContent($form->getInput("file"));
        $file_name = $file_info["file_name"];
        $content = $file_info["content"];

        $current_content = $password_list->getFileContent();

        if ($content === $current_content) {
            $this->ui_util->sendSuccess(
                sprintf(
                    $this->plugin->txt("config.passwordList.overview.action.update.passwordList.file.success.noChanges"),
                    $password_list->getId()
                ),
                true
            );
            $this->ctrl->redirectByClass(self::class, PluginConfigCommand::SHOW_PASSWORD_LIST_OVERVIEW->value);
        }

        if ($password_list->getName() !== $file_name) {
            $password_list->setName($file_name);

            if (!$this->password_list_repo->update($password_list)) {
                $this->ui_util->sendFailure(
                    $this->plugin->txt("config.passwordList.overview.action.update.passwordList.file.error.update.name"),
                    true
                );
                $form->setValuesByPost();
                $this->showUpdateFilePasswordList($form);
                return;
            }
        }

        $this->resource_storage->manage()->replaceWithStream(
            new ResourceIdentification($password_list->getRid()),
            Streams::ofString($content),
            new PasswordListStakeholder()
        );

        $this->ui_util->sendSuccess(sprintf(
            $this->plugin->txt("config.passwordList.overview.action.update.passwordList.file.success"),
            $password_list->getId()
        ), true);
        $this->ctrl->redirectByClass(self::class, PluginConfigCommand::SHOW_PASSWORD_LIST_OVERVIEW->value);
    }

    public function showUpdateManualPasswordList(?PasswordListManualUploadForm $form = null): void
    {
        $this->injectTabs(PluginConfigTab::PASSWORD_LIST, PluginConfigTab::SUB_PASSWORD_LIST_OVERVIEW);

        $password_lists = $this->getPasswordListsFromRequest([PasswordListType::MANUAL]);

        if ($password_lists === []) {
            $this->ui_util->sendFailure($this->plugin->txt("passwordLists.notFound"), true);
            $this->ctrl->redirectByClass(self::class, PluginConfigCommand::SHOW_PASSWORD_LIST_OVERVIEW->value);
        }

        $password_list = current($password_lists);

        if (!$form) {
            $this->ctrl->setParameterByClass(
                self::class,
                ilCompromisedPasswordCheckerPlugin::ID . "_pass_list_id",
                $password_list->getId()
            );
            $form = new PasswordListManualUploadForm();

            $form->setValuesByArray([
                "entries" => $password_list->getFileContent()
            ], true);
        }

        $this->main_tpl->setContent($form->getHTML());
    }

    public function saveUpdateManualPasswordList(): void
    {
        $password_lists = $this->getPasswordListsFromRequest([PasswordListType::MANUAL]);

        if ($password_lists === []) {
            $this->ui_util->sendFailure($this->plugin->txt("passwordLists.notFound"), true);
            $this->ctrl->redirectByClass(self::class, PluginConfigCommand::SHOW_PASSWORD_LIST_OVERVIEW->value);
        }

        $password_list = current($password_lists);

        $form = new PasswordListManualUploadForm();
        if (!$form->checkInput()) {
            $this->ui_util->sendFailure($this->plugin->txt("general.update.failed"));
            $form->setValuesByPost();
            $this->showUpdateManualPasswordList($form);
            return;
        }

        $form->setValuesByPost();

        $content = $form->getInput("entries");

        $content = mb_convert_encoding($content, "UTF-8", mb_detect_encoding($content));

        if ($content === false) {
            $this->ui_util->sendFailure($this->plugin->txt("config.passwordList.upload.failure.invalidContentType"), true);
            $this->showUpdateManualPasswordList($form);
            return;
        }

        if ($content === "") {
            $this->ui_util->sendFailure($this->plugin->txt("config.passwordList.upload.failure.empty"), true);
            $this->showUpdateManualPasswordList($form);
            return;
        }

        $content = str_replace("\r\n", "\n", $content);

        $current_content = $password_list->getFileContent();

        if ($content === $current_content) {
            $this->ui_util->sendSuccess(
                sprintf(
                    $this->plugin->txt("config.passwordList.overview.action.update.passwordList.manual.success.noChanges"),
                    $password_list->getId()
                ),
                true
            );
            $this->ctrl->redirectByClass(self::class, PluginConfigCommand::SHOW_PASSWORD_LIST_OVERVIEW->value);
        }

        $this->resource_storage->manage()->replaceWithStream(
            new ResourceIdentification($password_list->getRid()),
            Streams::ofString($content),
            new PasswordListStakeholder()
        );

        $this->ui_util->sendSuccess(sprintf(
            $this->plugin->txt("config.passwordList.overview.action.update.passwordList.file.success"),
            $password_list->getId()
        ), true);
        $this->ctrl->redirectByClass(self::class, PluginConfigCommand::SHOW_PASSWORD_LIST_OVERVIEW->value);
    }

    public function showUpdatePasswordListComparisonType(?PasswordListComparisonTypeForm $form = null): void
    {
        $this->injectTabs(PluginConfigTab::PASSWORD_LIST, PluginConfigTab::SUB_PASSWORD_LIST_OVERVIEW);

        $password_lists = $this->getPasswordListsFromRequest([PasswordListType::HAVE_I_BEEN_PWNED], true);

        if ($password_lists === []) {
            $this->ui_util->sendFailure($this->plugin->txt("passwordLists.notFound"), true);
            $this->ctrl->redirectByClass(self::class, PluginConfigCommand::SHOW_PASSWORD_LIST_OVERVIEW->value);
        }

        $password_list = current($password_lists);

        if (!$form) {
            $this->ctrl->setParameterByClass(
                self::class,
                ilCompromisedPasswordCheckerPlugin::ID . "_pass_list_id",
                $password_list->getId()
            );
            $form = new PasswordListComparisonTypeForm();

            $form->setValuesByArray([
                "comparison_type" => $password_list->getComparisonType()->value
            ], true);
        }

        $this->main_tpl->setContent($form->getHTML());
    }

    public function saveUpdatePasswordListComparisonType(): void
    {
        $password_lists = $this->getPasswordListsFromRequest([PasswordListType::HAVE_I_BEEN_PWNED], true);

        if ($password_lists === []) {
            $this->ui_util->sendFailure($this->plugin->txt("passwordLists.notFound"), true);
            $this->ctrl->redirectByClass(self::class, PluginConfigCommand::SHOW_PASSWORD_LIST_OVERVIEW->value);
        }

        $password_list = current($password_lists);

        $form = new PasswordListComparisonTypeForm();
        if (!$form->checkInput()) {
            $this->ui_util->sendFailure($this->plugin->txt("general.update.failed"));
            $form->setValuesByPost();
            $this->showUpdatePasswordListComparisonType($form);
            return;
        }

        $form->setValuesByPost();

        $comparison_type = PasswordListComparisonType::tryFrom($form->getInput("comparison_type")) ?? PasswordListComparisonType::EQUALS;

        if ($password_list->getComparisonType() === $comparison_type) {
            $this->ui_util->sendSuccess(sprintf(
                $this->plugin->txt("config.passwordList.overview.action.update.passwordList.comparisonType.success.noChanges"),
                $password_list->getId(),
            ), true);
            $this->ctrl->redirectByClass(self::class, PluginConfigCommand::SHOW_PASSWORD_LIST_OVERVIEW->value);
        }

        $password_list->setComparisonType($comparison_type);

        if (!$this->password_list_repo->update($password_list)) {
            $this->ui_util->sendFailure(
                $this->plugin->txt("config.passwordList.overview.action.update.passwordList.comparisonType.error.update.comparisonType"),
                true
            );
            $form->setValuesByPost();
            $this->showUpdatePasswordListComparisonType($form);
            return;
        }

        $this->ui_util->sendSuccess(sprintf(
            $this->plugin->txt("config.passwordList.overview.action.update.passwordList.comparisonType.success"),
            $password_list->getId(),
            $password_list->getComparisonType()->toTitleTranslationKey()
        ), true);
        $this->ctrl->redirectByClass(self::class, PluginConfigCommand::SHOW_PASSWORD_LIST_OVERVIEW->value);
    }

    /**
     * @param list<PasswordListType> $filter_by_type
     * @return list<PasswordList>
     * @throws ilCtrlException
     */
    private function getPasswordListsFromRequest(array $filter_by_type = [], bool $negate_filter_by_type = false): array
    {
        $password_lists = [];

        $all_objects = $this->http->wrapper()->query()->retrieve(
            ilCompromisedPasswordCheckerPlugin::ID . "_pass_list_id",
            $this->refinery->byTrying([
                $this->refinery->custom()->transformation(function (array|string|null $value): bool {
                    if (is_string($value)) {
                        $value = [$value];
                    }

                    if (!$value) {
                        return false;
                    }
                    return current($value) === 'ALL_OBJECTS';
                })
            ])
        );

        if ($all_objects) {
            $password_lists = $this->password_list_repo->readAll();
            $password_list_ids = array_map(static function (PasswordList $password_list): int {
                return $password_list->getId();
            }, $password_lists);
        } else {
            $password_list_ids = $this->http->wrapper()->query()->retrieve(
                ilCompromisedPasswordCheckerPlugin::ID . "_pass_list_id",
                $this->refinery->byTrying([
                    $this->refinery->kindlyTo()->listOf($this->refinery->kindlyTo()->int()),
                    $this->refinery->always([])
                ])
            );

            if ($password_list_ids === []) {
                $password_list_ids = $this->http->wrapper()->post()->retrieve(
                    ilCompromisedPasswordCheckerPlugin::ID . "_pass_list_id",
                    $this->refinery->byTrying([
                        $this->refinery->kindlyTo()->listOf($this->refinery->kindlyTo()->int()),
                        $this->refinery->always([])
                    ])
                );
            }
        }

        if ($password_list_ids === []) {
            $this->ui_util->sendFailure($this->plugin->txt("passwordLists.notFound"), true);
            $this->ctrl->redirectByClass(self::class, PluginConfigCommand::SHOW_PASSWORD_LIST_OVERVIEW->value);
        }

        if ($password_lists === []) {
            $password_lists = $this->password_list_repo->readByIds($password_list_ids);
        }

        if ($password_lists === []) {
            $this->ui_util->sendFailure($this->plugin->txt("passwordLists.notFound"), true);
            $this->ctrl->redirectByClass(self::class, PluginConfigCommand::SHOW_PASSWORD_LIST_OVERVIEW->value);
        }

        if ($filter_by_type !== []) {
            return array_filter(
                $password_lists,
                static function (PasswordList $password_list) use ($negate_filter_by_type, $filter_by_type): bool {
                    return $negate_filter_by_type
                        ? !in_array($password_list->getType(), $filter_by_type, true)
                        : in_array($password_list->getType(), $filter_by_type, true);
                }
            );
        }

        return $password_lists;
    }

    public function showPasswordListUpload(?PasswordListUploadForm $form = null): void
    {
        $this->injectTabs(PluginConfigTab::PASSWORD_LIST, PluginConfigTab::SUB_PASSWORD_LIST_UPLOAD);

        if (!$form) {
            $form = new PasswordListUploadForm();
        }

        $this->main_tpl->setContent($form->getHTML());
    }

    public function savePasswordListUpload(): void
    {
        $form = new PasswordListUploadForm();

        if (!$form->checkInput()) {
            $this->ui_util->sendFailure($this->plugin->txt("config.passwordList.upload.failure"), true);
            $form->setValuesByPost();
            $this->showPasswordListUpload($form);
            return;
        }

        $form->setValuesByPost();

        $method = PasswordListType::from($form->getInput("method"));
        $comparison_method = PasswordListComparisonType::tryFrom($form->getInput("comparison_type"))
            ?? PasswordListComparisonType::EQUALS;

        $password_list = null;
        switch ($method) {
            case PasswordListType::URL:
                $url = trim($form->getInput("url"));

                try {
                    $content = $this->downloadUrlPasswordListContent($url);

                    $rid = $this->resource_storage->manage()->stream(
                        Streams::ofString($content),
                        new PasswordListStakeholder()
                    );

                    $password_list = new PasswordList(
                        basename($url),
                        new DateTime(),
                        $rid->serialize(),
                        false,
                        PasswordListType::URL,
                        $comparison_method,
                        $url
                    );
                } catch (Exception $ex) {
                    $this->ui_util->sendFailure($ex->getMessage(), true);
                    $this->showPasswordListUpload($form);
                    return;
                }

                break;
            case PasswordListType::FILE:
                try {
                    $file_info = $this->retrieveFilePasswordListContent($form->getInput("file"));
                } catch (Exception $ex) {
                    $this->ui_util->sendFailure($ex->getMessage(), true);
                    $this->showPasswordListUpload($form);
                    return;
                }

                $rid = $this->resource_storage->manage()->stream(
                    Streams::ofString($file_info["content"]),
                    new PasswordListStakeholder()
                );

                $password_list = new PasswordList(
                    $file_info["file_name"],
                    new DateTime(),
                    $rid->serialize(),
                    false,
                    PasswordListType::FILE,
                    $comparison_method,
                    null
                );
                break;
            case PasswordListType::MANUAL:
                $content = $form->getInput("entries");

                $content = mb_convert_encoding($content, "UTF-8", mb_detect_encoding($content));

                if ($content === false) {
                    $this->ui_util->sendFailure($this->plugin->txt("config.passwordList.upload.failure.invalidContentType"), true);
                    $this->showPasswordListUpload($form);
                    return;
                }

                if ($content === "") {
                    $this->ui_util->sendFailure($this->plugin->txt("config.passwordList.upload.failure.empty"), true);
                    $this->showPasswordListUpload($form);
                    return;
                }

                $content = str_replace("\r\n", "\n", $content);

                $rid = $this->resource_storage->manage()->stream(
                    Streams::ofString($content),
                    new PasswordListStakeholder()
                );

                $password_list = new PasswordList(
                    "manual.txt",
                    new DateTime(),
                    $rid->serialize(),
                    false,
                    PasswordListType::MANUAL,
                    $comparison_method,
                    null
                );
                break;
            case PasswordListType::UNKNOWN:
                $this->ui_util->sendFailure($this->plugin->txt("config.passwordList.upload.failure"), true);
                $this->showPasswordListUpload($form);
                return;
        }

        if (!$password_list) {
            $this->ui_util->sendFailure($this->plugin->txt("config.passwordList.upload.failure"), true);
            $this->showPasswordListUpload($form);
            return;
        }

        if (!$this->password_list_repo->create($password_list)) {
            $this->ui_util->sendFailure($this->plugin->txt("config.passwordList.upload.failure"), true);
            $this->showPasswordListUpload($form);
            return;
        }

        $this->ui_util->sendSuccess(sprintf(
            $this->plugin->txt("config.passwordList.upload.success"),
            $password_list->getId()
        ), true);
        $this->ctrl->redirectByClass(self::class, PluginConfigCommand::SHOW_PASSWORD_LIST_OVERVIEW->value);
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
                $error_message = $this->plugin->txt("config.passwordList.upload.failure.code.$status_code");
                if (str_starts_with($error_message, "-ui_uihk_")) {
                    $error_message = $this->plugin->txt("config.passwordList.upload.failure");
                }
                throw new Exception($error_message);
            }

            $content = mb_convert_encoding($content, "UTF-8", mb_detect_encoding($content));

            if ($content === false) {
                throw new Exception($this->plugin->txt("config.passwordList.upload.failure.invalidContentType"));
            }

            if ($content === "") {
                throw new Exception($this->plugin->txt("config.passwordList.upload.failure.empty"));
            }

            return str_replace("\r\n", "\n", $content);
        } catch (ilCurlConnectionException) {
            throw new Exception($this->plugin->txt("config.passwordList.upload.failure"));
        }
    }

    /**
     * @throws Exception
     * @return array{file_name: string, content: string}
     * @param array{
     *     name: string,
     *     full_path: string,
     *     type: string,
     *     tmp_name: string,
     *     error: int,
     *     size: int
     * } $file_data
     */
    public function retrieveFilePasswordListContent(array $file_data): array
    {
        $upload_result = null;
        if ($this->upload->hasUploads() && $file_data["error"] === 0) {
            try {
                if (!$this->upload->hasBeenProcessed()) {
                    $this->upload->process();
                }
                $upload_result = $this->upload->getResults()[$file_data["tmp_name"]] ?? null;
            } catch (IllegalStateException) {
                throw new Exception($this->plugin->txt("config.passwordList.upload.failure"));
            }
        }

        if ($upload_result && $upload_result->isOK()) {
            $content = file_get_contents($upload_result->getPath());

            $content = mb_convert_encoding($content, "UTF-8", mb_detect_encoding($content));

            if ($content === false) {
                throw new Exception($this->plugin->txt("config.passwordList.upload.failure.invalidContentType"));
            }

            if ($content === "") {
                throw new Exception($this->plugin->txt("config.passwordList.upload.failure.empty"));
            }

            return [
                "file_name" => $upload_result->getName(),
                "content" => str_replace("\r\n", "\n", $content)
            ];
        }

        throw new Exception($this->plugin->txt("config.passwordList.upload.failure"));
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

            $this->tabs->addSubTab(
                PluginConfigTab::SUB_PASSWORD_LIST_UPLOAD->value,
                $this->plugin->txt("config.tab.passwordList.upload"),
                $this->ctrl->getLinkTargetByClass(self::class, PluginConfigCommand::SHOW_PASSWORD_LIST_UPLOAD->value)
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
