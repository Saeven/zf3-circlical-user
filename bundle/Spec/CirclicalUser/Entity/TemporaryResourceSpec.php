<?php

namespace Spec\CirclicalUser\Entity;

use CirclicalUser\Entity\TemporaryResource;
use CirclicalUser\Provider\ResourceInterface;
use PhpSpec\ObjectBehavior;

class TemporaryResourceSpec extends ObjectBehavior
{
    function let()
    {
        $this->beConstructedWith('Foo\Entity\Document', '15');
    }

    function it_is_initializable()
    {
        $this->shouldHaveType(TemporaryResource::class);
        $this->shouldImplement(ResourceInterface::class);
    }

    function it_exposes_class_and_id()
    {
        $this->getClass()->shouldBe('Foo\Entity\Document');
        $this->getId()->shouldBe('15');
    }
}
