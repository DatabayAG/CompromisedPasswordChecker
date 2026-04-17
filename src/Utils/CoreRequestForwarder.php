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

namespace ILIAS\Plugin\CompromisedPasswordChecker\Utils;

use ilCtrlException;
use ilCtrlInterface;
use ILIAS\Filesystem\Stream\Streams;
use ILIAS\HTTP\GlobalHttpState;
use ILIAS\HTTP\Response\Sender\ResponseSendingException;
use ilLegacyFormElementsUtil;
use ilUtil;

class CoreRequestForwarder
{
    private readonly GlobalHttpState $http;

    public function __construct(private readonly ilCtrlInterface $ctrl, GlobalHttpState $http)
    {
        $this->http = $http;
    }

    private function flatten(array $post, string $prefix = ''): array
    {
        $result = [];
        foreach ($post as $key => $value) {
            if (is_array($value)) {
                $result += $this->flatten($value, $prefix . $key . '.');
            } else {
                $result[$prefix . $key] = $value;
            }
        }

        return $result;
    }

    private function post2HtmlName(array $post): array
    {
        $result = [];
        $flattened = $this->flatten($post);
        foreach ($flattened as $key => $value) {
            $parts = explode('.', (string) $key);
            $i = 0;
            $new_key = '';
            foreach ($parts as $part) {
                if ($i !== 0) {
                    $part = '[' . $part . ']';
                }
                $new_key .= $part;
                $i++;
            }
            $result[$new_key] = $value;
        }

        return $result;
    }

    /**
     * @param string[] $class_array
     * @throws ilCtrlException
     */
    public function forwardGet(string $command, array $class_array): void
    {
        $cmd_class = $class_array[count($class_array) - 1];
        foreach ($this->http->request()->getQueryParams() as $param_name => $param_value) {
            $this->ctrl->setParameterByClass($cmd_class, $param_name, $param_value);
        }
        $this->ctrl->redirectByClass(
            $class_array,
            $command
        );
    }

    /**
     * @param list<string> $fields_to_exclude
     * @throws ResponseSendingException
     */
    public function forwardPostUrl(string $url, ?string $cmd = null, array $fields_to_exclude = []): void
    {
        $fields = '';
        foreach ($this->post2HtmlName((array) $this->http->request()->getParsedBody()) as $param_name => $param_value) {
            if (in_array($param_name, $fields_to_exclude, true)) {
                continue;
            }
            $fields .= '<input type="hidden" name="' . $param_name . '" value="' . ilLegacyFormElementsUtil::prepareFormOutput(ilUtil::stripSlashes($param_value)) . '" />';
        }

        if ($cmd !== null) {
            $fields .= '<input type="hidden" name="cmd[' . ilLegacyFormElementsUtil::prepareFormOutput(ilUtil::stripSlashes($cmd)) . ']" value="1" />';
        }

        $post = <<<MSG
<!DOCTYPE html>
<html lang="en">
    <body onload="document.forms[0].submit()">
        <form method="post" action="$url">
            $fields
        </form>
    </body>
</html>
MSG;
        $response_stream = Streams::ofString($post);
        $this->http->saveResponse($this->http->response()->withBody($response_stream));
        $this->http->sendResponse();
        $this->http->close();
    }

    /**
     * @param string[] $class_array
     * @throws ResponseSendingException|ilCtrlException
     */
    public function forwardPostCommand(string $command, array $class_array): void
    {
        $cmd_class = $class_array[count($class_array) - 1];

        foreach ($this->http->request()->getQueryParams() as $param_name => $param_value) {
            if (in_array($param_name, [
                ilCtrlInterface::PARAM_CSRF_TOKEN,
                "cmd",
                "cmdClass",
                "baseClass",
                "cmd",
                "cmdNode"
            ], true)) {
                continue;
            }
            $this->ctrl->setParameterByClass($cmd_class, $param_name, $param_value);
        }
        $action = $this->ctrl->getFormActionByClass($class_array, $command);

        $this->forwardPostUrl($action, $command);
    }

    /**
     * @param string[] $class_array
     * @throws ResponseSendingException|ilCtrlException
     */
    public function forward(string $command, array $class_array): void
    {
        if ('GET' === $this->http->request()->getMethod()) {
            $this->forwardGet($command, $class_array);
        } elseif ('POST' === $this->http->request()->getMethod()) {
            $this->forwardPostCommand($command, $class_array);
        }
    }
}
