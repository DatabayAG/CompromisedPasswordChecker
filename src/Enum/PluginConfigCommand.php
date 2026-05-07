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

namespace ILIAS\Plugin\CompromisedPasswordChecker\Enum;

enum PluginConfigCommand: string
{
    case SHOW_SETTINGS = "showSettings";
    case SAVE_SETTINGS = "saveSettings";

    case SHOW_PASSWORD_LIST_OVERVIEW = "showPasswordListOverview";
    case SHOW_CONFIRM_DELETE_PASSWORD_LIST = "showConfirmDeletePasswordList";
    case DELETE_PASSWORD_LIST = "deletePasswordList";

    case SHOW_PASSWORD_LIST_UPLOAD = "showPasswordListUpload";
    case SAVE_PASSWORD_LIST_UPLOAD = "savePasswordListUpload";

    case ACTIVATE_PASSWORD_LIST = "activatePasswordList";
    case DEACTIVATE_PASSWORD_LIST = "deactivatePasswordList";

    case UPDATE_URL_PASSWORD_LIST = "updateUrlPasswordList";

    case SHOW_UPDATE_FILE_PASSWORD_LIST = "showUpdateFilePasswordList";
    case SAVE_UPDATE_FILE_PASSWORD_LIST = "saveUpdateFilePasswordList";

    case SHOW_UPDATE_MANUAL_PASSWORD_LIST = "showUpdateManualPasswordList";
    case SAVE_UPDATE_MANUAL_PASSWORD_LIST = "saveUpdateManualPasswordList";

    case SHOW_UPDATE_PASSWORD_LIST_COMPARISON_TYPE = "showUpdatePasswordListComparisonType";
    case SAVE_UPDATE_PASSWORD_LIST_COMPARISON_TYPE = "saveUpdatePasswordListComparisonType";

}
