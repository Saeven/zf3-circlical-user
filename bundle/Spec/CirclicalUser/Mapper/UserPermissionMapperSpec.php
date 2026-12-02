<?php

namespace Spec\CirclicalUser\Mapper;

use CirclicalUser\Entity\UserPermission;
use CirclicalUser\Mapper\UserPermissionMapper;
use CirclicalUser\Provider\ResourceInterface;
use CirclicalUser\Provider\UserInterface;
use CirclicalUser\Provider\UserPermissionProviderInterface;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use PhpSpec\ObjectBehavior;

class UserPermissionMapperSpec extends ObjectBehavior
{
    function let(EntityManager $entityManager, EntityRepository $repository, QueryBuilder $queryBuilder, Query $query)
    {
        $entityManager->getRepository(UserPermission::class)->willReturn($repository);
        $repository->createQueryBuilder('r')->willReturn($queryBuilder);
        $queryBuilder->select('r')->willReturn($queryBuilder);
        $queryBuilder->where('r.resource_class = :resourceClass AND r.resource_id=:resourceId AND r.user=:user')->willReturn($queryBuilder);
        $queryBuilder->getQuery()->willReturn($query);
        $this->setEntityManager($entityManager);
    }

    function it_is_initializable()
    {
        $this->shouldHaveType(UserPermissionMapper::class);
        $this->shouldImplement(UserPermissionProviderInterface::class);
    }

    function it_gets_a_users_permission_on_a_string_resource(QueryBuilder $queryBuilder, Query $query, UserInterface $user, UserPermission $permission)
    {
        $queryBuilder->setParameter('resourceClass', 'string')->shouldBeCalled()->willReturn($queryBuilder);
        $queryBuilder->setParameter('resourceId', 'reports')->shouldBeCalled()->willReturn($queryBuilder);
        $queryBuilder->setParameter('user', $user)->shouldBeCalled()->willReturn($queryBuilder);
        $query->getOneOrNullResult()->willReturn($permission);

        $this->getUserPermission('reports', $user)->shouldBe($permission);
    }

    function it_returns_null_when_a_user_has_no_permission(QueryBuilder $queryBuilder, Query $query, UserInterface $user)
    {
        $queryBuilder->setParameter('resourceClass', 'string')->willReturn($queryBuilder);
        $queryBuilder->setParameter('resourceId', 'reports')->willReturn($queryBuilder);
        $queryBuilder->setParameter('user', $user)->willReturn($queryBuilder);
        $query->getOneOrNullResult()->willReturn(null);

        $this->getUserPermission('reports', $user)->shouldBe(null);
    }

    function it_gets_a_users_permission_on_a_resource_object(
        QueryBuilder $queryBuilder,
        Query $query,
        UserInterface $user,
        ResourceInterface $resource,
        UserPermission $permission
    ) {
        $resource->getClass()->willReturn('Foo\Entity\Document');
        $resource->getId()->willReturn('42');
        $queryBuilder->setParameter('resourceClass', 'Foo\Entity\Document')->shouldBeCalled()->willReturn($queryBuilder);
        $queryBuilder->setParameter('resourceId', '42')->shouldBeCalled()->willReturn($queryBuilder);
        $queryBuilder->setParameter('user', $user)->shouldBeCalled()->willReturn($queryBuilder);
        $query->getOneOrNullResult()->willReturn($permission);

        $this->getResourceUserPermission($resource, $user)->shouldBe($permission);
    }

    function it_creates_permissions(UserInterface $user)
    {
        $permission = $this->create($user, 'Foo\Entity\Document', '42', ['read']);
        $permission->shouldBeAnInstanceOf(UserPermission::class);
        $permission->getUser()->shouldBe($user);
        $permission->getResourceClass()->shouldBe('Foo\Entity\Document');
        $permission->getResourceId()->shouldBe('42');
        $permission->can('read')->shouldBe(true);
    }
}
