<?php

namespace Spec\CirclicalUser\Mapper;

use CirclicalUser\Entity\Role;
use CirclicalUser\Mapper\AbstractDoctrineMapper;
use CirclicalUser\Mapper\RoleMapper;
use CirclicalUser\Mapper\UserMapper;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityRepository;
use PhpSpec\ObjectBehavior;
use RuntimeException;
use stdClass;

/**
 * Shared mapper behavior, exercised through RoleMapper since the base class is abstract.
 */
class AbstractDoctrineMapperSpec extends ObjectBehavior
{
    function let()
    {
        $this->beAnInstanceOf(RoleMapper::class);
    }

    function it_is_a_doctrine_mapper()
    {
        $this->shouldHaveType(AbstractDoctrineMapper::class);
    }

    function it_complains_when_used_without_an_entity_manager()
    {
        $this->shouldThrow(RuntimeException::class)->during('getEntityManager');
        $this->shouldThrow(RuntimeException::class)->during('getDatabase');
        $this->shouldThrow(RuntimeException::class)->during('getRepository');
        $this->shouldThrow(RuntimeException::class)->during('save', [new stdClass()]);
    }

    function it_exposes_its_entity_manager_connection_and_repository(EntityManager $entityManager, Connection $connection, EntityRepository $repository)
    {
        $entityManager->getConnection()->willReturn($connection);
        $entityManager->getRepository(Role::class)->willReturn($repository);
        $this->setEntityManager($entityManager);

        $this->getEntityManager()->shouldBe($entityManager);
        $this->getDatabase()->shouldBe($connection);
        $this->getRepository()->shouldBe($repository);
    }

    function it_persists_and_flushes_only_the_entity_on_save(EntityManager $entityManager)
    {
        $role = new Role('admin', null);
        $entityManager->persist($role)->shouldBeCalled();
        $entityManager->flush($role)->shouldBeCalled();
        $this->setEntityManager($entityManager);
        $this->save($role);
    }

    function it_saves_on_update(EntityManager $entityManager)
    {
        $role = new Role('admin', null);
        $entityManager->persist($role)->shouldBeCalled();
        $entityManager->flush($role)->shouldBeCalled();
        $this->setEntityManager($entityManager);
        $this->update($role);
    }

    function it_removes_and_flushes_on_delete(EntityManager $entityManager)
    {
        $role = new Role('admin', null);
        $entityManager->remove($role)->shouldBeCalled();
        $entityManager->flush()->shouldBeCalled();
        $this->setEntityManager($entityManager);
        $this->delete($role);
    }

    function it_builds_prototypes_of_its_entity()
    {
        $this->beAnInstanceOf(UserMapper::class);
        $this->beConstructedWith(stdClass::class);
        $this->getPrototype()->shouldBeAnInstanceOf(stdClass::class);
    }
}
