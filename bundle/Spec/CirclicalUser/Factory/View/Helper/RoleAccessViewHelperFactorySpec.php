<?php

namespace Spec\CirclicalUser\Factory\View\Helper;

use CirclicalUser\Factory\View\Helper\RoleAccessViewHelperFactory;
use CirclicalUser\Service\AccessService;
use CirclicalUser\View\Helper\RoleAccessViewHelper;
use Laminas\ServiceManager\ServiceManager;
use PhpSpec\ObjectBehavior;

class RoleAccessViewHelperFactorySpec extends ObjectBehavior
{
    function it_is_initializable()
    {
        $this->shouldHaveType(RoleAccessViewHelperFactory::class);
    }

    function it_creates_a_helper_wired_to_the_access_service(ServiceManager $serviceManager, AccessService $accessService)
    {
        $serviceManager->get(AccessService::class)->shouldBeCalled()->willReturn($accessService);
        $accessService->hasRoleWithName('admin')->willReturn(true);

        $helper = $this->__invoke($serviceManager, RoleAccessViewHelper::class);
        $helper->shouldBeAnInstanceOf(RoleAccessViewHelper::class);
        $helper->__invoke('admin')->shouldBe(true);
    }
}
