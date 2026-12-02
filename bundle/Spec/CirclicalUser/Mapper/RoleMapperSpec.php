<?php

namespace Spec\CirclicalUser\Mapper;

use CirclicalUser\Entity\Role;
use CirclicalUser\Mapper\RoleMapper;
use CirclicalUser\Provider\RoleProviderInterface;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use PhpSpec\ObjectBehavior;

class RoleMapperSpec extends ObjectBehavior
{
    function let(EntityManager $entityManager, EntityRepository $repository)
    {
        $entityManager->getRepository(Role::class)->willReturn($repository);
        $this->setEntityManager($entityManager);
    }

    function it_is_initializable()
    {
        $this->shouldHaveType(RoleMapper::class);
        $this->shouldImplement(RoleProviderInterface::class);
    }

    function it_gets_all_roles(EntityRepository $repository, QueryBuilder $queryBuilder, Query $query, Role $user, Role $admin)
    {
        $repository->createQueryBuilder('r')->willReturn($queryBuilder);
        $queryBuilder->select('r')->shouldBeCalled()->willReturn($queryBuilder);
        $queryBuilder->getQuery()->willReturn($query);
        $query->getResult()->willReturn([$user, $admin]);

        $this->getAllRoles()->shouldBe([$user, $admin]);
    }

    function it_gets_roles_by_name(EntityRepository $repository, Role $admin)
    {
        $repository->findOneBy(['name' => 'admin'])->willReturn($admin);
        $repository->findOneBy(['name' => 'ghost'])->willReturn(null);

        $this->getRoleWithName('admin')->shouldBe($admin);
        $this->getRoleWithName('ghost')->shouldBe(null);
    }
}
