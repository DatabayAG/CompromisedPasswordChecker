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
use ILIAS\HTTP\Services;
use ILIAS\Plugin\CompromisedPasswordChecker\Enum\PasswordListType;
use ILIAS\Plugin\CompromisedPasswordChecker\Enum\PluginConfigCommand;
use ILIAS\Plugin\CompromisedPasswordChecker\Enum\PluginConfigTab;
use ILIAS\Plugin\CompromisedPasswordChecker\Enum\SupportedContentTypes;
use ILIAS\Plugin\CompromisedPasswordChecker\Form\PasswordListUploadForm;
use ILIAS\Plugin\CompromisedPasswordChecker\Form\PluginConfigForm;
use ILIAS\Plugin\CompromisedPasswordChecker\Model\PasswordList;
use ILIAS\Plugin\CompromisedPasswordChecker\Repository\PasswordListRepository;
use ILIAS\Plugin\CompromisedPasswordChecker\Stakeholder\PasswordListUploadStakeholder;
use ILIAS\Plugin\CompromisedPasswordChecker\Table\PasswordListOverviewTable;
use ILIAS\Plugin\CompromisedPasswordChecker\Utils\UiUtil;
use ILIAS\Refinery\Factory;
use ILIAS\ResourceStorage\Identification\ResourceIdentification;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\RedirectionExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\ServerExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use ILIAS\FileUpload\FileUpload;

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
    private PasswordListRepository $password_list_repo;
    private ILIAS\ResourceStorage\Services $resource_storage;
    private FileUpload $upload;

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
        $this->password_list_repo = PasswordListRepository::getInstance();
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

        //ToDo: save into plugin_config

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
        $post_var = "pass_list_id";
        $password_list_ids = $this->http->wrapper()->query()->retrieve(
            $post_var,
            $this->refinery->byTrying([
                $this->refinery->kindlyTo()->listOf($this->refinery->kindlyTo()->int()),
                $this->refinery->always([]),
            ])
        );

        if ($password_list_ids === []) {
            $this->ui_util->sendFailure($this->plugin->txt("general.plugin.requiredParameterMissing"), true);
            $this->ctrl->redirectByClass(self::class, PluginConfigCommand::SHOW_PASSWORD_LIST_OVERVIEW->value);
        }

        $confirmation = new ilConfirmationGUI();
        $confirmation->setFormAction(
            $this->ctrl->getFormActionByClass(
                self::class,
                PluginConfigCommand::SHOW_PASSWORD_LIST_OVERVIEW->value
            )
        );

        foreach ($password_list_ids as $password_list_id) {
            $confirmation->addItem($post_var . "[]", (string) $password_list_id, (string) $password_list_id);
        }

        $confirmation->setHeaderText($this->plugin->txt("config.passwordList.overview.delete.confirm"));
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
        $post_var = "pass_list_id";
        $password_list_ids = $this->http->wrapper()->post()->retrieve(
            $post_var,
            $this->refinery->byTrying([
                $this->refinery->kindlyTo()->listOf($this->refinery->kindlyTo()->int()),
                $this->refinery->always([]),
            ])
        );

        if ($password_list_ids === []) {
            $this->ui_util->sendFailure($this->plugin->txt("general.plugin.requiredParameterMissing"), true);
            $this->ctrl->redirectByClass(self::class, PluginConfigCommand::SHOW_PASSWORD_LIST_OVERVIEW->value);
        }

        $ids_deleted = [];
        $ids_not_deleted = [];
        foreach ($password_list_ids as $password_list_id) {
            $password_list = $this->password_list_repo->read($password_list_id);
            if (!$password_list) {
                $ids_not_deleted[] = $password_list->getId();
                continue;
            }
            $this->resource_storage->manage()->remove(
                new ResourceIdentification($password_list->getRid()),
                new PasswordListUploadStakeholder()
            );

            if (!$this->password_list_repo->delete($password_list_id)) {
                $ids_not_deleted[] = $password_list_id;
                continue;
            }
            $ids_deleted[] = $password_list_id;
        }

        if ($ids_not_deleted !== []) {
            $this->ui_util->sendFailure(sprintf(
                $this->plugin->txt("config.passwordList.overview.delete.failure"),
                implode("<br>", array_map(static function (int $id): string {
                    return "<li>$id</li>";
                }, $ids_not_deleted))
            ), true);
        }

        if ($ids_deleted !== []) {
            $this->ui_util->sendSuccess(sprintf(
                $this->plugin->txt("config.passwordList.overview.delete.success"),
                implode("<br>", array_map(static function (int $id): string {
                    return "<li>$id</li>";
                }, $ids_deleted))
            ), true);
        }

        $this->ctrl->redirectByClass(self::class, PluginConfigCommand::SHOW_PASSWORD_LIST_OVERVIEW->value);
    }

    public function activatePasswordList(): void
    {
        $password_list = $this->getPasswordListFromQuery();
        $password_list->setActive(true);
        if ($this->password_list_repo->update($password_list)) {
            $this->ui_util->sendSuccess($this->plugin->txt("general.update.success"), true);
        } else {
            $this->ui_util->sendFailure($this->plugin->txt("general.update.failed"), true);
        }

        $this->ctrl->redirectByClass(self::class, PluginConfigCommand::SHOW_PASSWORD_LIST_OVERVIEW->value);
    }

    public function deactivatePasswordList(): void
    {
        $password_list = $this->getPasswordListFromQuery();
        $password_list->setActive(false);
        if ($this->password_list_repo->update($password_list)) {
            $this->ui_util->sendSuccess($this->plugin->txt("general.update.success"), true);
        } else {
            $this->ui_util->sendFailure($this->plugin->txt("general.update.failed"), true);
        }

        $this->ctrl->redirectByClass(self::class, PluginConfigCommand::SHOW_PASSWORD_LIST_OVERVIEW->value);
    }

    private function getPasswordListFromQuery(): PasswordList
    {
        $password_list_id = $this->http->wrapper()->query()->retrieve(
            "pass_list_id",
            $this->refinery->byTrying([
                $this->refinery->kindlyTo()->int(),
                $this->refinery->always(null),
            ])
        );

        if ($password_list_id === null) {
            $this->ui_util->sendFailure($this->plugin->txt("general.plugin.requiredParameterMissing"), true);
            $this->ctrl->redirectByClass(self::class, PluginConfigCommand::SHOW_PASSWORD_LIST_OVERVIEW->value);
        }

        $password_list = $this->password_list_repo->read($password_list_id);

        if (!$password_list) {
            $this->ui_util->sendFailure($this->plugin->txt("general.update.failed"), true);
            $this->ctrl->redirectByClass(self::class, PluginConfigCommand::SHOW_PASSWORD_LIST_OVERVIEW->value);
        }

        return $password_list;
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

        $password_list = null;
        switch ($method) {
            case PasswordListType::URL:
                $url = $form->getInput("url");
                $http_client = HttpClient::create();

                try {
                    $response = $http_client->request(
                        "GET",
                        $url
                    );

                    $status_code = $response->getStatusCode();

                    if ($status_code !== 200) {
                        $error_message = $this->plugin->txt("config.passwordList.upload.failure.code.$status_code");
                        if (str_starts_with($error_message, "-ui_uihk_")) {
                            $error_message = $this->plugin->txt("config.passwordList.upload.failure");
                        }
                        $this->ui_util->sendFailure($error_message, true);
                        $this->showPasswordListUpload($form);
                        return;
                    }

                    $content_type = $response->getHeaders()["content-type"][0];

                    if (SupportedContentTypes::tryFrom($content_type) === null) {
                        $this->ui_util->sendFailure(sprintf(
                            $this->plugin->txt("config.passwordList.upload.failure.invalidContentType"),
                            $content_type,
                            implode("<br>", array_map(static function (SupportedContentTypes $content_type): string {
                                return "<li>$content_type->value</li>";
                            }, SupportedContentTypes::cases()))
                        ), true);
                        $this->showPasswordListUpload($form);
                        return;
                    }

                    $content = $response->getContent();

                    if (!$content) {
                        $this->ui_util->sendFailure($this->plugin->txt("config.passwordList.upload.failure.empty"), true);
                        $this->showPasswordListUpload($form);
                        return;
                    }

                    $content = str_replace("\r\n", "\n", $content);


                    $rid = $this->resource_storage->manage()->stream(
                        Streams::ofString($content),
                        new PasswordListUploadStakeholder()
                    );

                    $password_list = new PasswordList(
                        basename($url),
                        new DateTime(),
                        $rid->serialize(),
                        false,
                        PasswordListType::URL,
                        $url
                    );
                } catch (TransportExceptionInterface|ClientExceptionInterface|RedirectionExceptionInterface|ServerExceptionInterface) {
                    $this->ui_util->sendFailure($this->plugin->txt("config.passwordList.upload.failure"), true);
                    $this->showPasswordListUpload($form);
                    return;
                }

                break;
            case PasswordListType::FILE:
                $file_data = $form->getInput("file");
                if ($this->upload->hasUploads() && $file_data["error"] === 0) {
                    try {
                        if (!$this->upload->hasBeenProcessed()) {
                            $this->upload->process();
                        }
                        $upload_results = $this->upload->getResults();
                    } catch (IllegalStateException) {
                        $this->ui_util->sendFailure($this->plugin->txt("config.passwordList.upload.failure"), true);
                        $this->showPasswordListUpload($form);
                        return;
                    }
                }

                $upload_result = $upload_results[$file_data["tmp_name"]] ?? null;

                if ($upload_result && $upload_result->isOK()) {
                    $content = file_get_contents($upload_result->getPath());
                    $content = str_replace("\r\n", "\n", $content);

                    $rid = $this->resource_storage->manage()->stream(
                        Streams::ofString($content),
                        new PasswordListUploadStakeholder()
                    );

                    $password_list = new PasswordList(
                        $upload_result->getName(),
                        new DateTime(),
                        $rid->serialize(),
                        false,
                        PasswordListType::FILE,
                        null
                    );
                    break;
                }

                break;
            case PasswordListType::MANUAL:
                $content = $form->getInput("entries");
                $content = str_replace("\r\n", "\n", $content);

                $rid = $this->resource_storage->manage()->stream(
                    Streams::ofString($content),
                    new PasswordListUploadStakeholder()
                );

                $password_list = new PasswordList(
                    "manual.txt",
                    new DateTime(),
                    $rid->serialize(),
                    false,
                    PasswordListType::MANUAL,
                    null
                );
                break;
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
