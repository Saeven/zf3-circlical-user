<?php

namespace Spec\CirclicalUser\View\Helper;

use CirclicalUser\Service\AccessService;
use CirclicalUser\View\Helper\RoleAccessViewHelper;
use PhpSpec\ObjectBehavior;

class RoleAccessViewHelperSpec extends ObjectBehavior
{
    function let(AccessService $accessService)
    {
        $this->beConstructedWith($accessService);
        $accessService->hasRoleWithName('admin')->willReturn(true);
        $accessService->hasRoleWithName('user')->willReturn(false);
        $accessService->hasRoleWithName('guest')->willReturn(false);
    }

    function it_is_initializable()
    {
        $this->shouldHaveType(RoleAccessViewHelper::class);
    }

    function it_checks_a_single_role_name()
    {
        $this->__invoke('admin')->shouldBe(true);
        $this->__invoke('user')->shouldBe(false);
    }

    function it_passes_when_any_role_in_a_list_is_held(AccessService $accessService)
    {
        $this->__invoke(['user', 'admin'])->shouldBe(true);
    }

    function it_stops_at_the_first_held_role(AccessService $accessService)
    {
        $accessService->hasRoleWithName('guest')->shouldNotBeCalled();
        $this->__invoke(['admin', 'guest'])->shouldBe(true);
    }

    function it_fails_when_no_role_in_a_list_is_held()
    {
        $this->__invoke(['user', 'guest'])->shouldBe(false);
        $this->__invoke([])->shouldBe(false);
    }
}
