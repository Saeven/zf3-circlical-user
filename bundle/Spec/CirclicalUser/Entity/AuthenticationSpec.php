<?php

namespace Spec\CirclicalUser\Entity;

use CirclicalUser\Entity\Authentication;
use CirclicalUser\Provider\AuthenticationRecordInterface;
use CirclicalUser\Provider\UserInterface;
use DateTimeImmutable;
use PhpSpec\ObjectBehavior;

class AuthenticationSpec extends ObjectBehavior
{
    function let(UserInterface $user)
    {
        $user->getId()->willReturn(12);
        $this->beConstructedWith($user, 'alex@example.com', 'hash', base64_encode('raw-key'));
    }

    function it_is_initializable()
    {
        $this->shouldHaveType(Authentication::class);
        $this->shouldImplement(AuthenticationRecordInterface::class);
    }

    function it_exposes_its_user_and_credentials(UserInterface $user)
    {
        $this->getUser()->shouldBe($user);
        $this->getUserId()->shouldBe(12);
        $this->getUsername()->shouldBe('alex@example.com');
        $this->getHash()->shouldBe('hash');
    }

    function it_can_change_username_and_hash()
    {
        $this->setUsername('other@example.com');
        $this->setHash('newhash');
        $this->getUsername()->shouldBe('other@example.com');
        $this->getHash()->shouldBe('newhash');
    }

    function it_stores_session_keys_base64_encoded()
    {
        $this->getSessionKey()->shouldBe(base64_encode('raw-key'));
        $this->getRawSessionKey()->shouldBe('raw-key');

        $this->setRawSessionKey('another-key');
        $this->getSessionKey()->shouldBe(base64_encode('another-key'));
        $this->getRawSessionKey()->shouldBe('another-key');

        $this->setSessionKey(base64_encode('third-key'));
        $this->getRawSessionKey()->shouldBe('third-key');
    }

    function it_stores_reset_hash_and_expiry()
    {
        $expiry = new DateTimeImmutable('+1 hour');
        $this->setResetHash('reset');
        $this->setResetExpiry($expiry);
        $this->getResetHash()->shouldBe('reset');
        $this->getResetExpiry()->shouldBe($expiry);
    }
}
