<?php

declare(strict_types=1);

namespace Spec\CirclicalUser\Mapper;

use CirclicalUser\Entity\UserResetToken;
use CirclicalUser\Exception\InvalidResetTokenException;
use CirclicalUser\Provider\UserResetTokenInterface;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use PhpSpec\ObjectBehavior;

class UserResetTokenMapperSpec extends ObjectBehavior
{
    /** Require the conditional status transition for the exact reset token. */
    public function let(
        EntityManager $manager,
        EntityRepository $repository,
        QueryBuilder $builder,
        Query $query,
        UserResetToken $token
    ): void {
        $this->setEntityManager($manager);
        $manager->getRepository(UserResetToken::class)->willReturn($repository);
        $repository->createQueryBuilder('r')->willReturn($builder);
        $token->isUsed()->willReturn(true);
        $token->getId()->willReturn(17);
        $builder->update()->willReturn($builder);
        $builder->set('r.status', ':used')->shouldBeCalledOnce()->willReturn($builder);
        $builder->where('r.id = :id')->shouldBeCalledOnce()->willReturn($builder);
        $builder->andWhere('r.status = :unused')->shouldBeCalledOnce()->willReturn($builder);
        $builder->setParameter('id', 17)->shouldBeCalledOnce()->willReturn($builder);
        $builder->setParameter('unused', UserResetTokenInterface::STATUS_UNUSED)->shouldBeCalledOnce()->willReturn($builder);
        $builder->setParameter('used', UserResetTokenInterface::STATUS_USED)->shouldBeCalledOnce()->willReturn($builder);
        $builder->getQuery()->willReturn($query);
    }

    /** Exactly one affected row grants permission to change the password. */
    public function it_accepts_the_first_claim(EntityManager $manager, Query $query, UserResetToken $token): void
    {
        $query->execute()->shouldBeCalledOnce()->willReturn(1);
        $manager->refresh($token)->shouldNotBeCalled();
        $this->update($token);
    }

    /** Simulate another request winning after validation. The stale USED status must not reach a later flush. */
    public function it_refuses_a_lost_claim(EntityManager $manager, Query $query, UserResetToken $token): void
    {
        $query->execute()->shouldBeCalledOnce()->willReturn(0);
        $manager->refresh($token)->shouldBeCalledOnce();
        $this->shouldThrow(InvalidResetTokenException::class)->during('update', [$token]);
    }
}
