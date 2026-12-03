<?php

namespace Spec\CirclicalUser\Exception;

use CirclicalUser\Exception\PermissionExpectedException;
use PhpSpec\ObjectBehavior;

class PermissionExpectedExceptionSpec extends ObjectBehavior
{
    function let()
    {
        $this->beConstructedWith('GroupPermissionInterface', 'stdClass');
    }

    function it_is_initializable()
    {
        $this->shouldHaveType(PermissionExpectedException::class);
        $this->shouldHaveType(\Exception::class);
    }

    function it_names_the_expected_and_actual_types()
    {
        $this->getMessage()->shouldContain('GroupPermissionInterface');
        $this->getMessage()->shouldContain('stdClass');
    }
}
