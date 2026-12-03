<?php

namespace Spec\CirclicalUser\Entity;

use CirclicalUser\Entity\SecretIdPublicUuidTrait;
use PhpSpec\ObjectBehavior;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

class SecretIdPublicUuidTraitSpec extends ObjectBehavior
{
    private $uuid;

    function let()
    {
        $this->uuid = Uuid::uuid4();
        $this->beAnInstanceOf(SecretIdPublicUuidEntity::class);
        $this->beConstructedWith($this->uuid);
    }

    function it_hides_its_id_until_persisted()
    {
        $this->getId()->shouldBe(null);
    }

    function it_exposes_its_public_uuid()
    {
        $this->getUuid()->shouldBe($this->uuid);
    }
}

/**
 * Minimal host for the trait under spec; traits cannot be instantiated directly.
 */
class SecretIdPublicUuidEntity
{
    use SecretIdPublicUuidTrait;

    public function __construct(UuidInterface $uuid)
    {
        $this->uuid = $uuid;
    }
}
