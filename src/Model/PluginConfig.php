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

use ILIAS\Plugin\Libraries\IliasConfigLoader\Model\Config\SettingsConfig;

class PluginConfig extends SettingsConfig
{
    private bool $query_haveibeenpwned = false;

    public function isQueryHaveibeenpwned(): bool
    {
        return $this->query_haveibeenpwned;
    }

    public function setQueryHaveibeenpwned(bool $query_haveibeenpwned): self
    {
        $this->query_haveibeenpwned = $query_haveibeenpwned;
        return $this;
    }
}
