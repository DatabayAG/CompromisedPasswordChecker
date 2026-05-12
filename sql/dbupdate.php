<#1>
<?php
/** @var $ilDB \ilDBInterface */
if (!$ilDB->tableExists("cpc_pass_list")) {
    $ilDB->createTable("cpc_pass_list", [
        "id" => [
            "type" => ilDBConstants::T_INTEGER,
            "length" => 8,
            "notnull" => true,
        ],
        "name" => [
            "type" => ilDBConstants::T_TEXT,
            "length" => 256,
            "notnull" => true,
        ],
        "type" => [
            "type" => ilDBConstants::T_TEXT,
            "length" => 64,
            "notnull" => true,
        ],
        "created_at" => [
            "type" => ilDBConstants::T_CLOB,
            "notnull" => true
        ],
        "rid" => [
            "type" => ilDBConstants::T_CLOB,
            "notnull" => true
        ],
        "url" => [
            "type" => ilDBConstants::T_TEXT,
            "length" => 256,
            "notnull" => false,
        ],
        "active" => [
            "type" => ilDBConstants::T_INTEGER,
            "notnull" => true,
            "length" => 1,
            "default" => 0,
        ],
    ]);
    $ilDB->addPrimaryKey("cpc_pass_list", ["id"]);
    $ilDB->createSequence("cpc_pass_list");
}
?>
<#2>
<?php
use ILIAS\Plugin\CompromisedPasswordChecker\Enum\PasswordListComparisonType;

if ($ilDB->tableExists("cpc_pass_list") && !$ilDB->tableColumnExists("cpc_pass_list", "comparison_type")) {
    $ilDB->addTableColumn(
        "cpc_pass_list",
        "comparison_type",
        [
            "type" => ilDBConstants::T_TEXT,
            "length" => 32,
            "notnull" => true,
            "default" => PasswordListComparisonType::EQUALS->value
        ]
    );
}
?>
