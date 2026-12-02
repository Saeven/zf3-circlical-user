<?php

namespace Spec\CirclicalUser\Mapper;

use CirclicalUser\Entity\GroupPermission;
use CirclicalUser\Mapper\GroupPermissionMapper;
use CirclicalUser\Provider\GroupPermissionProviderInterface;
use CirclicalUser\Provider\ResourceInterface;
use CirclicalUser\Provider\RoleInterface;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use PhpSpec\ObjectBehavior;

class GroupPermissionMapperSpec extends ObjectBehavior
{
    function let(EntityManager $entityManager, EntityRepository $repository, QueryBuilder $queryBuilder, Query $query)
    {
        $entityManager->getRepository(GroupPermission::class)->willReturn($repository);
        $repository->createQueryBuilder('r')->willReturn($queryBuilder);
        $queryBuilder->select('r')->willReturn($queryBuilder);
        $queryBuilder->getQuery()->willReturn($query);
        $this->setEntityManager($entityManager);
    }

    function it_is_initializable()
    {
        $this->shouldHaveType(GroupPermissionMapper::class);
        $this->shouldImplement(GroupPermissionProviderInterface::class);
    }

    function it_gets_permissions_for_string_resources(QueryBuilder $queryBuilder, Query $query, GroupPermission $permission)
    {
        $queryBuilder->where('r.resource_class = :resourceClass AND r.resource_id=:resourceId')->shouldBeCalled()->willReturn($queryBuilder);
        $queryBuilder->setParameter('resourceClass', 'string')->shouldBeCalled()->willReturn($queryBuilder);
        $queryBuilder->setParameter('resourceId', 'reports')->shouldBeCalled()->willReturn($queryBuilder);
        $query->getResult()->willReturn([$permission]);

        $this->getPermissions('reports')->shouldBe([$permission]);
    }

    function it_gets_permissions_for_a_resource_object(QueryBuilder $queryBuilder, Query $query, ResourceInterface $resource, GroupPermission $permission)
    {
        $resource->getClass()->willReturn('Foo\Entity\Document');
        $resource->getId()->willReturn('42');
        $queryBuilder->where('r.resource_class = :resourceClass AND r.resource_id=:resourceId')->shouldBeCalled()->willReturn($queryBuilder);
        $queryBuilder->setParameter('resourceClass', 'Foo\Entity\Document')->shouldBeCalled()->willReturn($queryBuilder);
        $queryBuilder->setParameter('resourceId', '42')->shouldBeCalled()->willReturn($queryBuilder);
        $query->getResult()->willReturn([$permission]);

        $this->getResourcePermissions($resource)->shouldBe([$permission]);
    }

    function it_gets_permissions_for_a_resource_class(QueryBuilder $queryBuilder, Query $query)
    {
        $queryBuilder->where('r.resource_class = :resourceClass')->shouldBeCalled()->willReturn($queryBuilder);
        $queryBuilder->setParameter('resourceClass', 'Foo\Entity\Document')->shouldBeCalled()->willReturn($queryBuilder);
        $query->getResult()->willReturn([]);

        $this->getResourcePermissionsByClass('Foo\Entity\Document')->shouldBe([]);
    }

    function it_creates_permissions(RoleInterface $role)
    {
        $permission = $this->create($role, 'Foo\Entity\Document', '42', ['read']);
        $permission->shouldBeAnInstanceOf(GroupPermission::class);
        $permission->getRole()->shouldBe($role);
        $permission->getResourceClass()->shouldBe('Foo\Entity\Document');
        $permission->getResourceId()->shouldBe('42');
        $permission->can('read')->shouldBe(true);
    }
}
