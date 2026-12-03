<?php

namespace Spec\CirclicalUser\Exception;

use CirclicalUser\Exception\PrivilegeEscalationException;
use PhpSpec\ObjectBehavior;

class PrivilegeEscalationExceptionSpec extends ObjectBehavior
{
    function it_is_initializable()
    {
        $this->shouldHaveType(PrivilegeEscalationException::class);
        $this->shouldHaveType(\Exception::class);
    }

    function it_explains_that_super_admin_cannot_be_granted()
    {
        $this->getMessage()->shouldContain('super-admin');
    }
}
