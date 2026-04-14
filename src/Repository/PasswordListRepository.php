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

namespace ILIAS\Plugin\CompromisedPasswordChecker\Repository;

use DateTime;
use ilDBConstants;
use ilDBInterface;
use ILIAS\Data\Range;
use ILIAS\Plugin\CompromisedPasswordChecker\Enum\PasswordListType;
use ILIAS\Plugin\CompromisedPasswordChecker\Model\PasswordList;

class PasswordListRepository
{
    private static ?PasswordListRepository $instance = null;
    protected ilDBInterface $db;

    /** @var string */
    public const TABLE_NAME = "cpc_pass_list";

    public function __construct(?ilDBInterface $db = null)
    {
        if ($db) {
            $this->db = $db;
        } else {
            global $DIC;
            $this->db = $DIC->database();
        }
    }

    public static function getInstance(?ilDBInterface $db = null): self
    {
        if (self::$instance) {
            return self::$instance;
        }
        return self::$instance = new self($db);
    }

    /**
     * @return PasswordList[]
     */
    public function readAll(
        array $additional_where_clauses = [],
        ?Range $range = null,
        string $order_field = "created_at",
        string $order_direction = "DESC",
    ): array {

        if ($range) {
            $this->db->setLimit($range->getLength(), $range->getStart());
        }

        $result = $this->db->query(
            "SELECT * FROM " . self::TABLE_NAME
            . (
                $additional_where_clauses === []
                ? ""
                : " WHERE " . implode(" AND ", $additional_where_clauses)
            )
            . " ORDER BY " . $order_field . " " . $order_direction
        );

        $data = [];
        while ($row = $this->db->fetchAssoc($result)) {
            $data[] = $this->map($row);
        }

        return $data;
    }

    public function read(int $id): ?PasswordList
    {
        $result = $this->db->queryF(
            "SELECT * FROM " . self::TABLE_NAME . " WHERE id = %s",
            [ilDBConstants::T_INTEGER],
            [$id]
        );

        $row = $this->db->fetchAssoc($result);
        if (!$row) {
            return null;
        }

        return $this->map($row);
    }

    public function create(PasswordList $password_list): bool
    {
        $password_list->setId($this->db->nextId(self::TABLE_NAME));
        return $this->db->manipulateF(
            "INSERT INTO " . self::TABLE_NAME . " (id, name, created_at, rid, active, url, type) VALUES (%s, %s, %s, %s, %s, %s, %s)",
            [
                    ilDBConstants::T_INTEGER,
                    ilDBConstants::T_TEXT,
                    ilDBConstants::T_CLOB,
                    ilDBConstants::T_CLOB,
                    ilDBConstants::T_INTEGER,
                    ilDBConstants::T_TEXT,
                    ilDBConstants::T_TEXT
                ],
            [
                    $password_list->getId(),
                    $password_list->getName(),
                    $password_list->getCreatedAt()->getTimestamp(),
                    $password_list->getRid(),
                    $password_list->isActive(),
                    $password_list->getUrl(),
                    $password_list->getType()->value
                ]
        ) === 1;
    }

    public function update(PasswordList $password_list): bool
    {
        return $this->db->update(
            self::TABLE_NAME,
            [
                    "name" => [ilDBConstants::T_TEXT, $password_list->getName()],
                    "created_at" => [ilDBConstants::T_CLOB, $password_list->getCreatedAt()->getTimestamp()],
                    "rid" => [ilDBConstants::T_CLOB, $password_list->getRid()],
                    "active" => [ilDBConstants::T_INTEGER, $password_list->isActive()],
                    "url" => [ilDBConstants::T_TEXT, $password_list->getUrl()],
                    "type" => [ilDBConstants::T_TEXT, $password_list->getType()->value],
                ],
            ["id" => [ilDBConstants::T_INTEGER, $password_list->getId()]]
        ) === 1;
    }

    public function exists(int $id): bool
    {
        $result = $this->db->queryF(
            "SELECT 1 AS exist FROM " . self::TABLE_NAME . " WHERE id = %s",
            [ilDBConstants::T_INTEGER],
            [$id]
        );

        return (bool) $this->db->fetchAssoc($result)["exist"];
    }

    public function delete(int $id): bool
    {
        return $this->db->manipulateF(
            "DELETE FROM " . self::TABLE_NAME
                . " WHERE id = %s",
            [ilDBConstants::T_INTEGER],
            [$id]
        ) === 1;
    }

    public function getCount(): int
    {
        $result = $this->db->query("SELECT COUNT(id) as count FROM " . self::TABLE_NAME);
        return (int) $this->db->fetchAssoc($result)["count"];
    }

    private function map(array $row): PasswordList
    {
        return (new PasswordList(
            $row["name"],
            (new DateTime())->setTimestamp((int) $row["created_at"]),
            $row["rid"],
            (bool) $row["active"],
            PasswordListType::tryFrom($row["type"]) ?? PasswordListType::INVALID,
            $row["url"]
        ))->setId((int) $row["id"]);
    }
}
