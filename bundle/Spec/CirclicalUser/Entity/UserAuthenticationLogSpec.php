<?php

namespace Spec\CirclicalUser\Entity;

use CirclicalUser\Entity\UserAuthenticationLog;
use CirclicalUser\Provider\UserInterface;
use DateTimeImmutable;
use PhpSpec\ObjectBehavior;

class UserAuthenticationLogSpec extends ObjectBehavior
{
    private DateTimeImmutable $time;

    function let(UserInterface $user)
    {
        $this->time = new DateTimeImmutable('2026-01-01 12:00:00');
        $this->beConstructedWith($user, $this->time, '10.0.0.1');
    }

    function it_is_initializable()
    {
        $this->shouldHaveType(UserAuthenticationLog::class);
    }

    function it_exposes_what_it_logged(UserInterface $user)
    {
        $this->getId()->shouldBe(0);
        $this->getUser()->shouldBe($user);
        $this->getAuthTime()->shouldBe($this->time);
        $this->getIpAddress()->shouldBe('10.0.0.1');
    }
}
