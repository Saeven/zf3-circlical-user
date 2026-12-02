<?php

namespace Spec\CirclicalUser\Entity;

use CirclicalUser\Entity\UserPermission;
use CirclicalUser\Provider\UserInterface;
use CirclicalUser\Provider\UserPermissionInterface;
use PhpSpec\ObjectBehavior;

class UserPermissionSpec extends ObjectBehavior
{
    function let(UserInterface $user)
    {
        $this->beConstructedWith($user, 'Foo\Entity\Document', '42', ['read', 'write']);
    }

    function it_is_initializable()
    {
        $this->shouldHaveType(UserPermission::class);
        $this->shouldImplement(UserPermissionInterface::class);
    }

    function it_exposes_its_constructor_values(UserInterface $user)
    {
        $this->getUser()->shouldBe($user);
        $this->getResourceClass()->shouldBe('Foo\Entity\Document');
        $this->getResourceId()->shouldBe('42');
        $this->getActions()->shouldBe(['read', 'write']);
    }

    function it_has_no_id_until_persisted()
    {
        $this->getId()->shouldBe(null);
    }

    function it_grants_only_listed_actions()
    {
        $this->can('read')->shouldBe(true);
        $this->can('write')->shouldBe(true);
        $this->can('delete')->shouldBe(false);
    }

    function it_can_add_actions_without_duplicating_them()
    {
        $this->addAction('delete');
        $this->addAction('delete');
        $this->addAction('read');
        $this->getActions()->shouldBe(['read', 'write', 'delete']);
        $this->can('delete')->shouldBe(true);
    }

    function it_can_remove_actions()
    {
        $this->removeAction('read');
        $this->can('read')->shouldBe(false);
        $this->can('write')->shouldBe(true);
        $this->getActions()->shouldContain('write');
        $this->getActions()->shouldNotContain('read');
    }

    function it_handles_an_empty_action_list(UserInterface $user)
    {
        $this->beConstructedWith($user, 'string', 'resource', []);
        $this->getActions()->shouldBe([]);
        $this->can('read')->shouldBe(false);
        $this->removeAction('read');
        $this->getActions()->shouldBe([]);
        $this->addAction('read');
        $this->getActions()->shouldBe(['read']);
        $this->can('read')->shouldBe(true);
    }
}
