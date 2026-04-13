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
        "created_at" => [
            "type" => ilDBConstants::T_CLOB,
            "notnull" => true
        ],
        "rid" => [
            "type" => ilDBConstants::T_CLOB,
            "notnull" => true
        ],
        "active" => [
            "type" => ilDBConstants::T_INTEGER,
            "notnull" => true,
            "length" => 1,
        ],
    ]);
    $ilDB->addPrimaryKey("cpc_pass_list", ["id"]);
    $ilDB->createSequence("cpc_pass_list");
}
?>
<#2>
<?php
if ($ilDB->tableExists("cpc_pass_list")) {
    $ilDB->addTableColumn("cpc_pass_list", "url", [
        "type" => ilDBConstants::T_TEXT,
        "length" => 256,
        "notnull" => false,
    ]);
}
?>
<#3>
<?php
if ($ilDB->tableExists("cpc_pass_list")) {
    $ilDB->addTableColumn("cpc_pass_list", "name", [
        "type" => ilDBConstants::T_TEXT,
        "length" => 256,
        "notnull" => true,
    ]);
}
?>
<#4>
<?php
if (
        $ilDB->tableExists("cpc_pass_list")
    && !$ilDB->tableColumnExists("cpc_pass_list", "type")
) {
    $ilDB->addTableColumn("cpc_pass_list", "type", [
        "type" => ilDBConstants::T_TEXT,
        "length" => 64,
        "notnull" => true,
    ]);
}
?>
