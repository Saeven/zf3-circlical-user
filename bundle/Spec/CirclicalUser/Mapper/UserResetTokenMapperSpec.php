<?php

declare(strict_types=1);

namespace Spec\CirclicalUser\Mapper;

use CirclicalUser\Entity\UserResetToken;
use CirclicalUser\Exception\InvalidResetTokenException;
use CirclicalUser\Mapper\UserResetTokenMapper;
use CirclicalUser\Provider\AuthenticationRecordInterface;
use CirclicalUser\Provider\UserResetTokenInterface;
use CirclicalUser\Provider\UserResetTokenProviderInterface;
use DateTime;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use PhpSpec\ObjectBehavior;
use Prophecy\Argument;

class UserResetTokenMapperSpec extends ObjectBehavior
{
    function let(EntityManager $entityManager, EntityRepository $repository)
    {
        $entityManager->getRepository(UserResetToken::class)->willReturn($repository);
        $this->setEntityManager($entityManager);
    }

    function it_is_initializable()
    {
        $this->shouldHaveType(UserResetTokenMapper::class);
        $this->shouldImplement(UserResetTokenProviderInterface::class);
    }

    function it_counts_requests_made_in_the_last_five_minutes(
        EntityRepository $repository,
        QueryBuilder $queryBuilder,
        Query $query,
        AuthenticationRecordInterface $authenticationRecord
    ) {
        $repository->createQueryBuilder('r')->willReturn($queryBuilder);
        $queryBuilder->select('COUNT(r.id) AS total')->shouldBeCalled()->willReturn($queryBuilder);
        $queryBuilder->where('r.authentication = :authentication')->shouldBeCalled()->willReturn($queryBuilder);
        $queryBuilder->andWhere('r.request_time > :since')->shouldBeCalled()->willReturn($queryBuilder);
        $queryBuilder->setParameter('authentication', $authenticationRecord)->shouldBeCalled()->willReturn($queryBuilder);
        $queryBuilder->setParameter('since', Argument::that(function ($since) {
            if (!$since instanceof DateTime || $since->getTimezone()->getName() !== 'UTC') {
                return false;
            }
            $secondsAgo = time() - $since->getTimestamp();

            return $secondsAgo >= 295 && $secondsAgo <= 305;
        }))->shouldBeCalled()->willReturn($queryBuilder);
        $queryBuilder->getQuery()->willReturn($query);
        $query->getSingleScalarResult()->willReturn('3');

        $this->getRequestCount($authenticationRecord)->shouldBe(3);
    }

    function it_gets_only_unused_tokens(EntityRepository $repository, UserResetToken $token)
    {
        $repository->findOneBy(['id' => 8, 'status' => UserResetTokenInterface::STATUS_UNUSED])->willReturn($token);
        $repository->findOneBy(['id' => 9, 'status' => UserResetTokenInterface::STATUS_UNUSED])->willReturn(null);

        $this->get(8)->shouldBe($token);
        $this->get(9)->shouldBe(null);
    }

    function it_invalidates_unused_tokens(
        EntityRepository $repository,
        QueryBuilder $queryBuilder,
        Query $query,
        AuthenticationRecordInterface $authenticationRecord
    ) {
        $repository->createQueryBuilder('r')->willReturn($queryBuilder);
        $queryBuilder->update()->shouldBeCalled()->willReturn($queryBuilder);
        $queryBuilder->set('r.status', UserResetTokenInterface::STATUS_INVALID)->shouldBeCalled()->willReturn($queryBuilder);
        $queryBuilder->where('r.authentication = :authentication')->shouldBeCalled()->willReturn($queryBuilder);
        $queryBuilder->andWhere('r.status = :status_unused')->shouldBeCalled()->willReturn($queryBuilder);
        $queryBuilder->setParameters([
            'authentication' => $authenticationRecord,
            'status_unused' => UserResetTokenInterface::STATUS_UNUSED,
        ])->shouldBeCalled()->willReturn($queryBuilder);
        $queryBuilder->getQuery()->willReturn($query);
        $query->execute()->shouldBeCalled();

        $this->invalidateUnusedTokens($authenticationRecord);
    }

    /** Exactly one affected row grants permission to change the password. */
    function it_accepts_the_first_claim(
        EntityManager $entityManager,
        EntityRepository $repository,
        QueryBuilder $queryBuilder,
        Query $query,
        UserResetToken $token
    ) {
        $this->expectClaim($repository, $queryBuilder, $query, $token);
        $query->execute()->shouldBeCalledOnce()->willReturn(1);
        $entityManager->refresh($token)->shouldNotBeCalled();

        $this->update($token);
    }

    /** Simulate another request winning after validation. The stale USED status must not reach a later flush. */
    function it_refuses_a_lost_claim(
        EntityManager $entityManager,
        EntityRepository $repository,
        QueryBuilder $queryBuilder,
        Query $query,
        UserResetToken $token
    ) {
        $this->expectClaim($repository, $queryBuilder, $query, $token);
        $query->execute()->shouldBeCalledOnce()->willReturn(0);
        $entityManager->refresh($token)->shouldBeCalledOnce();

        $this->shouldThrow(InvalidResetTokenException::class)->during('update', [$token]);
    }

    /** Only a consumed token is claimed; any other change is an ordinary save. */
    function it_saves_tokens_that_are_not_being_consumed(EntityManager $entityManager, EntityRepository $repository, UserResetToken $token)
    {
        $token->isUsed()->willReturn(false);
        $repository->createQueryBuilder('r')->shouldNotBeCalled();
        $entityManager->persist($token)->shouldBeCalledOnce();
        $entityManager->flush($token)->shouldBeCalledOnce();

        $this->update($token);
    }

    /** Require the conditional status transition for the exact reset token. */
    private function expectClaim($repository, $queryBuilder, $query, $token): void
    {
        $token->isUsed()->willReturn(true);
        $token->getId()->willReturn(17);
        $repository->createQueryBuilder('r')->willReturn($queryBuilder);
        $queryBuilder->update()->willReturn($queryBuilder);
        $queryBuilder->set('r.status', ':used')->shouldBeCalledOnce()->willReturn($queryBuilder);
        $queryBuilder->where('r.id = :id')->shouldBeCalledOnce()->willReturn($queryBuilder);
        $queryBuilder->andWhere('r.status = :unused')->shouldBeCalledOnce()->willReturn($queryBuilder);
        $queryBuilder->setParameter('id', 17)->shouldBeCalledOnce()->willReturn($queryBuilder);
        $queryBuilder->setParameter('unused', UserResetTokenInterface::STATUS_UNUSED)->shouldBeCalledOnce()->willReturn($queryBuilder);
        $queryBuilder->setParameter('used', UserResetTokenInterface::STATUS_USED)->shouldBeCalledOnce()->willReturn($queryBuilder);
        $queryBuilder->getQuery()->willReturn($query);
    }
}
