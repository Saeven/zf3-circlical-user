<?php

declare(strict_types=1);

namespace Spec\CirclicalUser\Service;

use CirclicalUser\Entity\Authentication;
use CirclicalUser\Entity\UserResetToken;
use CirclicalUser\Exception\AuthenticationDataException;
use CirclicalUser\Exception\InvalidResetTokenException;
use CirclicalUser\Exception\PasswordResetProhibitedException;
use CirclicalUser\Exception\PersistedUserRequiredException;
use CirclicalUser\Exception\TooManyRecoveryAttemptsException;
use CirclicalUser\Exception\UserWithoutAuthenticationRecordException;
use CirclicalUser\Exception\WeakPasswordException;
use CirclicalUser\Mapper\UserResetTokenMapper;
use CirclicalUser\Provider\AuthenticationRecordInterface;
use CirclicalUser\Provider\UserInterface;
use CirclicalUser\Provider\UserInterface as User;
use CirclicalUser\Exception\BadPasswordException;
use CirclicalUser\Exception\EmailUsernameTakenException;
use CirclicalUser\Exception\MismatchedEmailsException;
use CirclicalUser\Exception\UsernameTakenException;
use CirclicalUser\Mapper\AuthenticationMapper;
use CirclicalUser\Mapper\UserMapper;
use CirclicalUser\Provider\UserResetTokenInterface;
use CirclicalUser\Service\AuthenticationService;
use CirclicalUser\Service\PasswordChecker\PasswordNotChecked;
use CirclicalUser\Service\PasswordChecker\Zxcvbn;
use ParagonIE\Halite\HiddenString;
use ParagonIE\Halite\KeyFactory;
use ParagonIE\Halite\Symmetric\Crypto;
use ParagonIE\Halite\Symmetric\EncryptionKey;
use PhpSpec\Exception\Fracture\MethodNotVisibleException;
use PhpSpec\ObjectBehavior;
use Prophecy\Argument;
use Spec\CirclicalUser\Objects\SampleUser;

class AuthenticationServiceSpec extends ObjectBehavior
{
    private $systemEncryptionKey;

    private $authenticationData;

    private array $originalServer;

    private array $originalCookies;

    public function let(AuthenticationMapper $authenticationMapper, UserMapper $userMapper, User $user, User $userTwo, UserResetTokenMapper $tokenMapper)
    {
        $this->originalServer = $_SERVER;
        $this->originalCookies = $_COOKIE;
        $_COOKIE = [];
        $_SERVER['REMOTE_ADDR'] = '192.0.2.7';

        $hash = password_hash('abc', PASSWORD_DEFAULT);
        $key = KeyFactory::generateEncryptionKey();

        $authenticationData = new Authentication($user->getWrappedObject(), 'userA', $hash, base64_encode($key->getRawKeyMaterial()));
        $this->authenticationData = $authenticationData;

        $orphanAuthData = new Authentication($userTwo->getWrappedObject(), 'orphan', $hash, base64_encode($key->getRawKeyMaterial()));

        $authenticationMapper->findByUsername(Argument::any())->willReturn(null);
        $authenticationMapper->findByUsername('userA')->willReturn($authenticationData);
        $authenticationMapper->findByUsername('orphan')->willReturn($orphanAuthData);
        $authenticationMapper->findByUserId(Argument::any())->willReturn(null);
        $authenticationMapper->findByUserId(1)->willReturn($authenticationData);

        $user->getId()->willReturn(1);
        $user->getAuthenticationRecord()->willReturn($authenticationData);

        $userMapper->findByEmail(Argument::any())->willReturn(null);
        $userMapper->findByEmail('alex@circlical.com')->willReturn($user);
        $userMapper->getUser(Argument::any())->willReturn(null);
        $userMapper->getUser(1)->willReturn($user);

        $this->systemEncryptionKey = KeyFactory::generateEncryptionKey();
        $this->beConstructedWith(
            $authenticationMapper,
            $userMapper,
            $tokenMapper,
            $this->systemEncryptionKey->getRawKeyMaterial(),
            false,
            false,
            new PasswordNotChecked(),
            true,
            true,
            'None',
            2629743
        );
    }

    /** Keep request fixtures local to the example. */
    public function letGo(): void
    {
        $_SERVER = $this->originalServer;
        $_COOKIE = $this->originalCookies;
    }

    public function it_is_initializable()
    {
        $this->shouldHaveType('CirclicalUser\Service\AuthenticationService');
    }

    public function it_returns_null_when_nobody_is_there()
    {
        $this->hasIdentity()->shouldBe(false);
    }

    public function it_returns_true_when_someone_is_there(AuthenticationMapper $authenticationMapper)
    {
        $authenticationMapper->update(Argument::type(AuthenticationRecordInterface::class))->shouldBeCalled();
        $this->authenticate('userA', 'abc');
        $this->hasIdentity()->shouldBe(true);
    }

    public function it_has_a_private_set_identity_function()
    {
        try {
            $this->setIdentity();
            throw new \DomainException("The setIdentity method should not exist!");
        } catch (MethodNotVisibleException $x) {
            // do nothing
        }
    }

    public function it_checks_via_email_second(AuthenticationMapper $authenticationMapper, UserMapper $userMapper)
    {
        $authenticationMapper->update(Argument::type(AuthenticationRecordInterface::class))->shouldBeCalled();
        $userMapper->findByEmail('alex@circlical.com')->shouldBeCalled();
        $user = $this->authenticate('alex@circlical.com', 'abc');
        $user->getId()->shouldBe(1);
    }

    public function it_checks_via_username_first(AuthenticationMapper $authenticationMapper, UserMapper $userMapper)
    {
        $authenticationMapper->update(Argument::type(AuthenticationRecordInterface::class))->shouldBeCalled();
        $userMapper->findByEmail()->shouldNotBeCalled();
        $user = $this->authenticate('userA', 'abc');
        $user->getId()->shouldBe(1);
    }

    public function it_fails_bad_passwords_on_username_checks($authenticationMapper, $userMapper)
    {
        $this->shouldThrow(BadPasswordException::class)->during('authenticate', ['userA', 'def']);
    }

    public function it_fails_bad_users_on_username_checks($authenticationMapper, $userMapper)
    {
        $this->shouldThrow(BadPasswordException::class)->during('authenticate', ['userB', 'def']);
    }

    public function it_fails_bad_passwords_on_email_checks($authenticationMapper, $userMapper)
    {
        $this->shouldThrow(BadPasswordException::class)->during('authenticate', ['alex@circlical.com', 'def']);
    }

    public function it_fails_bad_users_on_email_checks($authenticationMapper, $userMapper)
    {
        $this->shouldThrow(BadPasswordException::class)->during('authenticate', ['unknown@circlical.com', 'def']);
    }

    /** An email address without a password record gets the same response as any other invalid login. */
    public function it_rejects_passwordless_accounts_without_disclosing_their_existence(
        UserMapper $userMapper,
        User $userTwo,
        AuthenticationMapper $authenticationMapper
    ): void {
        $userMapper->findByEmail('no-password@example.com')->willReturn($userTwo);
        $userTwo->getAuthenticationRecord()->willReturn(null);
        $authenticationMapper->update(Argument::any())->shouldNotBeCalled();
        $this->shouldThrow(BadPasswordException::class)->during('authenticate', ['no-password@example.com', 'def']);
        $this->getIdentity()->shouldBe(null);
    }

    public function it_permits_username_changes(AuthenticationMapper $authenticationMapper, UserMapper $userMapper, User $user)
    {
        $authenticationMapper->update(Argument::type(AuthenticationRecordInterface::class))->shouldBeCalled();
        $this->changeUsername($user, 'newUsername');
    }

    public function it_does_nothing_for_same_username_changes($authenticationMapper, $userMapper, $user)
    {
        $this->changeUsername($user, 'userA');
    }

    public function it_declines_username_changes_when_usernames_are_taken($authenticationMapper, $userMapper, User $user1, Authentication $authRecord)
    {
        $user1->getAuthenticationRecord()->willReturn($authRecord);
        $user1->getId()->willReturn(1);
        $this->shouldThrow(UsernameTakenException::class)->during('changeUsername', [$user1, 'orphan']);
    }

    public function it_verify_user_password($authenticationMapper, $userMapper, $user)
    {
        $this->verifyPassword($user, 'abc')->shouldBe(true);
    }

    public function it_failed_verify_bad_user_password($authenticationMapper, $userMapper, $user)
    {
        $this->verifyPassword($user, 'xyz')->shouldBe(false);
    }

    public function it_fails_verify_non_persisted_user($authenticationMapper, $userMapper, User $user4)
    {
        $user4->getId()->willReturn(0);
        $this->shouldThrow(PersistedUserRequiredException::class)->during('verifyPassword', [$user4, 'abc']);
    }

    public function it_returns_authenticated_identities(AuthenticationMapper $authenticationMapper)
    {
        $authenticationMapper->update(Argument::type(AuthenticationRecordInterface::class))->shouldBeCalled();
        $this->authenticate('userA', 'abc');
        $user = $this->getIdentity();
        $user->shouldBeAnInstanceOf(User::class);
        $user->getId()->shouldBe(1);
    }

    private function currentCookiePayload(): string
    {
        $now = time();
        return sprintf('%d:%d:1:userA', $now, $now);
    }

    /** Build an authenticated cookie set with explicit times without sleeping in tests. */
    private function installCookies(string $payload): void
    {
        $systemKey = $this->systemEncryptionKey;
        $userKey = new EncryptionKey(new HiddenString($this->authenticationData->getRawSessionKey()));
        $suffix = hash_hmac('sha256', $this->authenticationData->getRawSessionKey() . $this->authenticationData->getUsername(), $systemKey->getRawKeyMaterial());
        $userTuple = base64_encode(Crypto::encrypt(new HiddenString('1:' . $suffix), $systemKey));
        $contents = base64_encode(Crypto::encrypt(new HiddenString($payload), $userKey));

        $_COOKIE[AuthenticationService::COOKIE_USER] = $userTuple;
        $_COOKIE[AuthenticationService::COOKIE_HASH_PREFIX . $suffix] = $contents;
        $_COOKIE[AuthenticationService::COOKIE_VERIFY_A] = hash_hmac('sha256', $userTuple, $systemKey->getRawKeyMaterial());
        $_COOKIE[AuthenticationService::COOKIE_VERIFY_B] = hash_hmac('sha256', $contents, $userKey->getRawKeyMaterial());
    }

    /** Even a freshly issued cookie from the previous release lacks the original sign-in time. */
    public function it_rejects_a_signed_cookie_without_the_original_sign_in_time(): void
    {
        $this->installCookies(sprintf('%d:1:userA', time()));
        $this->getIdentity()->shouldBe(null);
    }

    /** Only the unversioned four-field payload is valid. */
    public function it_rejects_a_signed_cookie_with_a_version_prefix(): void
    {
        $now = time();
        $this->installCookies(sprintf('v2:%d:%d:1:userA', $now, $now));
        $this->getIdentity()->shouldBe(null);
    }

    /** A recently renewed active session is accepted before the absolute deadline. */
    public function it_accepts_an_active_session_before_the_absolute_limit(): void
    {
        $this->setAuthenticationCookieDuration(60);
        $this->installCookies(sprintf('%d:%d:1:userA', time() - 120, time()));
        $this->getIdentity()->shouldBeAnInstanceOf(User::class);
    }

    /** A fresh idle timestamp must not extend the login indefinitely. */
    public function it_rejects_a_renewed_session_at_its_absolute_limit(): void
    {
        $this->installCookies(sprintf('%d:%d:1:userA', time() - AuthenticationService::DEFAULT_MAX_SESSION_AGE, time()));
        $this->getIdentity()->shouldBe(null);
    }

    /** A runtime cookie duration override stretches the default absolute limit, as the factory setting does. */
    public function it_derives_the_default_absolute_limit_from_a_runtime_cookie_duration(): void
    {
        $this->getMaxSessionAge()->shouldBe(AuthenticationService::DEFAULT_MAX_SESSION_AGE);
        $this->setAuthenticationCookieDuration(7776000);
        $this->getMaxSessionAge()->shouldBe(7776000);

        $this->installCookies(sprintf('%d:%d:1:userA', time() - AuthenticationService::DEFAULT_MAX_SESSION_AGE - 60, time()));
        $this->getIdentity()->shouldBeAnInstanceOf(User::class);
    }

    /** An explicitly configured absolute limit is never stretched by a longer cookie duration. */
    public function it_keeps_an_explicit_absolute_limit_under_a_longer_cookie_duration(
        AuthenticationMapper $authenticationMapper,
        UserMapper $userMapper,
        UserResetTokenMapper $tokenMapper
    ): void {
        $this->beConstructedWith(
            $authenticationMapper,
            $userMapper,
            $tokenMapper,
            $this->systemEncryptionKey->getRawKeyMaterial(),
            false,
            false,
            new PasswordNotChecked(),
            true,
            true,
            'None',
            7776000,
            86400
        );
        $this->setAuthenticationCookieDuration(31536000);
        $this->getMaxSessionAge()->shouldBe(86400);

        $this->installCookies(sprintf('%d:%d:1:userA', time() - 86400, time()));
        $this->getIdentity()->shouldBe(null);
    }

    /** Zero means no idle timeout: persistent cookies last until the absolute deadline instead of expiring at once. */
    public function it_keeps_persistent_cookies_until_the_absolute_deadline_without_an_idle_timeout(): void
    {
        $expiry = new \ReflectionMethod(AuthenticationService::class, 'cookieExpiry');
        $expiry->setAccessible(true);
        $service = $this->getWrappedObject();
        $now = time();
        $startedAt = $now - 100;
        $deadline = $startedAt + AuthenticationService::DEFAULT_MAX_SESSION_AGE;

        $service->setAuthenticationCookieDuration(0);
        if ($expiry->invoke($service, $now, $startedAt) !== $deadline) {
            throw new \RuntimeException('Without an idle timeout, the cookies must last until the absolute deadline.');
        }

        $service->setAuthenticationCookieDuration(60);
        if ($expiry->invoke($service, $now, $startedAt) !== $now + 60) {
            throw new \RuntimeException('With an idle timeout, the cookies must expire at the end of the idle window.');
        }

        // A long-idle session is still accepted.
        $this->setAuthenticationCookieDuration(0);
        $this->installCookies(sprintf('%d:%d:1:userA', $now - 86400, $now - 86400));
        $this->getIdentity()->shouldBeAnInstanceOf(User::class);
    }

    /** Without an idle timeout, the absolute deadline still ends the session. */
    public function it_enforces_the_absolute_deadline_without_an_idle_timeout(): void
    {
        $this->setAuthenticationCookieDuration(0);
        $this->installCookies(sprintf('%d:%d:1:userA', time() - AuthenticationService::DEFAULT_MAX_SESSION_AGE, time() - 86400));
        $this->getIdentity()->shouldBe(null);
    }

    public function it_rejects_a_negative_cookie_duration(): void
    {
        $this->shouldThrow(\InvalidArgumentException::class)->during('setAuthenticationCookieDuration', [-1]);
    }

    /** The idle limit can end the session earlier. */
    public function it_rejects_an_idle_session_inside_the_absolute_limit(): void
    {
        $this->setAuthenticationCookieDuration(60);
        $this->installCookies(sprintf('%d:%d:1:userA', time() - 120, time() - 61));
        $this->getIdentity()->shouldBe(null);
    }

    /** A cookie issued by a node whose clock runs a few seconds ahead stays valid on the other nodes. */
    public function it_accepts_a_session_issued_slightly_ahead_of_the_local_clock(): void
    {
        $issued = time() + 5;
        $this->installCookies(sprintf('%d:%d:1:userA', $issued, $issued));
        $this->getIdentity()->shouldBeAnInstanceOf(User::class);
    }

    /** A missing, future or out-of-order authenticated timestamp cannot postpone expiry. */
    public function it_rejects_invalid_session_timestamps(): void
    {
        $now = time();
        foreach ([':1:1:userA', sprintf('%d:%d:1:userA', $now, $now + 3600), sprintf('%d:%d:1:userA', $now, $now - 1)] as $payload) {
            $this->installCookies($payload);
            $this->getIdentity()->shouldBe(null);
        }
    }

    public function it_rejects_cookies_signed_without_the_secret_keys()
    {
        $systemKey = $this->systemEncryptionKey;
        $userKey = new EncryptionKey(new HiddenString($this->authenticationData->getRawSessionKey()));
        $hashCookieName = hash_hmac('sha256', $this->authenticationData->getRawSessionKey() . $this->authenticationData->getUsername(), $systemKey->getRawKeyMaterial());
        $userTuple = base64_encode(Crypto::encrypt(new HiddenString($this->authenticationData->getUserId() . ":" . $hashCookieName), $systemKey));
        $hashCookieContents = base64_encode(Crypto::encrypt(new HiddenString($this->currentCookiePayload()), $userKey));

        // what the service used to produce: HMACs keyed with the empty string Halite returns for (string) $privateKey
        $_COOKIE[AuthenticationService::COOKIE_USER] = $userTuple;
        $_COOKIE[AuthenticationService::COOKIE_HASH_PREFIX . $hashCookieName] = $hashCookieContents;
        $_COOKIE[AuthenticationService::COOKIE_VERIFY_A] = hash_hmac('sha256', $userTuple, '');
        $_COOKIE[AuthenticationService::COOKIE_VERIFY_B] = hash_hmac('sha256', $hashCookieContents, '');

        $this->getIdentity()->shouldBe(null);
    }

    public function it_fails_when_the_random_hash_cookie_is_bad()
    {
        $systemKey = $this->systemEncryptionKey;
        $userKey = new EncryptionKey(new HiddenString($this->authenticationData->getRawSessionKey()));
        $hashCookieName = hash_hmac('sha256', $this->authenticationData->getRawSessionKey() . $this->authenticationData->getUsername(), $systemKey->getRawKeyMaterial());
        $userTuple = base64_encode(Crypto::encrypt(new HiddenString($this->authenticationData->getUserId() . ":" . $hashCookieName), $systemKey));
        $hashCookieContents = base64_encode(Crypto::encrypt(new HiddenString($this->currentCookiePayload()), $userKey));

        $_COOKIE[AuthenticationService::COOKIE_USER] = $userTuple;
        $_COOKIE[AuthenticationService::COOKIE_HASH_PREFIX . $hashCookieName] = 'g14gdf';
        $_COOKIE[AuthenticationService::COOKIE_VERIFY_A] = hash_hmac('sha256', $userTuple, $systemKey->getRawKeyMaterial());
        $_COOKIE[AuthenticationService::COOKIE_VERIFY_B] = hash_hmac('sha256', $hashCookieContents, $userKey->getRawKeyMaterial());

        $this->getIdentity()->shouldBe(null);
    }

    public function it_bails_when_the_user_tuple_is_not_well_formatted()
    {
        $systemKey = $this->systemEncryptionKey;
        $userKey = new EncryptionKey(new HiddenString($this->authenticationData->getRawSessionKey()));
        $hashCookieName = hash_hmac('sha256', $this->authenticationData->getRawSessionKey() . $this->authenticationData->getUsername(), $systemKey->getRawKeyMaterial());
        $userTuple = base64_encode(Crypto::encrypt(new HiddenString('tanqueray'), $systemKey));
        $hashCookieContents = base64_encode(Crypto::encrypt(new HiddenString($this->currentCookiePayload()), $userKey));

        $_COOKIE[AuthenticationService::COOKIE_USER] = $userTuple;
        $_COOKIE[AuthenticationService::COOKIE_HASH_PREFIX . $hashCookieName] = 'g14gdf';
        $_COOKIE[AuthenticationService::COOKIE_VERIFY_A] = hash_hmac('sha256', $userTuple, $systemKey->getRawKeyMaterial());
        $_COOKIE[AuthenticationService::COOKIE_VERIFY_B] = hash_hmac('sha256', $hashCookieContents, $userKey->getRawKeyMaterial());

        $this->getIdentity()->shouldBe(null);
    }

    public function it_bails_when_the_user_tuple_contains_well_formatted_garbage()
    {
        $systemKey = $this->systemEncryptionKey;
        $userKey = new EncryptionKey(new HiddenString($this->authenticationData->getRawSessionKey()));
        $hashCookieName = hash_hmac('sha256', $this->authenticationData->getRawSessionKey() . $this->authenticationData->getUsername(), $systemKey->getRawKeyMaterial());
        $userTuple = base64_encode(Crypto::encrypt(new HiddenString('A' . ":" . $hashCookieName), $systemKey));
        $hashCookieContents = base64_encode(Crypto::encrypt(new HiddenString($this->currentCookiePayload()), $userKey));

        $_COOKIE[AuthenticationService::COOKIE_USER] = $userTuple;
        $_COOKIE[AuthenticationService::COOKIE_HASH_PREFIX . $hashCookieName] = 'g14gdf';
        $_COOKIE[AuthenticationService::COOKIE_VERIFY_A] = hash_hmac('sha256', $userTuple, $systemKey->getRawKeyMaterial());
        $_COOKIE[AuthenticationService::COOKIE_VERIFY_B] = hash_hmac('sha256', $hashCookieContents, $userKey->getRawKeyMaterial());

        $this->getIdentity()->shouldBe(null);
    }

    public function it_bails_when_the_user_tuple_contains_an_impossible_user_id()
    {
        $systemKey = $this->systemEncryptionKey;
        $userKey = new EncryptionKey(new HiddenString($this->authenticationData->getRawSessionKey()));
        $hashCookieName = hash_hmac('sha256', $this->authenticationData->getRawSessionKey() . $this->authenticationData->getUsername(), $systemKey->getRawKeyMaterial());
        $userTuple = base64_encode(Crypto::encrypt(new HiddenString(15234 . ":" . $hashCookieName), $systemKey));
        $hashCookieContents = base64_encode(Crypto::encrypt(new HiddenString($this->currentCookiePayload()), $userKey));

        $_COOKIE[AuthenticationService::COOKIE_USER] = $userTuple;
        $_COOKIE[AuthenticationService::COOKIE_HASH_PREFIX . $hashCookieName] = 'g14gdf';
        $_COOKIE[AuthenticationService::COOKIE_VERIFY_A] = hash_hmac('sha256', $userTuple, $systemKey->getRawKeyMaterial());
        $_COOKIE[AuthenticationService::COOKIE_VERIFY_B] = hash_hmac('sha256', $hashCookieContents, $userKey->getRawKeyMaterial());

        $this->getIdentity()->shouldBe(null);
    }

    /** A malformed payload must be rejected even if its signature is valid. */
    public function it_bails_when_the_hash_cookie_is_not_well_formatted(): void
    {
        $this->installCookies('1:userA');
        $this->getIdentity()->shouldBe(null);
    }

    private function ninja_power_combinations($array)
    {
        $results = [[]];

        foreach ($array as $element) {
            foreach ($results as $combination) {
                $results[] = array_merge([$element], $combination);
            }
        }

        return $results;
    }

    public function it_fails_when_any_cookies_are_missing()
    {
        $systemKey = $this->systemEncryptionKey;
        $userKey = new EncryptionKey(new HiddenString($this->authenticationData->getRawSessionKey()));
        $hashCookieName = hash_hmac('sha256', $this->authenticationData->getRawSessionKey() . $this->authenticationData->getUsername(), $systemKey->getRawKeyMaterial());
        $userTuple = base64_encode(Crypto::encrypt(new HiddenString($this->authenticationData->getUserId() . ":" . $hashCookieName), $systemKey));
        $hashCookieContents = base64_encode(Crypto::encrypt(new HiddenString($this->currentCookiePayload()), $userKey));

        $cookies = [
            AuthenticationService::COOKIE_USER => $userTuple,
            AuthenticationService::COOKIE_HASH_PREFIX . $hashCookieName => $hashCookieContents,
            AuthenticationService::COOKIE_VERIFY_A => hash_hmac('sha256', $userTuple, $systemKey->getRawKeyMaterial()),
            AuthenticationService::COOKIE_VERIFY_B => hash_hmac('sha256', $hashCookieContents, $userKey->getRawKeyMaterial()),
        ];

        $cookieTypes = array_keys($cookies);
        $results = $this->ninja_power_combinations($cookieTypes);

        foreach ($results as $combinations) {
            $comboCount = count($combinations);
            if ($comboCount != 0 && $comboCount < 4) {
                foreach ($cookieTypes as $c) {
                    unset($_COOKIE[$c]);
                }

                foreach ($combinations as $cookieName) {
                    $_COOKIE[$cookieName] = $cookies[$cookieName];
                }

                $this->getIdentity()->shouldBe(null);
            }
        }
    }

    public function it_fails_when_the_user_verify_hash_is_bad($authenticationMapper)
    {
        $systemKey = $this->systemEncryptionKey;
        $userKey = new EncryptionKey(new HiddenString($this->authenticationData->getRawSessionKey()));
        $hashCookieName = hash_hmac('sha256', $this->authenticationData->getRawSessionKey() . $this->authenticationData->getUsername(), $systemKey->getRawKeyMaterial());
        $userTuple = base64_encode(Crypto::encrypt(new HiddenString($this->authenticationData->getUserId() . ":" . $hashCookieName), $systemKey));
        $hashCookieContents = base64_encode(Crypto::encrypt(new HiddenString($this->currentCookiePayload()), $userKey));

        $_COOKIE[AuthenticationService::COOKIE_USER] = $userTuple;
        $_COOKIE[AuthenticationService::COOKIE_HASH_PREFIX . $hashCookieName] = $hashCookieContents;
        $_COOKIE[AuthenticationService::COOKIE_VERIFY_A] = hash_hmac('sha256', $userTuple, $systemKey->getRawKeyMaterial()) . 'a';
        $_COOKIE[AuthenticationService::COOKIE_VERIFY_B] = hash_hmac('sha256', $hashCookieContents, $userKey->getRawKeyMaterial());

        $authenticationMapper->findByUserId(Argument::any())->shouldNotBeCalled();
        $this->getIdentity()->shouldBe(null);
    }

    public function it_fails_when_the_random_verify_hash_is_bad($authenticationMapper, $userMapper)
    {
        $systemKey = $this->systemEncryptionKey;
        $userKey = new EncryptionKey(new HiddenString($this->authenticationData->getRawSessionKey()));
        $hashCookieName = hash_hmac('sha256', $this->authenticationData->getRawSessionKey() . $this->authenticationData->getUsername(), $systemKey->getRawKeyMaterial());
        $userTuple = base64_encode(Crypto::encrypt(new HiddenString($this->authenticationData->getUserId() . ":" . $hashCookieName), $systemKey));
        $hashCookieContents = base64_encode(Crypto::encrypt(new HiddenString($this->currentCookiePayload()), $userKey));

        $_COOKIE[AuthenticationService::COOKIE_USER] = $userTuple;
        $_COOKIE[AuthenticationService::COOKIE_HASH_PREFIX . $hashCookieName] = $hashCookieContents;
        $_COOKIE[AuthenticationService::COOKIE_VERIFY_A] = hash_hmac('sha256', $userTuple, $systemKey->getRawKeyMaterial());
        $_COOKIE[AuthenticationService::COOKIE_VERIFY_B] = hash_hmac('sha256', $hashCookieContents, $userKey->getRawKeyMaterial()) . 'b';

        $userMapper->getUser(Argument::any())->shouldNotBeCalled();
        $this->getIdentity()->shouldBe(null);
    }

    /** A valid signature cannot make another account's user ID or username match. */
    public function it_rejects_a_signed_cookie_for_a_different_account(): void
    {
        $now = time();
        $this->installCookies(sprintf('%d:%d:2:userA', $now, $now));
        $this->getIdentity()->shouldBe(null);

        $this->installCookies(sprintf('%d:%d:1:userB', $now, $now));
        $this->getIdentity()->shouldBe(null);
    }

    public function it_resets_passwords(AuthenticationMapper $authenticationMapper, User $user)
    {
        $authenticationMapper->update($this->authenticationData)->shouldBeCalled();
        $this->resetPassword($user, 'efg');
    }

    public function it_wont_reset_passwords_when_users_do_not_exist(User $user5)
    {
        $user5->getAuthenticationRecord()->willReturn(null);
        $user5->getId()->willReturn(5);
        $this->shouldThrow(UserWithoutAuthenticationRecordException::class)->during('resetPassword', [$user5, 'efg']);
    }

    public function it_can_create_new_auth_records(AuthenticationMapper $authenticationMapper, User $user5, AuthenticationRecordInterface $newAuth)
    {
        $newAuth->getRawSessionKey()->willReturn(KeyFactory::generateEncryptionKey()->getRawKeyMaterial());
        $newAuth->getUsername()->willReturn('email');
        $newAuth->getUserId()->willReturn(5);
        $user5->getAuthenticationRecord()->willReturn(null);
        $user5->getId()->willReturn(5);
        $user5->setAuthenticationRecord($newAuth)->shouldBeCalled();
        $authenticationMapper->save(Argument::type(AuthenticationRecordInterface::class))->shouldBeCalled();
        $authenticationMapper->create(Argument::type(UserInterface::class), Argument::type('string'), Argument::type('string'), Argument::type('string'))->willReturn($newAuth);
        $this->create($user5, 'userC', 'beestring')->shouldBeAnInstanceOf(AuthenticationRecordInterface::class);
    }

    public function it_wont_overwrite_existing_auth_on_create($authenticationMapper, User $user5)
    {
        $user5->getAuthenticationRecord()->willReturn(null);
        $user5->getId()->willReturn(5);
        $this->shouldThrow(UsernameTakenException::class)->during('create', [$user5, 'userA', 'razorblades']);
    }

    public function it_wont_create_auth_when_email_usernames_belong_to_user_records(AuthenticationMapper $authenticationMapper, User $user5)
    {
        $user5->getAuthenticationRecord()->willReturn(null);
        $user5->getId()->willReturn(5);
        $user5->getEmail()->willReturn('alex@circlical.com');
        $this->shouldThrow(EmailUsernameTakenException::class)->during('create', [$user5, 'alex@circlical.com', 'pepperspray']);
    }

    public function it_does_not_permit_mismatched_emails(User $user6)
    {
        $user6->getAuthenticationRecord()->willReturn(null);
        $user6->getId()->willReturn(1);
        $user6->getEmail()->willReturn('a@b.com');
        $this->shouldThrow(MismatchedEmailsException::class)->during('create', [$user6, 'b@b.com', 'alphabet']);
    }

    public function it_can_clear_identity(AuthenticationMapper $authenticationMapper)
    {
        $this->authenticate('userA', 'abc');
        $authenticationMapper->update(Argument::type(AuthenticationRecordInterface::class))->shouldBeCalled();
        $this->clearIdentity();
        $this->getIdentity()->shouldBe(null);
    }

    public function it_requires_that_users_have_id_during_creation(User $otherUser)
    {
        $otherUser->getId()->willReturn(null);
        $this->shouldThrow(PersistedUserRequiredException::class)->during('create', [$otherUser, 'whoami', 'nobody']);
    }

//
// Test paused, as passwdqc does not yet have php8 support
//
//    public function it_will_create_new_auth_records_with_strong_passwords($authenticationMapper, User $user5, AuthenticationRecordInterface $newAuth, $userMapper, $tokenMapper)
//    {
//        $this->beConstructedWith(
//            $authenticationMapper,
//            $userMapper,
//            $tokenMapper,
//            $this->systemEncryptionKey->getRawKeyMaterial(),
//            false,
//            false,
//            new Passwdqc(),
//            true,
//            true,
//            'None'
//        );
//
//        $newAuth->getRawSessionKey()->willReturn(KeyFactory::generateEncryptionKey()->getRawKeyMaterial());
//        $newAuth->getUsername()->willReturn('email');
//        $newAuth->getUserId()->willReturn(5);
//        $user5->getId()->willReturn(5);
//
//        $authenticationMapper->save(Argument::type(AuthenticationRecordInterface::class))->shouldBeCalled();
//        $authenticationMapper->create(Argument::type('integer'), Argument::type('string'), Argument::type('string'), Argument::type('string'))->willReturn($newAuth);
//        $this->create($user5, 'userC', 'beestring')->shouldBeAnInstanceOf(AuthenticationRecordInterface::class);
//    }

    public function it_wont_create_new_auth_records_with_weak_passwords(
        AuthenticationMapper $authenticationMapper,
        User $user5,
        AuthenticationRecordInterface $newAuth,
        UserMapper $userMapper,
        UserResetTokenMapper $tokenMapper
    ) {
        $this->beConstructedWith(
            $authenticationMapper,
            $userMapper,
            $tokenMapper,
            $this->systemEncryptionKey->getRawKeyMaterial(),
            false,
            false,
            new Zxcvbn([]),
            true,
            true,
            'None',
            2629743
        );

        $newAuth->getRawSessionKey()->willReturn(KeyFactory::generateEncryptionKey()->getRawKeyMaterial());
        $newAuth->getUsername()->willReturn('email');
        $newAuth->getUserId()->willReturn(5);
        $user5->getId()->willReturn(5);

        $this->shouldThrow(WeakPasswordException::class)->during('create', [$user5, 'userC', '123456']);
    }

    public function it_wont_create_new_auth_records_with_weak_passwords_via_zxcvbn(
        AuthenticationMapper $authenticationMapper,
        AuthenticationRecordInterface $newAuth,
        UserMapper $userMapper,
        UserResetTokenMapper $tokenMapper
    ) {
        $this->beConstructedWith(
            $authenticationMapper,
            $userMapper,
            $tokenMapper,
            $this->systemEncryptionKey->getRawKeyMaterial(),
            false,
            false,
            new Zxcvbn([]),
            true,
            true,
            'None',
            2629743
        );

        // Required, since the array-cast can't support closures which are passed by phpspec, even with getWrappedObject()
        include getcwd() . '/bundle/Spec/CirclicalUser/Objects/SampleUser.php';
        $userInstance = new SampleUser(5, [], 'marco@example.com', 'Marco');

        $newAuth->getRawSessionKey()->willReturn(KeyFactory::generateEncryptionKey()->getRawKeyMaterial());
        $newAuth->getUsername()->willReturn('pwUser');
        $newAuth->getUserId()->willReturn(5);
        $authenticationMapper->findByUsername('pwUser')->willReturn(null);
        $userMapper->findByEmail('marco@example.com')->willReturn(null);
        $authenticationMapper->create($userInstance, 'pwUser', Argument::any(), Argument::any())->willReturn($newAuth);


        // PASSWORD QUALITY CHECKS BELOW

        // not ok
        $authenticationMapper->save($newAuth)->shouldNotBeCalled();
        $this->shouldThrow(WeakPasswordException::class)->during('create', [$userInstance, 'pwUser', '123123123']);
        $this->shouldThrow(WeakPasswordException::class)->during('create', [$userInstance, 'pwUser', 'Marco123Marco123']);

        // ok
        $authenticationMapper->save($newAuth)->shouldBeCalled();
        $this->create($userInstance, 'pwUser', '@t738D723fy1928dS')->shouldBeAnInstanceOf(AuthenticationRecordInterface::class);
    }

    /** The address saved on the token is the direct peer, even when the request includes a forwarded address. */
    public function it_binds_a_recovery_token_to_the_peer_ip(User $user, UserResetTokenMapper $tokenMapper): void
    {
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '192.0.2.99';
        $tokenMapper->getRequestCount($this->authenticationData)->willReturn(0);
        $tokenMapper->invalidateUnusedTokens($this->authenticationData)->shouldBeCalled();
        $tokenMapper->save(Argument::type(UserResetToken::class))->shouldBeCalled();
        $token = $this->createRecoveryToken($user);
        $token->isValid($this->authenticationData, $token->getToken(), '192.0.2.7', true, true)->shouldBe(true);

        $tokenMapper->get(1)->willReturn($token);
        $_SERVER['REMOTE_ADDR'] = '192.0.2.99';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '192.0.2.7';
        $this->shouldThrow(\CirclicalUser\Exception\InvalidResetTokenIpAddressException::class)
            ->during('changePasswordWithRecoveryToken', [$user, 1, $token->getToken(), 'newpassword']);
    }

    /** Forwarding headers cannot replace a missing trusted address at either end of the exchange. */
    public function it_requires_a_peer_address_for_ip_bound_tokens(User $user, UserResetToken $token, UserResetTokenMapper $tokenMapper): void
    {
        unset($_SERVER['REMOTE_ADDR']);
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '192.0.2.7';
        $tokenMapper->getRequestCount($this->authenticationData)->willReturn(0);
        $tokenMapper->invalidateUnusedTokens(Argument::any())->shouldNotBeCalled();
        $tokenMapper->save(Argument::any())->shouldNotBeCalled();
        $this->shouldThrow(InvalidResetTokenException::class)->during('createRecoveryToken', [$user]);

        $tokenMapper->get(1)->willReturn($token);
        $token->isValid(Argument::cetera())->shouldNotBeCalled();
        $this->shouldThrow(InvalidResetTokenException::class)->during('changePasswordWithRecoveryToken', [$user, 1, 'token', 'newpassword']);
        $_SERVER['REMOTE_ADDR'] = 'invalid-address';
        $this->shouldThrow(InvalidResetTokenException::class)->during('changePasswordWithRecoveryToken', [$user, 1, 'token', 'newpassword']);
    }

    public function it_creates_forgot_password_hashes(User $user, $tokenMapper)
    {
        $tokenMapper->getRequestCount($this->authenticationData)->willReturn(0);
        $tokenMapper->invalidateUnusedTokens($this->authenticationData)->shouldBeCalled();
        $tokenMapper->save(Argument::any())->shouldBeCalled();
        $this->createRecoveryToken($user)->shouldBeAnInstanceOf(UserResetToken::class);
    }

    public function it_will_refuse_to_accept_too_many_forgot_password_requests(User $user, $tokenMapper)
    {
        $tokenMapper->getRequestCount($this->authenticationData)->willReturn(50);
        $this->shouldThrow(TooManyRecoveryAttemptsException::class)->during('createRecoveryToken', [$user]);
    }

    public function it_wont_create_recovery_tokens_for_authless_users(User $who)
    {
        $who->getAuthenticationRecord()->willReturn(null);
        $who->getId()->willReturn(789);
        $this->shouldThrow(UserWithoutAuthenticationRecordException::class)->during('createRecoveryToken', [$who]);
    }

    public function it_fails_to_create_tokens_when_password_changes_are_prohibited($authenticationMapper, $userMapper, $user)
    {
        $this->beConstructedWith(
            $authenticationMapper,
            $userMapper,
            null,
            $this->systemEncryptionKey->getRawKeyMaterial(),
            false,
            false,
            new PasswordNotChecked(),
            true,
            true,
            'None',
            2629743
        );
        $this->shouldThrow(PasswordResetProhibitedException::class)->during('createRecoveryToken', [$user]);
    }

    public function it_bails_on_password_changes_if_no_provider_is_set($authenticationMapper, $userMapper, $tokenMapper, $user)
    {
        $this->beConstructedWith(
            $authenticationMapper,
            $userMapper,
            null,
            $this->systemEncryptionKey->getRawKeyMaterial(),
            false,
            false,
            new PasswordNotChecked(),
            true,
            true,
            'None',
            2629743
        );
        $this->shouldThrow(PasswordResetProhibitedException::class)->during('changePasswordWithRecoveryToken', [$user, 123, 'string', 'string']);
    }

    public function it_bails_on_password_changes_for_authless_users(User $who)
    {
        $who->getAuthenticationRecord()->willReturn(null);
        $who->getId()->willReturn(789);
        $this->shouldThrow(UserWithoutAuthenticationRecordException::class)->during('changePasswordWithRecoveryToken', [$who, 123, 'string', 'string']);
    }

    public function it_bails_on_password_changes_with_bad_reset_token_ids($user, $tokenMapper)
    {
        $tokenMapper->get(123)->willReturn(null);
        $this->shouldThrow(InvalidResetTokenException::class)->during('changePasswordWithRecoveryToken', [$user, 123, 'string', 'string']);
    }

    /** A concurrent redemption that loses the atomic claim must never change the password or session key. */
    public function it_preserves_credentials_when_another_request_claims_the_token(
        User $user,
        UserResetToken $token,
        UserResetTokenMapper $tokenMapper,
        AuthenticationMapper $authenticationMapper
    ): void {
        $oldHash = $this->authenticationData->getHash();
        $oldKey = $this->authenticationData->getSessionKey();
        $tokenMapper->get(1)->willReturn($token);
        $token->isValid($this->authenticationData, 'token', '192.0.2.7', true, true)->willReturn(true);
        $token->setStatus(UserResetTokenInterface::STATUS_USED)->shouldBeCalledOnce();
        $tokenMapper->update($token)->willThrow(new InvalidResetTokenException());
        $authenticationMapper->update(Argument::any())->shouldNotBeCalled();

        $this->shouldThrow(InvalidResetTokenException::class)->during('changePasswordWithRecoveryToken', [$user, 1, 'token', 'replacement']);
        if ($this->authenticationData->getHash() !== $oldHash || $this->authenticationData->getSessionKey() !== $oldKey) {
            throw new \RuntimeException('A rejected claim modified credentials in memory.');
        }
    }

    /** The account owner can correct a weak password using the same recovery token. */
    public function it_checks_password_strength_before_claiming_a_token(
        User $user,
        UserResetToken $token,
        UserResetTokenMapper $tokenMapper,
        AuthenticationMapper $authenticationMapper,
        UserMapper $userMapper,
        \CirclicalUser\Provider\PasswordCheckerInterface $checker
    ): void {
        $this->beConstructedWith(
            $authenticationMapper,
            $userMapper,
            $tokenMapper,
            $this->systemEncryptionKey->getRawKeyMaterial(),
            false,
            false,
            $checker,
            true,
            true,
            'None',
            2629743
        );
        $tokenMapper->get(1)->willReturn($token);
        $token->isValid(Argument::cetera())->willReturn(true);
        $checker->isStrongPassword('weak', Argument::any())->willReturn(false);
        $token->setStatus(Argument::any())->shouldNotBeCalled();
        $tokenMapper->update(Argument::any())->shouldNotBeCalled();
        $authenticationMapper->update(Argument::any())->shouldNotBeCalled();
        $this->shouldThrow(WeakPasswordException::class)->during('changePasswordWithRecoveryToken', [$user, 1, 'token', 'weak']);
    }

    public function it_modifies_storage_when_password_changes_succeed(User $user, UserResetToken $token, UserResetTokenMapper $tokenMapper, AuthenticationMapper $authenticationMapper)
    {
        $token->isValid(Argument::any(), Argument::any(), Argument::any(), true, true)->willReturn(true);
        $tokenMapper->get(1)->willReturn($token);
        $token->setStatus(UserResetTokenInterface::STATUS_USED)->shouldBeCalled();
        $tokenMapper->update($token)->shouldBeCalledOnce();
        $authenticationMapper->update(Argument::type(AuthenticationRecordInterface::class))->shouldBeCalledOnce();

        $this->changePasswordWithRecoveryToken($user, 1, 'tokenstring', 'newpassword');
    }

    public function it_throws_exceptions_when_tokens_are_invalid(User $user, UserResetToken $token, $tokenMapper)
    {
        $token->isValid(Argument::any(), Argument::any(), Argument::any(), true, true)->willReturn(false);
        $tokenMapper->get(1)->willReturn($token);
        $this->shouldThrow(InvalidResetTokenException::class)->during('changePasswordWithRecoveryToken', [$user, 1, 'tokenstring', 'newpassword']);
    }

    public function it_exposes_its_password_checker()
    {
        $this->getPasswordChecker()->shouldBeAnInstanceOf(PasswordNotChecked::class);
    }

    public function it_forwards_relaxed_token_validation_settings(User $user, UserResetToken $token, UserResetTokenMapper $tokenMapper, AuthenticationMapper $authenticationMapper)
    {
        $this->setValidateFingerprint(false);
        $this->setValidateIp(false);

        $token->isValid($this->authenticationData, 'tokenstring', Argument::any(), false, false)->shouldBeCalled()->willReturn(true);
        $tokenMapper->get(1)->willReturn($token);
        $token->setStatus(UserResetTokenInterface::STATUS_USED)->shouldBeCalled();
        $tokenMapper->update($token)->shouldBeCalled();
        $authenticationMapper->update(Argument::type(AuthenticationRecordInterface::class))->shouldBeCalled();

        $this->changePasswordWithRecoveryToken($user, 1, 'tokenstring', 'newpassword');
    }

    /** Unknown accounts must cost as much to check as real ones, on every supported PHP version. */
    public function it_checks_unknown_accounts_at_the_default_work_factor(): void
    {
        $hash = (new \ReflectionClassConstant(AuthenticationService::class, 'DUMMY_PASSWORD_HASH'))->getValue();
        if (password_get_info($hash)['algoName'] !== 'bcrypt' || password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            throw new \RuntimeException('The dummy password hash does not match the default password work factor');
        }
    }

    public function it_refuses_email_logins_whose_authentication_record_belongs_to_someone_else($userMapper, User $impostor)
    {
        $userMapper->findByEmail('impostor@circlical.com')->willReturn($impostor);
        $impostor->getAuthenticationRecord()->willReturn($this->authenticationData);
        $this->shouldThrow(AuthenticationDataException::class)->during('authenticate', ['impostor@circlical.com', 'abc']);
        $this->hasIdentity()->shouldBe(false);
    }

    public function it_upgrades_outdated_password_hashes_on_login(AuthenticationMapper $authenticationMapper, User $user)
    {
        $legacyHash = password_hash('abc', PASSWORD_BCRYPT, ['cost' => 4]);
        $legacyAuth = new Authentication($user->getWrappedObject(), 'legacy', $legacyHash, base64_encode(KeyFactory::generateEncryptionKey()->getRawKeyMaterial()));
        $authenticationMapper->findByUsername('legacy')->willReturn($legacyAuth);
        $authenticationMapper->update($legacyAuth)->shouldBeCalled();

        $this->authenticate('legacy', 'abc');

        if ($legacyAuth->getHash() === $legacyHash || password_needs_rehash($legacyAuth->getHash(), PASSWORD_DEFAULT) || !password_verify('abc', $legacyAuth->getHash())) {
            throw new \RuntimeException('The outdated password hash was not upgraded');
        }
    }

    public function it_wont_change_usernames_for_users_without_authentication_records(User $authless)
    {
        $authless->getAuthenticationRecord()->willReturn(null);
        $this->shouldThrow(UserWithoutAuthenticationRecordException::class)->during('changeUsername', [$authless, 'whoever']);
    }

    public function it_wont_verify_passwords_for_users_without_authentication_records(User $authless)
    {
        $authless->getId()->willReturn(9);
        $authless->getAuthenticationRecord()->willReturn(null);
        $this->shouldThrow(UserWithoutAuthenticationRecordException::class)->during('verifyPassword', [$authless, 'abc']);
    }

    public function it_wont_register_a_second_authentication_record_for_a_user($authenticationMapper, $user)
    {
        $authenticationMapper->save(Argument::any())->shouldNotBeCalled();
        $this->shouldThrow(\LogicException::class)->during('registerAuthenticationRecord', [$user, 'another', 'password']);
    }
}
