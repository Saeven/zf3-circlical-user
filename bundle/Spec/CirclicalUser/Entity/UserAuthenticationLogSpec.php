<?php

namespace Spec\CirclicalUser\Entity;

use CirclicalUser\Entity\UserAuthenticationLog;
use CirclicalUser\Provider\UserInterface;
use DateTimeImmutable;
use Doctrine\ORM\Mapping\Column;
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

    public function it_maps_an_ip_column_wide_enough_for_ipv6(): void
    {
        $property = new \ReflectionProperty(UserAuthenticationLog::class, 'ip_address');
        $column = ($property->getAttributes(Column::class)[0] ?? null)?->newInstance();
        // the longest textual IPv6 address embeds an IPv4 address
        if (!$column || $column->length < strlen('ffff:ffff:ffff:ffff:ffff:ffff:255.255.255.255')) {
            throw new \RuntimeException('The ip_address column cannot store every IPv6 address');
        }
    }
}
