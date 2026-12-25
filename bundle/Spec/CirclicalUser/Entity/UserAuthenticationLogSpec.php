<?php

declare(strict_types=1);

namespace Spec\CirclicalUser\Entity;

use CirclicalUser\Entity\UserAuthenticationLog;
use CirclicalUser\Provider\UserInterface;
use DateTimeImmutable;
use Doctrine\Common\Annotations\AnnotationReader;
use Doctrine\ORM\Mapping\Column;
use PhpSpec\ObjectBehavior;

class UserAuthenticationLogSpec extends ObjectBehavior
{
    /** The longest textual IPv6 address, which embeds an IPv4 address. */
    private const LONGEST_IP = 'ffff:ffff:ffff:ffff:ffff:ffff:255.255.255.255';

    public function let(UserInterface $user): void
    {
        $this->beConstructedWith($user, new DateTimeImmutable('2026-01-01 12:00:00'), self::LONGEST_IP);
    }

    public function it_exposes_the_logged_ip_address(): void
    {
        $this->getIpAddress()->shouldBe(self::LONGEST_IP);
    }

    public function it_maps_a_column_wide_enough_for_ipv6(): void
    {
        $property = new \ReflectionProperty(UserAuthenticationLog::class, 'ip_address');
        $column = (new AnnotationReader())->getPropertyAnnotation($property, Column::class);
        if (!$column || $column->length < strlen(self::LONGEST_IP)) {
            throw new \RuntimeException('The ip_address column cannot store every IPv6 address');
        }
    }
}
