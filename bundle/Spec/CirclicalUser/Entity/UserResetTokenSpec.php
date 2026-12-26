<?php

declare(strict_types=1);

namespace Spec\CirclicalUser\Entity;

use CirclicalUser\Entity\Authentication;
use CirclicalUser\Entity\UserResetToken;
use CirclicalUser\Exception\InvalidResetTokenException;
use CirclicalUser\Exception\InvalidResetTokenFingerprintException;
use CirclicalUser\Exception\InvalidResetTokenIpAddressException;
use CirclicalUser\Exception\MismatchedResetTokenException;
use CirclicalUser\Provider\AuthenticationRecordInterface;
use CirclicalUser\Provider\UserResetTokenInterface;
use ParagonIE\Halite\HiddenString;
use ParagonIE\Halite\Symmetric\Crypto;
use ParagonIE\Halite\Symmetric\EncryptionKey;
use ParagonIE\Halite\KeyFactory;
use Doctrine\ORM\Mapping\Column;
use PhpSpec\ObjectBehavior;
use Prophecy\Argument;

class UserResetTokenSpec extends ObjectBehavior
{
    private $testTime;

    private $rawKeyMaterial;

    function let(AuthenticationRecordInterface $authenticationRecord)
    {
        $_SERVER['HTTP_USER_AGENT'] = 1;
        $_SERVER['HTTP_ACCEPT'] = 1;
        $_SERVER['HTTP_ACCEPT_CHARSET'] = 1;
        $_SERVER['HTTP_ACCEPT_ENCODING'] = 1;
        $_SERVER['HTTP_ACCEPT_LANGUAGE'] = 1;

        $this->rawKeyMaterial = KeyFactory::generateEncryptionKey()->getRawKeyMaterial();
        $authenticationRecord->getRawSessionKey()->willReturn($this->rawKeyMaterial);
        $authenticationRecord->getUserId()->willReturn(1);
        $this->beConstructedWith($authenticationRecord, '10.10.1.1');


        $property = new \ReflectionProperty(UserResetToken::class, 'request_time');
        $property->setAccessible(true);
        $this->testTime = $property->getValue($this->getWrappedObject());
    }

    function it_is_initializable()
    {
        $this->shouldHaveType(UserResetToken::class);
    }

    function it_fails_validity_check_with_a_bad_token(AuthenticationRecordInterface $authenticationRecord)
    {
        $this->isValid($authenticationRecord, 'bad', '10.10.1.1', false, false)->shouldBe(false);
    }

    function it_dies_when_authrecords_are_mismatched(AuthenticationRecordInterface $newAuth)
    {
        $property = new \ReflectionProperty(UserResetToken::class, 'token');
        $property->setAccessible(true);
        $token = $property->getValue($this->getWrappedObject());
        $newAuth->getRawSessionKey()->shouldNotBeCalled();
        $this->shouldThrow(MismatchedResetTokenException::class)->during(
            'isValid',
            [$newAuth, $token, '10.10.1.1', false, false]
        );
    }

    function it_dies_when_the_session_key_is_invalid_despite_the_rest_being_ok(AuthenticationRecordInterface $authenticationRecord)
    {
        $property = new \ReflectionProperty(UserResetToken::class, 'token');
        $property->setAccessible(true);
        $token = $property->getValue($this->getWrappedObject());

        // the authentication record was manipulated during the operation
        $authenticationRecord->getRawSessionKey()->willReturn(KeyFactory::generateEncryptionKey()->getRawKeyMaterial());

        $this->shouldThrow(InvalidResetTokenException::class)->during(
            'isValid',
            [$authenticationRecord, $token, '10.10.1.1', false, false]
        );
    }

    function it_can_validate_ip(AuthenticationRecordInterface $authenticationRecord)
    {
        $property = new \ReflectionProperty(UserResetToken::class, 'token');
        $property->setAccessible(true);
        $token = $property->getValue($this->getWrappedObject());

        $this->shouldThrow(InvalidResetTokenIpAddressException::class)->during(
            'isValid',
            [$authenticationRecord, $token, '5.5.5.5', false, true]
        );
    }

    function it_can_validate_fingerprint(AuthenticationRecordInterface $authenticationRecord)
    {
        $_SERVER['HTTP_USER_AGENT'] = 2;
        $_SERVER['HTTP_ACCEPT'] = 2;
        $_SERVER['HTTP_ACCEPT_CHARSET'] = 2;
        $_SERVER['HTTP_ACCEPT_ENCODING'] = 2;
        $_SERVER['HTTP_ACCEPT_LANGUAGE'] = 2;

        $property = new \ReflectionProperty(UserResetToken::class, 'token');
        $property->setAccessible(true);
        $token = $property->getValue($this->getWrappedObject());

        $this->shouldThrow(InvalidResetTokenFingerprintException::class)->during(
            'isValid',
            [$authenticationRecord, $token, '10.10.1.1', true, false]
        );
    }

    function it_exposes_its_token_and_a_default_id()
    {
        $this->getToken()->shouldBeString();
        $this->getId()->shouldBe(0);
    }

    function it_accepts_known_statuses()
    {
        $this->setStatus(UserResetTokenInterface::STATUS_USED);
        $this->setStatus(UserResetTokenInterface::STATUS_INVALID);
        $this->setStatus(UserResetTokenInterface::STATUS_UNUSED);
    }

    function it_rejects_unknown_statuses()
    {
        $this->shouldThrow(\InvalidArgumentException::class)->during('setStatus', [42]);
    }

    function it_validates_a_genuine_token(AuthenticationRecordInterface $authenticationRecord)
    {
        $token = $this->getWrappedObject()->getToken();
        $this->isValid($authenticationRecord, $token, '10.10.1.1', true, true)->shouldBe(true);
    }

    function it_rejects_a_token_issued_for_another_user(AuthenticationRecordInterface $authenticationRecord)
    {
        $token = $this->getWrappedObject()->getToken();
        $authenticationRecord->getUserId()->willReturn(2);
        $this->shouldThrow(InvalidResetTokenException::class)->during(
            'isValid',
            [$authenticationRecord, $token, '10.10.1.1', false, false]
        );
    }

    function it_rejects_a_token_whose_payload_is_incomplete(AuthenticationRecordInterface $authenticationRecord)
    {
        $token = $this->forgeToken(json_encode(['userId' => 1]));
        $this->shouldThrow(InvalidResetTokenException::class)->during(
            'isValid',
            [$authenticationRecord, $token, '10.10.1.1', false, false]
        );
    }

    function it_fails_a_token_whose_payload_is_not_json(AuthenticationRecordInterface $authenticationRecord)
    {
        $token = $this->forgeToken('this is not json');
        $this->isValid($authenticationRecord, $token, '10.10.1.1', false, false)->shouldBe(false);
    }

    /**
     * Encrypt an arbitrary payload with the record's session key, and plant it as this object's token.
     */
    private function forgeToken(string $payload): string
    {
        $token = base64_encode(
            Crypto::encrypt(
                new \ParagonIE\HiddenString\HiddenString($payload),
                new EncryptionKey(new \ParagonIE\HiddenString\HiddenString($this->rawKeyMaterial))
            )
        );
        $property = new \ReflectionProperty(UserResetToken::class, 'token');
        $property->setAccessible(true);
        $property->setValue($this->getWrappedObject(), $token);

        return $token;
    }

    /** In-memory tokens also respect consumption and invalidation. */
    public function it_rejects_used_or_invalidated_tokens(AuthenticationRecordInterface $authenticationRecord): void
    {
        $token = $this->getToken();
        $this->setStatus(UserResetTokenInterface::STATUS_USED);
        $this->isUsed()->shouldBe(true);
        $this->isValid($authenticationRecord, $token, '10.10.1.1', true, true)->shouldBe(false);
        $this->setStatus(UserResetTokenInterface::STATUS_INVALID);
        $this->isUsed()->shouldBe(false);
        $this->isValid($authenticationRecord, $token, '10.10.1.1', true, true)->shouldBe(false);
    }

    function it_accepts_a_fresh_token(AuthenticationRecordInterface $authenticationRecord)
    {
        $this->isValid($authenticationRecord, $this->getWrappedObject()->getToken(), '10.10.1.1', true, true)->shouldBe(true);
    }

    function it_rejects_tokens_older_than_the_maximum_age(AuthenticationRecordInterface $authenticationRecord)
    {
        $staleToken = base64_encode(Crypto::encrypt(
            new \ParagonIE\HiddenString\HiddenString(json_encode([
                'fingerprint' => $this->getWrappedObject()->getFingerprint(),
                'timestamp' => (string) (time() - UserResetTokenInterface::MAX_AGE_SECONDS - 1),
                'userId' => 1,
            ])),
            new EncryptionKey(new \ParagonIE\HiddenString\HiddenString($this->rawKeyMaterial))
        ));

        $property = new \ReflectionProperty(UserResetToken::class, 'token');
        $property->setAccessible(true);
        $property->setValue($this->getWrappedObject(), $staleToken);

        $this->shouldThrow(InvalidResetTokenException::class)->during(
            'isValid',
            [$authenticationRecord, $staleToken, '10.10.1.1', true, true]
        );
    }

    public function it_maps_an_ip_column_wide_enough_for_ipv6(): void
    {
        $property = new \ReflectionProperty(UserResetToken::class, 'request_ip_address');
        $column = ($property->getAttributes(Column::class)[0] ?? null)?->newInstance();
        // the longest textual IPv6 address embeds an IPv4 address
        if (!$column || $column->length < strlen('ffff:ffff:ffff:ffff:ffff:ffff:255.255.255.255')) {
            throw new \RuntimeException('The request_ip_address column cannot store every IPv6 address');
        }
    }
}
