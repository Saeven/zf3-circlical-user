<?php

namespace Spec\CirclicalUser\Mapper;

use CirclicalUser\Entity\UserApiToken;
use CirclicalUser\Mapper\UserApiTokenMapper;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use PhpSpec\ObjectBehavior;
use Ramsey\Uuid\Doctrine\UuidBinaryType;

class UserApiTokenMapperSpec extends ObjectBehavior
{
    function let(EntityManager $entityManager, EntityRepository $repository)
    {
        $entityManager->getRepository(UserApiToken::class)->willReturn($repository);
        $this->setEntityManager($entityManager);
    }

    function it_is_initializable()
    {
        $this->shouldHaveType(UserApiTokenMapper::class);
    }

    function it_gets_tokens_by_their_binary_uuid(EntityRepository $repository, QueryBuilder $queryBuilder, Query $query, UserApiToken $token)
    {
        $tokenString = '4d1f5e4c-63a4-4b5c-9a1d-5a4f4e6f7a8b';
        $repository->createQueryBuilder('uat')->willReturn($queryBuilder);
        $queryBuilder->select('uat')->shouldBeCalled()->willReturn($queryBuilder);
        $queryBuilder->where('uat.uuid = :token')->shouldBeCalled()->willReturn($queryBuilder);
        $queryBuilder->setParameter('token', $tokenString, UuidBinaryType::NAME)->shouldBeCalled()->willReturn($queryBuilder);
        $queryBuilder->setMaxResults(1)->shouldBeCalled()->willReturn($queryBuilder);
        $queryBuilder->getQuery()->willReturn($query);
        $query->getSingleResult()->willReturn($token);

        $this->get($tokenString)->shouldBe($token);
    }
}
