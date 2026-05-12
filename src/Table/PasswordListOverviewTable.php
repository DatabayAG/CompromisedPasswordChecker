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

namespace ILIAS\Plugin\CompromisedPasswordChecker\Table;

use DateTimeImmutable;
use DateTimeZone;
use Generator;
use ilCalendarSettings;
use ilCompromisedPasswordCheckerConfigGUI;
use ilCompromisedPasswordCheckerPlugin;
use ilCtrlInterface;
use ILIAS\Data\Factory as DataFactory;
use ILIAS\Data\Order;
use ILIAS\Data\Range;
use ILIAS\Plugin\CompromisedPasswordChecker\Enum\PasswordListComparisonType;
use ILIAS\Plugin\CompromisedPasswordChecker\Enum\PasswordListType;
use ILIAS\Plugin\CompromisedPasswordChecker\Enum\PluginConfigCommand;
use ILIAS\Plugin\CompromisedPasswordChecker\Enum\TableActionType;
use ILIAS\Plugin\CompromisedPasswordChecker\Model\PasswordList;
use ILIAS\Plugin\CompromisedPasswordChecker\Repository\PasswordListRepository;
use ILIAS\ResourceStorage\Identification\ResourceIdentification;
use ILIAS\ResourceStorage\Services as ResourceStorage;
use ILIAS\UI\Component\Table\Action\Multi as MultiTableAction;
use ILIAS\UI\Component\Table\Action\Single as SingleTableAction;
use ILIAS\UI\Component\Table\Action\Standard as StandardTableAction;
use ILIAS\UI\Component\Table\Data;
use ILIAS\UI\Component\Table\DataRetrieval;
use ILIAS\UI\Component\Table\DataRowBuilder;
use ILIAS\UI\Factory as UIFactory;
use ILIAS\UI\Renderer as UIRenderer;
use ILIAS\UI\URLBuilder;
use ilLogger;
use ilObjUser;
use ilUIService;
use ilUtil;
use Psr\Http\Message\ServerRequestInterface;

class PasswordListOverviewTable implements DataRetrieval
{
    public const ID = "password_list_overview";

    private readonly ilUIService $ui_service;
    private readonly UIFactory $ui_factory;
    private readonly ServerRequestInterface $request;
    private readonly DataFactory $data_factory;
    private readonly ilCtrlInterface $ctrl;
    private readonly Data $table;
    private readonly UIRenderer $ui_renderer;
    private readonly ilObjUser $user;
    private readonly DateTimeZone $user_timezone;
    private readonly ilCompromisedPasswordCheckerPlugin $plugin;
    private readonly PasswordListRepository $repo;
    private readonly ilLogger $logger;
    private readonly ResourceStorage $resource_storage;
    private readonly \ilLanguage $lng;

    public function __construct()
    {
        global $DIC;
        $this->logger = $DIC->logger()->root();
        $this->ui_factory = $DIC->ui()->factory();
        $this->ui_service = $DIC->uiService();
        $this->request = $DIC->http()->request();
        $this->data_factory = new DataFactory();
        $this->ctrl = $DIC->ctrl();
        $this->ui_renderer = $DIC->ui()->renderer();
        $this->user = $DIC->user();
        $this->user_timezone = new DateTimeZone($this->user->getTimeZone());
        $this->plugin = ilCompromisedPasswordCheckerPlugin::getInstance();
        $this->resource_storage = $DIC->resourceStorage();
        $this->lng = $DIC->language();

        $this->table = $this->buildTable();

        $this->repo = new PasswordListRepository($DIC->database());
    }

    public function getRows(
        DataRowBuilder $row_builder,
        array $visible_column_ids,
        Range $range,
        Order $order,
        mixed $additional_viewcontrol_data,
        mixed $filter_data,
        mixed $additional_parameters
    ): Generator {
        [$order_field, $order_direction] = $order->join([], fn($ret, $key, $value) => [$key, $value]);

        $table_rows = $this->buildTableRows($this->repo->readAll(
            [],
            $range,
            $order_field,
            $order_direction
        ));

        foreach ($table_rows as $row) {
            $mapped_row = $row;

            $active = (bool) $row["active"];
            $active_icon = $this->ui_factory->symbol()->icon()->custom(
                ilUtil::getImagePath("standard/icon_" . ($row["active"] ? "checked" : "unchecked") . ".svg"),
                (string) $active
            );
            $mapped_row["active"] = $this->ui_renderer->render($active_icon);

            $mapped_row["file"] = $row["file"]
                ? $this->ui_renderer->render(
                    $this->ui_factory->link()
                        ->standard($this->lng->txt("open"), $row["file"])
                        ->withOpenInNewViewport(true)
                )
                : "";
            $mapped_row["type"] = $this->plugin->txt($row["type"]->toTitleTranslationKey());
            $mapped_row["comparison_type"] = $this->plugin->txt($row["comparison_type"]->toTitleTranslationKey());


            $mapped_row["created_at"] = (new DateTimeImmutable())
                ->setTimestamp((int) $row["created_at"])
                ->setTimezone($this->user_timezone);

            $data_row = $row_builder->buildDataRow((string) $row["id"], $mapped_row);

            $disabled_actions = [];
            $disabled_actions[] = $active ? "activate" : "deactivate";

            if ($row["type"] === PasswordListType::HAVE_I_BEEN_PWNED) {
                $disabled_actions = array_merge(
                    $disabled_actions,
                    [
                        "activate",
                        "deactivate",
                        "update_password_list_comparison_type"
                    ]
                );
            }

            if ($row["type"] !== PasswordListType::URL) {
                $disabled_actions[] = "update_url_password_list";
                $disabled_actions[] = "update_url_password_list_multi";
            }

            if ($row["type"] !== PasswordListType::FILE) {
                $disabled_actions[] = "update_file_password_list";
            }

            if ($row["type"] !== PasswordListType::MANUAL) {
                $disabled_actions[] = "update_manual_password_list";
            }

            foreach ($disabled_actions as $disabled_action) {
                $data_row = $data_row->withDisabledAction($disabled_action);
            }

            yield $data_row;
        }
    }

    public function getTotalRowCount(mixed $additional_viewcontrol_data, mixed $filter_data, mixed $additional_parameters): ?int
    {

        return $this->repo->getCount();
    }

    private function buildTable(): Data
    {
        $ui_table = $this->ui_factory->table();

        if ((int) $this->user->getTimeFormat() === ilCalendarSettings::TIME_FORMAT_12) {
            $date_format = $this->data_factory->dateFormat()->withTime12($this->user->getDateFormat());
        } else {
            $date_format = $this->data_factory->dateFormat()->withTime24($this->user->getDateFormat());
        }

        return $ui_table->data(
            $this,
            "",
            [
                "id" => $ui_table->column()
                    ->number($this->plugin->txt("config.passwordList.overview.table.id")),
                "name" => $ui_table->column()
                    ->text($this->plugin->txt("config.passwordList.overview.table.name")),
                "created_at" => $ui_table->column()
                    ->date(
                        $this->plugin->txt("config.passwordList.overview.table.createdAt"),
                        $date_format
                    ),
                "file" => $ui_table->column()
                    ->text($this->plugin->txt("config.passwordList.overview.table.file"))
                    ->withIsSortable(false),
                "active" => $ui_table->column()
                    ->status($this->plugin->txt("config.passwordList.overview.table.active")),
                "type" => $ui_table->column()
                    ->text($this->plugin->txt("config.passwordList.overview.table.type")),
                "comparison_type" => $ui_table->column()
                    ->text($this->plugin->txt("config.passwordList.overview.table.comparison_type")),
            ],
            $this
        )
            ->withOrder(new Order("created_at", Order::DESC))
            ->withId(self::ID)
            ->withActions([
                "delete" => $this->buildTableAction(
                    $this->plugin->txt("config.passwordList.overview.action.delete"),
                    "delete",
                    PluginConfigCommand::SHOW_CONFIRM_DELETE_PASSWORD_LIST
                ),
                "activate" => $this->buildTableAction(
                    $this->plugin->txt("config.passwordList.overview.action.activate"),
                    "activate",
                    PluginConfigCommand::ACTIVATE_PASSWORD_LIST
                ),
                "deactivate" => $this->buildTableAction(
                    $this->plugin->txt("config.passwordList.overview.action.deactivate"),
                    "deactivate",
                    PluginConfigCommand::DEACTIVATE_PASSWORD_LIST
                ),
                "update_url_password_list" => $this->buildTableAction(
                    $this->plugin->txt("config.passwordList.overview.action.update.passwordList.url"),
                    "update_url_password_list",
                    PluginConfigCommand::UPDATE_URL_PASSWORD_LIST,
                    TableActionType::SINGLE
                ),
                "update_url_password_list_multi" => $this->buildTableAction(
                    $this->plugin->txt("config.passwordList.overview.action.update.passwordList.url.multi"),
                    "update_url_password_list_multi",
                    PluginConfigCommand::UPDATE_URL_PASSWORD_LIST,
                    TableActionType::MULTI
                ),
                "update_file_password_list" => $this->buildTableAction(
                    $this->plugin->txt("config.passwordList.overview.action.update.passwordList.file"),
                    "update_file_password_list",
                    PluginConfigCommand::SHOW_UPDATE_FILE_PASSWORD_LIST,
                    TableActionType::SINGLE
                ),
                "update_manual_password_list" => $this->buildTableAction(
                    $this->plugin->txt("config.passwordList.overview.action.update.passwordList.manual"),
                    "update_manual_password_list",
                    PluginConfigCommand::SHOW_UPDATE_MANUAL_PASSWORD_LIST,
                    TableActionType::SINGLE
                ),
                "update_password_list_comparison_type" => $this->buildTableAction(
                    $this->plugin->txt("config.passwordList.overview.action.update.passwordList.comparisonType"),
                    "update_password_list_comparison_type",
                    PluginConfigCommand::SHOW_UPDATE_PASSWORD_LIST_COMPARISON_TYPE,
                    TableActionType::SINGLE
                )
            ])
            ->withRequest($this->request);
    }

    /**
     * @param PasswordList[] $password_lists
     * @return list<array{
     *     id: int,
     *     name: string,
     *     created_at: int,
     *     file: string,
     *     active: bool,
     *     type: PasswordListType,
     *     comparison_type: PasswordListComparisonType
     * }>
     */
    private function buildTableRows(array $password_lists): array
    {
        $table_rows = [];

        foreach ($password_lists as $password_list) {
            $table_rows[] = [
                "id" => $password_list->getId(),
                "name" => $password_list->getName(),
                "created_at" => $password_list->getCreatedAt()->getTimestamp(),
                "file" => $this->resource_storage->consume()->src(new ResourceIdentification($password_list->getRid()))->getSrc(),
                "active" => $password_list->isActive(),
                "type" => $password_list->getType(),
                "comparison_type" => $password_list->getComparisonType(),
            ];
        }

        return $table_rows;
    }

    private function buildTableAction(string $title, string $parameter, PluginConfigCommand $cmd, TableActionType $type = TableActionType::STANDARD): StandardTableAction|SingleTableAction|MultiTableAction
    {
        $url_builder = new URLBuilder($this->data_factory->uri(ILIAS_HTTP_PATH . "/" . $this->ctrl->getLinkTargetByClass(
            ilCompromisedPasswordCheckerConfigGUI::class,
            $cmd->value
        )));

        [$url_builder, $action_token, $row_token] = $url_builder->acquireParameters(
            [ilCompromisedPasswordCheckerPlugin::ID],
            "table_action",
            "pass_list_id"
        );

        switch ($type) {
            default:
                return $this->ui_factory->table()->action()->standard(
                    $title,
                    $url_builder->withParameter($action_token, $parameter),
                    $row_token
                );
            case TableActionType::SINGLE:
                return $this->ui_factory->table()->action()->single(
                    $title,
                    $url_builder->withParameter($action_token, $parameter),
                    $row_token
                );
            case TableActionType::MULTI:
                return $this->ui_factory->table()->action()->multi(
                    $title,
                    $url_builder->withParameter($action_token, $parameter),
                    $row_token
                );
        }
    }

    public function render(): string
    {
        return $this->ui_renderer->render([$this->table]);
    }
}
