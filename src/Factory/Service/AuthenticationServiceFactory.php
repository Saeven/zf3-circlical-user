<?php

declare(strict_types=1);

namespace CirclicalUser\Factory\Service;

use CirclicalUser\Mapper\AuthenticationMapper;
use CirclicalUser\Mapper\UserMapper;
use CirclicalUser\Mapper\UserResetTokenMapper;
use CirclicalUser\Provider\PasswordCheckerInterface;
use CirclicalUser\Service\AuthenticationService;
use Error;
use InvalidArgumentException;
use Laminas\ServiceManager\Factory\FactoryInterface;
use Psr\Container\ContainerInterface;
use RuntimeException;

use function base64_decode;
use function ctype_digit;
use function is_a;
use function is_bool;
use function is_callable;
use function is_int;
use function is_string;
use function sprintf;
use function strpos;
use function trigger_error;

use const E_USER_DEPRECATED;

class AuthenticationServiceFactory implements FactoryInterface
{
    public function __invoke(ContainerInterface $container, $requestedName, ?array $options = null)
    {
        if (!is_string($requestedName) || $requestedName === '') {
            throw new RuntimeException('An authentication service name is required.');
        }

        if (!is_a($requestedName, AuthenticationService::class, true)) {
            trigger_error(
                sprintf('Registering AuthenticationServiceFactory under "%s" is deprecated. Using the base AuthenticationService. Alias this key to the intended class instead.', $requestedName),
                E_USER_DEPRECATED
            );
            $requestedName = AuthenticationService::class;
        }

        $config = $container->get('config');
        $userConfig = $config['circlical']['user'];
        $userProvider = $userConfig['providers']['user'] ?? UserMapper::class;
        $authMapper = $userConfig['providers']['auth'] ?? AuthenticationMapper::class;
        $resetTokenProvider = null;

        if (!empty($userConfig['auth']['password_reset_tokens']['enabled'])) {
            $resetTokenProvider = $userConfig['providers']['reset'] ?? UserResetTokenMapper::class;
        }

        $secure = false;
        if (isset($userConfig['auth']['secure_cookies'])) {
            if (is_callable($userConfig['auth']['secure_cookies'] ?? null)) {
                $secure = $userConfig['auth']['secure_cookies']();
                if (!is_bool($secure)) {
                    throw new RuntimeException("The secure_cookies callback for CirclicalUser must return a boolean value.");
                }
            } else {
                $secure = $userConfig['auth']['secure_cookies'];
            }
        }

        $arguments = [
            $container->get($authMapper),
            $container->get($userProvider),
            is_string($resetTokenProvider) ? $container->get($resetTokenProvider) : null,
            base64_decode($userConfig['auth']['crypto_key']),
            $userConfig['auth']['transient'],
            $secure,
            $container->get(PasswordCheckerInterface::class),
            $userConfig['auth']['password_reset_tokens']['validate_fingerprint'] ?? $userConfig['password_reset_tokens']['validate_fingerprint'] ?? true,
            $userConfig['auth']['password_reset_tokens']['validate_ip'] ?? $userConfig['password_reset_tokens']['validate_ip'] ?? false,
            $userConfig['auth']['samesite_policy'] ?? 'None',
            self::seconds($userConfig['auth']['cookie_duration'] ?? 2629743, 'cookie_duration', 0),
            // Null lets the service derive the limit from the cookie duration, including later runtime overrides.
            isset($userConfig['auth']['max_session_age']) ? self::seconds($userConfig['auth']['max_session_age'], 'max_session_age', 1) : null,
        ];

        try {
            return new $requestedName(...$arguments);
        } catch (Error $error) {
            if (strpos($error->getMessage(), 'Cannot instantiate abstract class ') !== 0) {
                throw $error;
            }

            throw new RuntimeException(sprintf('Register a concrete authentication service instead of the abstract class %s.', $requestedName), 0, $error);
        }
    }

    /**
     * Accept a whole number of seconds as an integer or a digit string, such as a value read from the environment.
     * Reject anything else instead of coercing it, since a mistyped duration must not quietly become zero.
     *
     * @param mixed $value
     */
    private static function seconds($value, string $setting, int $minimum): int
    {
        if (is_string($value) && ctype_digit($value)) {
            $value = (int) $value;
        }

        if (!is_int($value) || $value < $minimum) {
            throw new InvalidArgumentException(sprintf(
                'circlical.user.auth.%s must be a whole number of seconds, at least %d.',
                $setting,
                $minimum
            ));
        }

        return $value;
    }
}
