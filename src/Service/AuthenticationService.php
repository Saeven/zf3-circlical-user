<?php

declare(strict_types=1);

namespace CirclicalUser\Service;

use CirclicalUser\Entity\UserResetToken;
use CirclicalUser\Exception\AuthenticationDataException;
use CirclicalUser\Exception\AuthenticationHashException;
use CirclicalUser\Exception\BadPasswordException;
use CirclicalUser\Exception\EmailUsernameTakenException;
use CirclicalUser\Exception\InvalidResetTokenException;
use CirclicalUser\Exception\MismatchedEmailsException;
use CirclicalUser\Exception\NoSuchUserException;
use CirclicalUser\Exception\PasswordResetProhibitedException;
use CirclicalUser\Exception\PersistedUserRequiredException;
use CirclicalUser\Exception\TooManyRecoveryAttemptsException;
use CirclicalUser\Exception\UsernameTakenException;
use CirclicalUser\Exception\UserWithoutAuthenticationRecordException;
use CirclicalUser\Exception\WeakPasswordException;
use CirclicalUser\Provider\AuthenticationProviderInterface;
use CirclicalUser\Provider\AuthenticationRecordInterface;
use CirclicalUser\Provider\PasswordCheckerInterface;
use CirclicalUser\Provider\UserInterface as User;
use CirclicalUser\Provider\UserProviderInterface;
use CirclicalUser\Provider\UserResetTokenInterface;
use CirclicalUser\Provider\UserResetTokenProviderInterface;
use Exception;
use InvalidArgumentException;
use Laminas\Http\PhpEnvironment\RemoteAddress;
use LogicException;
use ParagonIE\Halite\Alerts\InvalidKey;
use ParagonIE\Halite\KeyFactory;
use ParagonIE\Halite\Symmetric\Crypto;
use ParagonIE\Halite\Symmetric\EncryptionKey;
use ParagonIE\HiddenString\HiddenString;

use function array_filter;
use function array_values;
use function base64_decode;
use function base64_encode;
use function count;
use function ctype_digit;
use function explode;
use function filter_var;
use function hash_equals;
use function hash_hmac;
use function is_numeric;
use function max;
use function min;
use function password_hash;
use function password_needs_rehash;
use function password_verify;
use function session_get_cookie_params;
use function setcookie;
use function sprintf;
use function str_contains;
use function strpos;
use function time;
use function trim;

use const FILTER_VALIDATE_EMAIL;
use const FILTER_VALIDATE_IP;
use const PASSWORD_DEFAULT;
use const PHP_VERSION_ID;

/**
 * Cookie-based authentication service that gives the option of using transient sessions.  It also allows
 * you to log in using email or username.  Note, if you permit an auth model where you allow users to register
 * emails as usernames, it's your responsibility to trigger the username change when the email change occurs.
 */
class AuthenticationService
{
    /**
     * Match PHP's default bcrypt work factor without hashing a dummy password on each request. PHP 8.4 raised the
     * default cost from 10 to 12; a mismatch would let response times reveal which accounts exist.
     */
    private const DUMMY_PASSWORD_HASH = PHP_VERSION_ID >= 80400
        ? '$2y$12$XQeONQjRwTx2CugLHEbl8O/ZD0wWSca4dyww/5z0Hiw/OY5LPt.Ui'
        : '$2y$10$UuB.QNdAhvT3zFV7XPYkWeD61JtQPQo5ScqlHkoHOoUuPKidhODBq';

    /**
     * User cookie, which is verified by COOKIE_VERIFY_A, and contains the name of a randomly generated cookie
     */
    public const COOKIE_USER = '_sessiona';

    /**
     * SHA256 hmac combination that verifies COOKIE_VERIFY_A
     */
    public const COOKIE_VERIFY_A = '_sessionb';

    /**
     * SHA256 hmac combination that verifies a randomly generated cookie
     */
    public const COOKIE_VERIFY_B = '_sessionc';

    /**
     * Non http-only cookie that contains timestamp, can be used for things like JS-detection of inactivity
     * against session expiry
     */
    public const COOKIE_TIMESTAMP = '_sessiont';

    /**
     * Prefix for hash cookies, mmm.
     */
    public const COOKIE_HASH_PREFIX = '__cu';

    /**
     * Stores the user identity after having been authenticated.
     */
    private ?User $identity;

    private AuthenticationProviderInterface $authenticationProvider;

    private UserProviderInterface $userProvider;

    /**
     * A config-defined key that's used to encrypt ID cookie
     */
    private HiddenString $systemEncryptionKey;

    /**
     * Should the cookie expire at the end of the session?
     */
    private bool $transient;

    /**
     * Should the cookie be marked as secure?
     */
    private bool $secure;

    private PasswordCheckerInterface $passwordChecker;

    private ?UserResetTokenProviderInterface $resetTokenProvider;

    /**
     * If password reset is enabled, do we validate the browser fingerprint?
     */
    private bool $validateFingerprint;

    /**
     * If password reset is enabled, do we validate the user IP address?
     */
    private bool $validateIp;

    /**
     * Samesite cookie attribute
     */
    private string $sameSite;

    /**
     * Idle timeout in seconds, added to 'now' for cookie expiry. Zero means no idle timeout.
     */
    private int $authenticationCookieDuration;

    /**
     * Maximum elapsed seconds since the original sign-in, including active sessions. Null when not explicitly
     * configured; the effective limit then follows the cookie duration, see getMaxSessionAge().
     */
    private ?int $maxSessionAge;

    public const DEFAULT_MAX_SESSION_AGE = 2629743;

    /** Seconds a cookie timestamp may run ahead of this server's clock, to absorb drift between nodes. */
    private const CLOCK_SKEW_TOLERANCE = 60;

    /**
     * @param ?UserResetTokenProviderInterface $resetTokenProvider If not null, permit password reset
     * @param string $systemEncryptionKey The raw material of a Halite-generated encryption key, stored in config.
     * @param bool $transient True if cookies should expire at the end of the session (zero value, for expiry)
     * @param bool $secure True if cookies should be marked as 'Secure', enforced as 'true' in production by this service's Factory
     * @param PasswordCheckerInterface $passwordChecker Optional, a password checker implementation
     * @param bool $validateFingerprint If password reset is enabled, do we validate the browser fingerprint?
     * @param bool $validateIp If password reset is enabled, do we validate the user IP address?
     * @param string $sameSite Should be one of 'None', 'Lax' or 'Strict'.
     * @param ?int $maxSessionAge Absolute limit in seconds, independent of cookie renewal. When null, the larger of the
     *                            cookie duration and DEFAULT_MAX_SESSION_AGE.
     */
    public function __construct(
        AuthenticationProviderInterface $authenticationProvider,
        UserProviderInterface $userProvider,
        ?UserResetTokenProviderInterface $resetTokenProvider,
        string $systemEncryptionKey,
        bool $transient,
        bool $secure,
        PasswordCheckerInterface $passwordChecker,
        bool $validateFingerprint,
        bool $validateIp,
        string $sameSite,
        int $authenticationCookieDuration,
        ?int $maxSessionAge = null
    ) {
        if ($maxSessionAge !== null && $maxSessionAge <= 0) {
            throw new InvalidArgumentException('max_session_age must be a positive number of seconds.');
        }

        $this->maxSessionAge = $maxSessionAge;
        $this->identity = null;
        $this->authenticationProvider = $authenticationProvider;
        $this->userProvider = $userProvider;
        $this->systemEncryptionKey = new HiddenString($systemEncryptionKey);
        $this->transient = $transient;
        $this->secure = $secure;
        $this->passwordChecker = $passwordChecker;
        $this->resetTokenProvider = $resetTokenProvider;
        $this->validateFingerprint = $validateFingerprint;
        $this->validateIp = $validateIp;
        $this->sameSite = $sameSite;
        $this->setAuthenticationCookieDuration($authenticationCookieDuration);
    }

    /**
     * Check to see if a user is logged in
     */
    public function hasIdentity(): bool
    {
        return $this->getIdentity() !== null;
    }

    /**
     * Authenticate a user
     */
    private function setIdentity(User $user): void
    {
        $this->identity = $user;
    }

    /**
     * Implemented for fringe cases where you need conditional behavior.  Recommend relying
     * on the configuration files wherever possible.
     */
    public function setValidateFingerprint(bool $validateFingerprint): void
    {
        $this->validateFingerprint = $validateFingerprint;
    }

    /**
     * Implemented for fringe cases where you need conditional behavior.  Recommend relying
     * on the configuration files wherever possible.
     */
    public function setValidateIp(bool $validateIp): void
    {
        $this->validateIp = $validateIp;
    }

    public function getPasswordChecker(): PasswordCheckerInterface
    {
        return $this->passwordChecker;
    }

    /**
     * Sign in immediately with a username or email and password. Subclasses requiring another factor
     * must override this method, which is also called by AuthenticationPlugin::authenticate().
     *
     * @throws BadPasswordException For invalid credentials, including an unknown username or email.
     * @throws AuthenticationDataException Can be thrown if your database isn't properly structured, e.g. distinct emails.
     */
    public function authenticate(string $username, string $password): User
    {
        return $this->establishSession($this->verifyCredentials($username, $password));
    }

    /**
     * Check the password and upgrade its hash without starting a session. Subclasses can require
     * another factor before calling establishSession() for the verified account.
     */
    final protected function verifyCredentials(string $username, string $password): AuthenticationRecordInterface
    {
        $auth = $this->authenticationProvider->findByUsername($username);

        if (!$auth && filter_var($username, FILTER_VALIDATE_EMAIL)) {
            if ($user = $this->userProvider->findByEmail($username)) {
                $auth = $user->getAuthenticationRecord();
                if ($auth && $auth->getUser() !== $user) {
                    throw new AuthenticationDataException();
                }
            }
        }

        // Do one password check for every login attempt. A dummy hash can never grant a session.
        $hash = $auth ? $auth->getHash() : self::DUMMY_PASSWORD_HASH;
        if (!password_verify($password, $hash) || !$auth) {
            throw new BadPasswordException();
        }

        if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            $auth->setHash(password_hash($password, PASSWORD_DEFAULT));
            $this->authenticationProvider->update($auth);
        }

        return $auth;
    }

    /**
     * Grant a session for this record without checking credentials or proof of a previous check.
     * The subclass must verify every required factor for the same account. Across requests, resolve
     * the record from a trusted, single-use challenge bound to the verified account and browser.
     * Never select the account from a client-supplied user ID.
     */
    final protected function establishSession(AuthenticationRecordInterface $auth): User
    {
        $user = $auth->getUser();
        $this->resetAuthenticationKey($auth);
        $this->setSessionCookies($auth);
        $this->setIdentity($user);

        return $user;
    }

    /**
     * Change an auth record username given a user id and a new username. Note that it may throw a NoSuchUserException when the user's authentication records couldn't be found
     *
     * @throws NoSuchUserException
     * @throws UsernameTakenException
     * @throws UserWithoutAuthenticationRecordException
     */
    public function changeUsername(User $user, string $newUsername): AuthenticationRecordInterface
    {
        $auth = $user->getAuthenticationRecord();

        if (!$auth) {
            throw new UserWithoutAuthenticationRecordException();
        }

        // check to see if already taken
        if ($otherAuth = $this->authenticationProvider->findByUsername($newUsername)) {
            if ($auth === $otherAuth) {
                return $auth;
            }

            throw new UsernameTakenException();
        }

        $auth->setUsername($newUsername);
        $this->authenticationProvider->update($auth);

        return $auth;
    }

    /**
     * Set the auth session cookies that can be used to regenerate the session on subsequent visits
     *
     * @throws InvalidKey
     */
    private function setSessionCookies(AuthenticationRecordInterface $authentication, ?int $startedAt = null): void
    {
        $systemKey = new EncryptionKey($this->systemEncryptionKey);
        $sessionKey = new HiddenString($authentication->getRawSessionKey());
        $userKey = new EncryptionKey($sessionKey);
        $hashCookieName = hash_hmac('sha256', $sessionKey->getString() . $authentication->getUsername(), $systemKey->getRawKeyMaterial());
        $userTuple = base64_encode(Crypto::encrypt(new HiddenString($authentication->getUserId() . ':' . $hashCookieName), $systemKey));
        $now = time();
        // A node whose clock runs behind must not issue a payload that starts after it was issued.
        $startedAt = min($startedAt ?? $now, $now);
        $payload = sprintf('%d:%d:%s:%s', $startedAt, $now, $authentication->getUserId(), $authentication->getUsername());
        $hashCookieContents = base64_encode(Crypto::encrypt(new HiddenString($payload), $userKey));

        $expiry = $this->cookieExpiry($now, $startedAt);

        //
        // 1 - Set the cookie that contains the user ID, and hash cookie name
        //
        $this->setCookie(
            self::COOKIE_USER,
            $userTuple,
            $expiry
        );

        //
        // 2 - Set the cookie with random name, that contains a verification hash, that's a function of the switching session key
        //
        $this->setCookie(
            self::COOKIE_HASH_PREFIX . $hashCookieName,
            $hashCookieContents,
            $expiry
        );

        //
        // 3 - Set the sign cookie, that acts as a safeguard against tampering
        //
        $this->setCookie(
            self::COOKIE_VERIFY_A,
            hash_hmac('sha256', $userTuple, $systemKey->getRawKeyMaterial()),
            $expiry
        );

        //
        // 4 - Set a sign cookie for the hashCookie's values
        //
        $this->setCookie(
            self::COOKIE_VERIFY_B,
            hash_hmac('sha256', $hashCookieContents, $userKey->getRawKeyMaterial()),
            $expiry
        );

        //
        // 5 - Set the timeout cookie
        //
        $this->setCookie(
            self::COOKIE_TIMESTAMP,
            (string) $expiry,
            $expiry,
            false
        );
    }

    /**
     * Browser expiry for the session cookies. Transient cookies end with the browser session. Persistent cookies
     * last for the idle window, capped at the absolute deadline. A cookie duration of zero means no idle timeout,
     * so only the absolute deadline applies.
     */
    private function cookieExpiry(int $now, int $startedAt): int
    {
        if ($this->transient) {
            return 0;
        }

        $deadline = $startedAt + $this->getMaxSessionAge();

        return $this->authenticationCookieDuration === 0 ? $deadline : min($now + $this->authenticationCookieDuration, $deadline);
    }

    /**
     * Set a cookie with values defined by configuration
     */
    private function setCookie(string $name, string $value, int $expiry, bool $httpOnly = true): void
    {
        $sessionParameters = session_get_cookie_params();
        setcookie(
            $name,
            $value,
            [
                'expires' => $expiry,
                'path' => '/',
                'domain' => (string) $sessionParameters['domain'],
                'secure' => $this->secure,
                'httponly' => $httpOnly,
                'samesite' => $this->sameSite,
            ]
        );
    }

    /**
     * Rifle through 4 cookies, ensuring that all details line up.  If they do, we accept that the cookies authenticate
     * a specific user.
     *
     * Some notes:
     *
     *  - COOKIE_VERIFY_A is a do-not-decrypt check of COOKIE_USER
     *  - COOKIE_VERIFY_B is a do-not-decrypt check of the random-named-cookie specified by COOKIE_USER
     *  - COOKIE_USER has its contents encrypted by the system key
     *  - the random-named-cookie has its contents encrypted by the user key
     *
     * @see self::setSessionCookies
     *
     * @throws InvalidKey
     */
    public function getIdentity(): ?User
    {
        if ($this->identity) {
            return $this->identity;
        }

        if (!isset($_COOKIE[self::COOKIE_VERIFY_A], $_COOKIE[self::COOKIE_VERIFY_B], $_COOKIE[self::COOKIE_USER])) {
            return null;
        }

        $systemKey = new EncryptionKey($this->systemEncryptionKey);
        $verificationCookie = $_COOKIE[self::COOKIE_VERIFY_A];
        $hashPass = hash_equals(
            hash_hmac('sha256', $_COOKIE[self::COOKIE_USER], $systemKey->getRawKeyMaterial()),
            $verificationCookie
        );

        //
        // 1. Is the verify cookie still equivalent to the user cookie, if so, do not decrypt
        //
        if (!$hashPass) {
            return null;
        }

        //
        // 2. If the user cookie was not tampered with, decrypt its contents with the system key
        //
        try {
            $userTuple = Crypto::decrypt(base64_decode($_COOKIE[self::COOKIE_USER]), $systemKey)->getString();

            if (strpos($userTuple, ':') === false) {
                throw new LogicException();
            }

            // paranoid, make sure we have everything we need
            $explodedUserTuple = @explode(":", $userTuple, 2);
            if (count($explodedUserTuple) !== 2) {
                throw new AuthenticationDataException();
            }

            @[$cookieUserId, $hashCookieSuffix] = $explodedUserTuple;

            /** @psalm-suppress PossiblyNullArgument */
            if (!is_numeric($cookieUserId) || !trim($hashCookieSuffix)) {
                throw new AuthenticationDataException();
            }

            if (!($auth = $this->authenticationProvider->findByUserId($cookieUserId))) {
                throw new NoSuchUserException();
            }

            $hashCookieName = self::COOKIE_HASH_PREFIX . $hashCookieSuffix;

            //
            // 2. Check the hashCookie for corroborating data
            //
            if (!isset($_COOKIE[$hashCookieName])) {
                throw new AuthenticationDataException();
            }

            $userKey = new EncryptionKey(new HiddenString($auth->getRawSessionKey()));
            $hashPass = hash_equals(
                hash_hmac('sha256', $_COOKIE[$hashCookieName], $userKey->getRawKeyMaterial()),
                $_COOKIE[self::COOKIE_VERIFY_B]
            );

            if (!$hashPass) {
                throw new AuthenticationHashException();
            }

            //
            // 3. Decrypt the hash cookie with the user key
            //
            $hashedCookieContents = Crypto::decrypt(base64_decode($_COOKIE[$hashCookieName]), $userKey)->getString();
            $fields = explode(':', $hashedCookieContents, 4);
            if (count($fields) !== 4) {
                throw new AuthenticationDataException();
            }

            [$startedAt, $issuedAt, $hashedUserId, $hashedUsername] = $fields;
            $now = time();
            if (
                !ctype_digit($startedAt)
                || !ctype_digit($issuedAt)
                || (int) $startedAt > (int) $issuedAt
                || (int) $issuedAt > $now + self::CLOCK_SKEW_TOLERANCE
                || $now - (int) $startedAt >= $this->getMaxSessionAge()
                || ($this->authenticationCookieDuration > 0 && $now - (int) $issuedAt >= $this->authenticationCookieDuration)
            ) {
                throw new AuthenticationDataException();
            }

            if ($hashedUserId !== $cookieUserId) {
                throw new AuthenticationHashException();
            }

            if ($hashedUsername !== $auth->getUsername()) {
                throw new AuthenticationHashException();
            }

            $this->purgeHashCookies($hashCookieName);

            //
            // 4. Cookies check out - it's up to the user provider now
            //
            $user = $auth->getUser();
            $this->setIdentity($user);

            // Renew the idle window without moving the absolute sign-in deadline.
            if ($this->authenticationCookieDuration !== 0) {
                $this->setSessionCookies($auth, (int) $startedAt);
            }

            return $this->identity;
        } catch (Exception $x) {
            $this->purgeHashCookies();
        }

        return null;
    }

    /**
     * Remove all hash cookies, potentially saving one
     */
    private function purgeHashCookies(?string $skipCookie = null): void
    {
        $sp = session_get_cookie_params();
        $killTime = time() - 3600;
        foreach ($_COOKIE as $cookieName => $value) {
            if ($cookieName !== $skipCookie && str_contains($cookieName, self::COOKIE_HASH_PREFIX)) {
                setcookie($cookieName, '', $killTime, '/', $sp['domain'], false, true);
            }
        }
    }

    /**
     * @param User $user Used by some password checkers to provide better checking
     * @throws WeakPasswordException
     */
    private function enforcePasswordStrength(string $password, User $user): void
    {
        $userData = array_values(array_filter(array_values((array) $user), 'is_string'));
        if (!$this->passwordChecker->isStrongPassword($password, $userData)) {
            throw new WeakPasswordException();
        }
    }

    /**
     * Reset this user's password
     *
     * @param User $user The user to whom this password gets assigned
     * @param string $newPassword Cleartext password that's being hashed
     * @throws NoSuchUserException
     * @throws WeakPasswordException
     */
    public function resetPassword(User $user, string $newPassword): void
    {
        $this->enforcePasswordStrength($newPassword, $user);

        $auth = $user->getAuthenticationRecord();
        if (!$auth) {
            throw new UserWithoutAuthenticationRecordException();
        }

        $this->replacePassword($auth, $newPassword);
    }

    private function replacePassword(AuthenticationRecordInterface $auth, string $newPassword): void
    {
        $auth->setHash(password_hash($newPassword, PASSWORD_DEFAULT));
        $this->resetAuthenticationKey($auth);
    }

    /**
     * Validate user password
     *
     * @param User $user The user to validate password for
     * @param string $password Cleartext password that'w will be verified
     * @throws PersistedUserRequiredException
     * @throws UserWithoutAuthenticationRecordException
     */
    public function verifyPassword(User $user, string $password): bool
    {
        if (!$user->getId()) {
            throw new PersistedUserRequiredException("Your user must have an ID before you can create auth records with it");
        }

        $auth = $user->getAuthenticationRecord();
        if (!$auth) {
            throw new UserWithoutAuthenticationRecordException();
        }

        return password_verify($password, $auth->getHash());
    }

    /**
     * Register a new user into the auth tables, and, log them in. Essentially calls registerAuthenticationRecord
     * and then stores the necessary cookies and identity into the service.
     *
     * @throws PersistedUserRequiredException
     */
    public function create(User $user, string $username, string $password): AuthenticationRecordInterface
    {
        $this->enforcePasswordStrength($password, $user);

        $auth = $this->registerAuthenticationRecord($user, $username, $password);
        $this->setSessionCookies($auth);
        $this->setIdentity($user);

        return $auth;
    }

    /**
     * Very similar to create, except that it won't log the user in.  This was created to satisfy circumstances where
     * you are creating users from an admin panel for example.  This function is also used by create.
     *
     * Note, this method does not check password strength!
     *
     * @throws EmailUsernameTakenException
     * @throws MismatchedEmailsException
     * @throws PersistedUserRequiredException
     * @throws UsernameTakenException
     */
    public function registerAuthenticationRecord(User $user, string $username, string $password): AuthenticationRecordInterface
    {
        if (!$user->getId()) {
            throw new PersistedUserRequiredException("Your user must have an ID before you can create auth records with it");
        }

        if ($user->getAuthenticationRecord() !== null) {
            throw new LogicException("This user already has an existing authentication record");
        }

        if ($this->authenticationProvider->findByUsername($username)) {
            throw new UsernameTakenException();
        }

        if (filter_var($username, FILTER_VALIDATE_EMAIL)) {
            if ($user->getEmail() !== $username) {
                throw new MismatchedEmailsException();
            }

            if ($emailUser = $this->userProvider->findByEmail($username)) {
                if ($emailUser !== $user) {
                    throw new EmailUsernameTakenException();
                }
            }
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        $auth = $this->authenticationProvider->create(
            $user,
            $username,
            $hash,
            KeyFactory::generateEncryptionKey()->getRawKeyMaterial()
        );
        $user->setAuthenticationRecord($auth);
        $this->authenticationProvider->save($auth);

        return $auth;
    }

    /**
     * Resalt a user's authentication table salt
     */
    private function resetAuthenticationKey(AuthenticationRecordInterface $auth): AuthenticationRecordInterface
    {
        $key = KeyFactory::generateEncryptionKey();
        $auth->setRawSessionKey($key->getRawKeyMaterial());
        $this->authenticationProvider->update($auth);

        return $auth;
    }

    /**
     * Logout.  Reset the user authentication key, and delete all cookies.
     */
    public function clearIdentity(): void
    {
        if ($user = $this->getIdentity()) {
            if ($auth = $user->getAuthenticationRecord()) {
                $this->resetAuthenticationKey($auth);
            }
        }

        $sp = session_get_cookie_params();
        $killTime = time() - 3600;
        foreach ([self::COOKIE_USER, self::COOKIE_VERIFY_A, self::COOKIE_VERIFY_B, self::COOKIE_TIMESTAMP] as $cookieName) {
            setcookie($cookieName, '', $killTime, '/', $sp['domain'], false, true);
        }

        $this->identity = null;
    }

    /** Use the web server's peer address at both ends of recovery. Ignore client-supplied forwarding headers. */
    private function recoveryIpAddress(): string
    {
        $address = (new RemoteAddress())->getIpAddress();
        if (filter_var($address, FILTER_VALIDATE_IP) === false) {
            if ($this->validateIp) {
                throw new InvalidResetTokenException('A valid client IP address is required for password recovery.');
            }

            return '';
        }

        return $address;
    }

    /**
     * Forgot-password mechanisms are a potential back door; but they're needed.  This only takes care
     * of hash generation.
     *
     * @throws NoSuchUserException
     * @throws PasswordResetProhibitedException
     * @throws InvalidResetTokenException When IP validation is enabled and the client address is unavailable.
     * @throws TooManyRecoveryAttemptsException
     */
    public function createRecoveryToken(User $user): UserResetToken
    {
        if (!$this->resetTokenProvider) {
            throw new PasswordResetProhibitedException('The configuration currently prohibits the resetting of passwords!');
        }

        $auth = $user->getAuthenticationRecord();
        if (!$auth) {
            throw new UserWithoutAuthenticationRecordException();
        }

        if ($this->resetTokenProvider->getRequestCount($auth) > 5) {
            throw new TooManyRecoveryAttemptsException();
        }

        $address = $this->recoveryIpAddress();
        $this->resetTokenProvider->invalidateUnusedTokens($auth);

        $token = new UserResetToken($auth, $address);
        $this->resetTokenProvider->save($token);

        return $token;
    }

    /**
     * @throws InvalidResetTokenException
     * @throws NoSuchUserException
     * @throws PasswordResetProhibitedException
     * @throws WeakPasswordException
     */
    public function changePasswordWithRecoveryToken(User $user, int $tokenId, string $token, string $newPassword): void
    {
        if (!$this->resetTokenProvider) {
            throw new PasswordResetProhibitedException('The configuration currently prohibits the resetting of passwords!');
        }

        $auth = $user->getAuthenticationRecord();
        if (!$auth) {
            throw new UserWithoutAuthenticationRecordException();
        }

        $resetToken = $this->resetTokenProvider->get($tokenId);
        if (!$resetToken) {
            throw new InvalidResetTokenException();
        }

        if (!$resetToken->isValid($auth, $token, $this->recoveryIpAddress(), $this->validateFingerprint, $this->validateIp)) {
            throw new InvalidResetTokenException();
        }

        // Reject weak passwords before consuming a valid token. A lost claim must leave credentials untouched.
        $this->enforcePasswordStrength($newPassword, $user);
        $resetToken->setStatus(UserResetTokenInterface::STATUS_USED);
        $this->resetTokenProvider->update($resetToken);
        $this->replacePassword($auth, $newPassword);
    }

    /**
     * Allow the override of the authentication cookies' durations.  Though this should be set via factory,
     * this is to help with cache/database-based configurations that may need it.
     *
     * @param int $authenticationCookieDuration Idle timeout in seconds. Zero means no idle timeout.
     * @throws InvalidArgumentException For a negative duration.
     */
    public function setAuthenticationCookieDuration(int $authenticationCookieDuration): void
    {
        if ($authenticationCookieDuration < 0) {
            throw new InvalidArgumentException('cookie_duration must be zero or a positive number of seconds.');
        }

        $this->authenticationCookieDuration = $authenticationCookieDuration;
    }

    /**
     * The absolute session limit in effect. An explicitly configured limit always applies. Otherwise the default
     * stretches to the current cookie duration, however that was set, so a longer idle window is never cut short.
     */
    public function getMaxSessionAge(): int
    {
        return $this->maxSessionAge ?? max(self::DEFAULT_MAX_SESSION_AGE, $this->authenticationCookieDuration);
    }
}
