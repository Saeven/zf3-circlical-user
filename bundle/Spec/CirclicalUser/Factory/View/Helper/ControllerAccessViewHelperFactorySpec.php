<?php

namespace Spec\CirclicalUser\Factory\View\Helper;

use CirclicalUser\Factory\View\Helper\ControllerAccessViewHelperFactory;
use CirclicalUser\Service\AccessService;
use CirclicalUser\View\Helper\ControllerAccessViewHelper;
use Laminas\ServiceManager\ServiceManager;
use PhpSpec\ObjectBehavior;

class ControllerAccessViewHelperFactorySpec extends ObjectBehavior
{
    function it_is_initializable()
    {
        $this->shouldHaveType(ControllerAccessViewHelperFactory::class);
    }

    function it_creates_a_helper_wired_to_the_access_service(ServiceManager $serviceManager, AccessService $accessService)
    {
        $serviceManager->get(AccessService::class)->shouldBeCalled()->willReturn($accessService);
        $accessService->canAccessController('Foo\Controller\IndexController')->willReturn(true);

        $helper = $this->__invoke($serviceManager, ControllerAccessViewHelper::class);
        $helper->shouldBeAnInstanceOf(ControllerAccessViewHelper::class);
        $helper->__invoke('Foo\Controller\IndexController')->shouldBe(true);
    }
}
