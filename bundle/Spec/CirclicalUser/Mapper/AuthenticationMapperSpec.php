<?php

namespace Spec\CirclicalUser\Mapper;

use CirclicalUser\Entity\Authentication;
use CirclicalUser\Mapper\AuthenticationMapper;
use CirclicalUser\Provider\AuthenticationProviderInterface;
use CirclicalUser\Provider\UserInterface;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use PhpSpec\ObjectBehavior;

class AuthenticationMapperSpec extends ObjectBehavior
{
    function let(EntityManager $entityManager, EntityRepository $repository)
    {
        $entityManager->getRepository(Authentication::class)->willReturn($repository);
        $this->setEntityManager($entityManager);
    }

    function it_is_initializable()
    {
        $this->shouldHaveType(AuthenticationMapper::class);
        $this->shouldImplement(AuthenticationProviderInterface::class);
    }

    function it_finds_records_by_username(EntityRepository $repository, Authentication $authentication)
    {
        $repository->findOneBy(['username' => 'alex'])->willReturn($authentication);
        $this->findByUsername('alex')->shouldBe($authentication);
    }

    function it_returns_null_for_unknown_usernames(EntityRepository $repository)
    {
        $repository->findOneBy(['username' => 'nobody'])->willReturn(null);
        $this->findByUsername('nobody')->shouldBe(null);
    }

    function it_finds_records_by_user_id(EntityRepository $repository, QueryBuilder $queryBuilder, Query $query, Authentication $authentication)
    {
        $repository->createQueryBuilder('a')->willReturn($queryBuilder);
        $queryBuilder->select('a')->shouldBeCalled()->willReturn($queryBuilder);
        $queryBuilder->where('a.user = :userId')->shouldBeCalled()->willReturn($queryBuilder);
        $queryBuilder->setParameter('userId', 5)->shouldBeCalled()->willReturn($queryBuilder);
        $queryBuilder->getQuery()->willReturn($query);
        $query->getSingleResult()->willReturn($authentication);

        $this->findByUserId(5)->shouldBe($authentication);
    }

    function it_creates_records_with_an_encoded_session_key(UserInterface $user)
    {
        $record = $this->create($user, 'alex', 'hash', 'raw-key');
        $record->shouldBeAnInstanceOf(Authentication::class);
        $record->getUser()->shouldBe($user);
        $record->getUsername()->shouldBe('alex');
        $record->getHash()->shouldBe('hash');
        $record->getSessionKey()->shouldBe(base64_encode('raw-key'));
        $record->getRawSessionKey()->shouldBe('raw-key');
    }
}
