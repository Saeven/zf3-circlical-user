<?php

namespace Spec\CirclicalUser\Entity;

use CirclicalUser\Entity\Role;
use CirclicalUser\Provider\RoleInterface;
use PhpSpec\ObjectBehavior;

class RoleSpec extends ObjectBehavior
{
    function let()
    {
        $this->beConstructedWith('user', null);
    }

    function it_is_initializable()
    {
        $this->shouldHaveType(Role::class);
        $this->shouldImplement(RoleInterface::class);
    }

    function it_defaults_to_a_zero_id_and_can_be_assigned_one()
    {
        $this->getId()->shouldBe(0);
        $this->setId(7);
        $this->getId()->shouldBe(7);
    }

    function it_can_be_renamed()
    {
        $this->getName()->shouldBe('user');
        $this->setName('member');
        $this->getName()->shouldBe('member');
    }

    function it_can_change_parents()
    {
        $parent = new Role('admin', null);
        $this->getParent()->shouldBe(null);
        $this->setParent($parent);
        $this->getParent()->shouldBe($parent);
        $this->setParent(null);
        $this->getParent()->shouldBe(null);
    }

    function it_lists_only_itself_when_it_has_no_parent()
    {
        $this->getInheritanceList()->shouldHaveCount(1);
        $this->getInheritanceList()[0]->shouldBe($this->getWrappedObject());
    }

    function it_lists_its_ancestry_from_nearest_to_furthest()
    {
        $root = new Role('root', null);
        $admin = new Role('admin', $root);
        $this->beConstructedWith('user', $admin);

        $this->getInheritanceList()->shouldHaveCount(3);
        $this->getInheritanceList()[1]->shouldBe($admin);
        $this->getInheritanceList()[2]->shouldBe($root);
    }
}
