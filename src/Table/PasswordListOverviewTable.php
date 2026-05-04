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
use ILIAS\Plugin\CompromisedPasswordChecker\Enum\PasswordListType;
use ILIAS\Plugin\CompromisedPasswordChecker\Enum\PluginConfigCommand;
use ILIAS\Plugin\CompromisedPasswordChecker\Model\PasswordList;
use ILIAS\Plugin\CompromisedPasswordChecker\Repository\PasswordListRepository;
use ILIAS\ResourceStorage\Identification\ResourceIdentification;
use ILIAS\ResourceStorage\Services as ResourceStorage;
use ILIAS\UI\Component\Table\Data;
use ILIAS\UI\Component\Table\DataRetrieval;
use ILIAS\UI\Component\Table\DataRowBuilder;
use ILIAS\UI\Factory as UIFactory;
use ILIAS\UI\Renderer as UIRenderer;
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
            $active_icon = $this->ui_factory->symbol()->icon()->custom(
                ilUtil::getImagePath("standard/icon_" . ($row["active"] ? "checked" : "unchecked") . ".svg"),
                (string) $row["active"]
            );
            $row["active"] = $this->ui_renderer->render($active_icon);

            $row["url"] = $row["url"]
                ? $this->ui_renderer->render(
                    $this->ui_factory->link()
                        ->standard($this->lng->txt("open"), $row["url"])
                        ->withOpenInNewViewport(true)
                )
                : "";

            $row["created_at"] = (new DateTimeImmutable())
                ->setTimestamp((int) $row["created_at"])
                ->setTimezone($this->user_timezone);

            yield $row_builder->buildDataRow((string) $row["id"], $row);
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
                "url" => $ui_table->column()
                    ->text($this->plugin->txt("config.passwordList.overview.table.url"))
                    ->withIsSortable(false),
                "active" => $ui_table->column()
                    ->status($this->plugin->txt("config.passwordList.overview.table.active")),
                "type" => $ui_table->column()
                    ->text($this->plugin->txt("config.passwordList.overview.table.type")),
                "comparison_type" => $ui_table->column()
                    ->text($this->plugin->txt("config.passwordList.overview.table.comparison_type")),
                "actions" => $ui_table->column()
                    ->status($this->plugin->txt("config.passwordList.overview.table.actions"))
                    ->withIsSortable(false),
            ],
            $this
        )
            ->withOrder(new Order("created_at", Order::DESC))
            ->withId(self::ID)
            ->withRequest($this->request);
    }

    /**
     * @param PasswordList[] $password_lists
     * @return list<array{id: int, name: string, created_at: int, url: string, active: bool}>
     */
    private function buildTableRows(array $password_lists): array
    {
        $table_rows = [];

        foreach ($password_lists as $password_list) {
            $this->ctrl->setParameterByClass(
                ilCompromisedPasswordCheckerConfigGUI::class,
                "pass_list_id",
                $password_list->getId()
            );
            $actions = [
                "delete" => $this->ui_factory->link()->standard(
                    $this->plugin->txt("config.passwordList.overview.delete"),
                    $this->ctrl->getLinkTargetByClass(
                        ilCompromisedPasswordCheckerConfigGUI::class,
                        PluginConfigCommand::SHOW_CONFIRM_DELETE_PASSWORD_LIST->value
                    )
                ),
                "activate" => $this->ui_factory->link()->standard(
                    $this->plugin->txt("config.passwordList.overview.activate"),
                    $this->ctrl->getLinkTargetByClass(
                        ilCompromisedPasswordCheckerConfigGUI::class,
                        PluginConfigCommand::ACTIVATE_PASSWORD_LIST->value
                    )
                ),
                "deactivate" => $this->ui_factory->link()->standard(
                    $this->plugin->txt("config.passwordList.overview.deactivate"),
                    $this->ctrl->getLinkTargetByClass(
                        ilCompromisedPasswordCheckerConfigGUI::class,
                        PluginConfigCommand::DEACTIVATE_PASSWORD_LIST->value
                    )
                )
            ];

            if ($password_list->isActive()) {
                unset($actions["activate"]);
            } else {
                unset($actions["deactivate"]);
            }

            $url = $password_list->getUrl();

            if (in_array($password_list->getType(), [PasswordListType::MANUAL, PasswordListType::FILE], true)) {
                $url = $this->resource_storage->consume()->src(new ResourceIdentification($password_list->getRid()))->getSrc();
            }

            $table_rows[] = [
                "id" => $password_list->getId(),
                "name" => $password_list->getName(),
                "created_at" => $password_list->getCreatedAt()->getTimestamp(),
                "url" => $url,
                "active" => $password_list->isActive(),
                "type" => $this->plugin->txt("config.passwordList.upload.method.{$password_list->getType()->value}.title"),
                "comparison_type" => $this->plugin->txt($password_list->getComparisonType()->toTitleTranslationKey()),
                "actions" => $this->ui_renderer->render($this->ui_factory->dropdown()->standard($actions))
            ];
        }

        return $table_rows;
    }

    public function render(): string
    {
        return $this->ui_renderer->render([$this->table]);
    }
}
