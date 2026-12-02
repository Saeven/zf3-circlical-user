<?php

namespace Spec\CirclicalUser\View\Helper;

use CirclicalUser\Service\AccessService;
use CirclicalUser\View\Helper\ControllerAccessViewHelper;
use Laminas\View\Helper\AbstractHelper;
use PhpSpec\ObjectBehavior;

class ControllerAccessViewHelperSpec extends ObjectBehavior
{
    function let(AccessService $accessService)
    {
        $this->beConstructedWith($accessService);
    }

    function it_is_initializable()
    {
        $this->shouldHaveType(ControllerAccessViewHelper::class);
        $this->shouldHaveType(AbstractHelper::class);
    }

    function it_reports_controller_access_from_the_access_service(AccessService $accessService)
    {
        $accessService->canAccessController('Foo\Controller\IndexController')->willReturn(true);
        $accessService->canAccessController('Foo\Controller\AdminController')->willReturn(false);

        $this->__invoke('Foo\Controller\IndexController')->shouldBe(true);
        $this->__invoke('Foo\Controller\AdminController')->shouldBe(false);
    }
}
