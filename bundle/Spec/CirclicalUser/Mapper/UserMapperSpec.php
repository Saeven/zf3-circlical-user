<?php

namespace Spec\CirclicalUser\Mapper;

use CirclicalUser\Entity\Role;
use CirclicalUser\Mapper\UserMapper;
use CirclicalUser\Provider\UserInterface;
use CirclicalUser\Provider\UserProviderInterface;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use PhpSpec\ObjectBehavior;

class UserMapperSpec extends ObjectBehavior
{
    function let(EntityManager $entityManager, EntityRepository $repository)
    {
        $this->beConstructedWith('App\Entity\User');
        $entityManager->getRepository('App\Entity\User')->willReturn($repository);
        $this->setEntityManager($entityManager);
    }

    function it_is_initializable()
    {
        $this->shouldHaveType(UserMapper::class);
        $this->shouldImplement(UserProviderInterface::class);
    }

    function it_uses_the_configured_entity_for_its_repository(EntityManager $entityManager, EntityRepository $repository)
    {
        $entityManager->getRepository('App\Entity\User')->shouldBeCalled()->willReturn($repository);
        $this->getRepository()->shouldBe($repository);
    }

    function it_gets_users_by_id(EntityRepository $repository, UserInterface $user)
    {
        $repository->findOneBy(['id' => 3])->willReturn($user);
        $this->getUser(3)->shouldBe($user);
    }

    function it_finds_users_by_email(EntityRepository $repository, UserInterface $user)
    {
        $repository->findOneBy(['email' => 'alex@example.com'])->willReturn($user);
        $repository->findOneBy(['email' => 'nobody@example.com'])->willReturn(null);
        $this->findByEmail('alex@example.com')->shouldBe($user);
        $this->findByEmail('nobody@example.com')->shouldBe(null);
    }

    function it_gets_all_users(EntityRepository $repository, QueryBuilder $queryBuilder, Query $query, UserInterface $user)
    {
        $repository->createQueryBuilder('u')->willReturn($queryBuilder);
        $queryBuilder->select('u')->shouldBeCalled()->willReturn($queryBuilder);
        $queryBuilder->getQuery()->willReturn($query);
        $query->getResult()->willReturn([$user]);

        $this->getAllUsers()->shouldBe([$user]);
    }

    function it_gets_users_holding_a_role(EntityRepository $repository, QueryBuilder $queryBuilder, Query $query, UserInterface $user)
    {
        $role = new Role('admin', null);
        $repository->createQueryBuilder('u')->willReturn($queryBuilder);
        $queryBuilder->select('u')->willReturn($queryBuilder);
        $queryBuilder->where(':role MEMBER OF u.roles')->shouldBeCalled()->willReturn($queryBuilder);
        $queryBuilder->setParameter('role', $role)->shouldBeCalled()->willReturn($queryBuilder);
        $queryBuilder->getQuery()->willReturn($query);
        $query->getResult()->willReturn([$user]);

        $this->getUsersWithRole($role)->shouldBe([$user]);
    }
}
