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

namespace ILIAS\Plugin\CompromisedPasswordChecker\Model;

use DateTime;
use ILIAS\Plugin\CompromisedPasswordChecker\Enum\PasswordListComparisonType;
use ILIAS\Plugin\CompromisedPasswordChecker\Enum\PasswordListType;
use ILIAS\ResourceStorage\Identification\ResourceIdentification;

class PasswordList implements \Stringable
{
    private int $id;
    private string $content = "";

    public function __construct(
        private string $name,
        private readonly DateTime $created_at,
        private readonly string $rid,
        private bool $active,
        private readonly PasswordListType $type,
        private PasswordListComparisonType $comparison_type,
        private readonly ?string $url = null,
    ) {
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function setId(int $id): self
    {
        $this->id = $id;
        return $this;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): self
    {
        $this->name = $name;
        return $this;
    }

    public function getCreatedAt(): DateTime
    {
        return $this->created_at;
    }

    public function getRid(): string
    {
        return $this->rid;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): self
    {
        $this->active = $active;
        return $this;
    }

    public function getType(): PasswordListType
    {
        return $this->type;
    }

    public function getComparisonType(): PasswordListComparisonType
    {
        return $this->comparison_type;
    }

    public function setComparisonType(PasswordListComparisonType $comparison_type): self
    {
        $this->comparison_type = $comparison_type;
        return $this;
    }

    public function getUrl(): ?string
    {
        return $this->url;
    }

    public function getFileContent(): string
    {
        if (!$this->content) {
            global $DIC;

            $this->content = $DIC->resourceStorage()
                ->consume()
                ->stream(new ResourceIdentification($this->getRid()))
                ->getStream()
                ->getContents();
        }

        return $this->content;
    }

    public function __toString(): string
    {
        return "{$this->getId()} | {$this->getName()} | {$this->getType()->value} | {$this->getComparisonType()->value}";
    }
}
