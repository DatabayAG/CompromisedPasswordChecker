<?php

chdir(__DIR__);
$ilias_main_directory = './';
while (!file_exists($ilias_main_directory . 'ilias.ini.php')) {
    $ilias_main_directory .= '../';
}
chdir($ilias_main_directory);

require_once './vendor/composer/vendor/autoload.php';
require_once  './artifacts/bootstrap_default.php';

try {
    if ($_GET["cmd"] !== "checkPasswordBeforeSubmit") {
        throw new Exception("No command received");
    }

    ilSession::set("used_external_auth_mode", "cpc-password-check");
    ilContext::init(ilContext::CONTEXT_SOAP);
    entry_point('ILIAS Legacy Initialisation Adapter');
    ilContext::init(ilContext::CONTEXT_WEB);

    $plugin = ilCompromisedPasswordCheckerPlugin::getInstance();
    $plugin->checkPasswordBeforeSubmitRequest();
} catch (Throwable $ex) {
    echo $ex->getMessage();
    exit;
}
