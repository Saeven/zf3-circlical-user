<?php

namespace Spec\CirclicalUser\Entity;

use CirclicalUser\Entity\UserAtom;
use CirclicalUser\Provider\UserInterface;
use PhpSpec\ObjectBehavior;

class UserAtomSpec extends ObjectBehavior
{
    function let(UserInterface $user)
    {
        $this->beConstructedWith($user, 'favorite_color', 'blue');
    }

    function it_is_initializable()
    {
        $this->shouldHaveType(UserAtom::class);
    }

    function it_exposes_its_user_key_and_value(UserInterface $user)
    {
        $this->getUser()->shouldBe($user);
        $this->getKey()->shouldBe('favorite_color');
        $this->getValue()->shouldBe('blue');
    }

    function it_can_change_its_value_but_not_its_key()
    {
        $this->setValue('green');
        $this->getValue()->shouldBe('green');
        $this->getKey()->shouldBe('favorite_color');
    }
}
