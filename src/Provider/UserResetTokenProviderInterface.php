<?php

declare(strict_types=1);

namespace CirclicalUser\Provider;

interface UserResetTokenProviderInterface
{
    /**
     * Get the count of requests in the last 5 minutes
     */
    public function getRequestCount(AuthenticationRecordInterface $authenticationRecord): int;

    /**
     * Get the latest request
     */
    public function get(int $tokenId): ?UserResetTokenInterface;

    /**
     * Modify previously created tokens that are not used, so that their status is invalid. There should only be one
     * valid token at any time.
     */
    public function invalidateUnusedTokens(AuthenticationRecordInterface $authenticationRecord): void;

    public function save(object $entity): void;

    /**
     * When consuming a reset token, atomically change its persisted status from UNUSED to USED.
     * Throw \CirclicalUser\Exception\InvalidResetTokenException if another request claimed or invalidated it,
     * and make sure the entity's in-memory USED status cannot be persisted afterwards.
     * The service changes the password only after this operation succeeds.
     */
    public function update(object $entity): void;
}
