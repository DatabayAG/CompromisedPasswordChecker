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

namespace ILIAS\Plugin\CompromisedPasswordChecker\Renderer;

use Closure;
use ilCompromisedPasswordCheckerPlugin;
use ilCompromisedPasswordCheckerUIHookGUI;
use ilCtrlException;
use ilCtrlInterface;
use ILIAS\DI\Container;
use ILIAS\Refinery\Factory;
use ILIAS\UI\Component\Component;
use ILIAS\UI\Implementation\Component\Input\Container\Form\Standard as StandardForm;
use ILIAS\UI\Implementation\Component\Input\Field\Password;
use ILIAS\UI\Implementation\Render\DecoratedRenderer;
use ILIAS\UI\Renderer;
use ilLocalUserPasswordSettingsGUI;
use ilUIPluginRouterGUI;
use ReflectionClass;
use ReflectionException;

class CompromisedPasswordCheckerRenderer extends DecoratedRenderer
{
    private ilCompromisedPasswordCheckerPlugin $plugin;
    private ilCtrlInterface $ctrl;
    private Factory $refinery;

    public function __construct(private readonly Container $dic, Closure $closure)
    {
        $this->plugin = ilCompromisedPasswordCheckerPlugin::getInstance();
        $this->ctrl = $this->dic->ctrl();
        $this->refinery = $this->dic->refinery();
        parent::__construct($closure($dic));
    }

    protected function manipulateRendering($component, Renderer $root): ?string
    {
        //Inject custom element for the two factor form
        if (
            strtolower($this->ctrl->getCmdClass()) === strtolower(ilLocalUserPasswordSettingsGUI::class)
            && $this->ctrl->getCmd() === "showPassword"
        ) {
            return $this->manipulateUserPasswordChangeForm($component, $root);
        }

        return null;
    }

    /**
     * @param Component[]|Component $component
     * @throws ReflectionException
     * @throws ilCtrlException
     */
    private function manipulateUserPasswordChangeForm(array|Component $component, Renderer $root): ?string
    {
        if (
            $component instanceof StandardForm
            && str_contains($component->getPostURL(), "cmd=savePassword")
        ) {
            $post_url = ILIAS_HTTP_PATH . "/" . $component->getPostURL();
            $fallback_url = ILIAS_HTTP_PATH . "/" . $this->dic->http()->request()->getRequestTarget();

            //Replace post url
            $refl_class = new ReflectionClass($component);
            $set_post_url_method = $refl_class->getMethod("setPostURL");
            $set_post_url_method->invoke($component, $this->ctrl->getLinkTargetByClass(
                [ilUIPluginRouterGUI::class, ilCompromisedPasswordCheckerUIHookGUI::class],
                "checkPasswordBeforeSubmit"
            ));

            $rendered_content = $this->renderDefault($component, $root);

            return str_replace(
                "</form>",
                "<input type='hidden' name='{$this->plugin->getId()}_post_url' value='{$post_url}'>"
                . "<input type='hidden' name='{$this->plugin->getId()}_fallback_url' value='{$fallback_url}'>"
                . "</form>",
                $rendered_content
            );
        }

        if ($component instanceof Password && $component->getLabel() === $this->dic->language()->txt("desired_password")) {
            $rendered_content = $this->renderDefault($component, $root);

            return str_replace(
                "</fieldset>",
                "<input type='hidden' name='{$this->plugin->getId()}_new_password_field_name' value='{$component->getName()}'>"
                . "</fieldset>",
                $rendered_content
            );
        }

        return null;
    }
}
