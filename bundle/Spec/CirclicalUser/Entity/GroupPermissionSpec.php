<?php

namespace Spec\CirclicalUser\Entity;

use CirclicalUser\Entity\GroupPermission;
use CirclicalUser\Provider\GroupPermissionInterface;
use CirclicalUser\Provider\RoleInterface;
use PhpSpec\ObjectBehavior;

class GroupPermissionSpec extends ObjectBehavior
{
    function let(RoleInterface $role)
    {
        $this->beConstructedWith($role, 'Foo\Entity\Document', '42', ['read', 'write']);
    }

    function it_is_initializable()
    {
        $this->shouldHaveType(GroupPermission::class);
        $this->shouldImplement(GroupPermissionInterface::class);
    }

    function it_exposes_its_constructor_values(RoleInterface $role)
    {
        $this->getRole()->shouldBe($role);
        $this->getResourceClass()->shouldBe('Foo\Entity\Document');
        $this->getResourceId()->shouldBe('42');
        $this->getActions()->shouldBe(['read', 'write']);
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

    function it_handles_an_empty_action_list(RoleInterface $role)
    {
        $this->beConstructedWith($role, 'string', 'resource', []);
        $this->getActions()->shouldBe([]);
        $this->can('read')->shouldBe(false);
        $this->removeAction('read');
        $this->getActions()->shouldBe([]);
        $this->addAction('read');
        $this->getActions()->shouldBe(['read']);
        $this->can('read')->shouldBe(true);
    }
}
