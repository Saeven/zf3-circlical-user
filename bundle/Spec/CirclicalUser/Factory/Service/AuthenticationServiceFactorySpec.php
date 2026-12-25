<?php

declare(strict_types=1);

namespace Spec\CirclicalUser\Factory\Service;

use CirclicalUser\Entity\Authentication;
use CirclicalUser\Mapper\AuthenticationMapper;
use CirclicalUser\Mapper\RoleMapper;
use CirclicalUser\Mapper\UserMapper;
use CirclicalUser\Mapper\UserResetTokenMapper;
use CirclicalUser\Provider\AuthenticationRecordInterface;
use CirclicalUser\Provider\PasswordCheckerInterface;
use CirclicalUser\Provider\UserInterface;
use CirclicalUser\Service\AuthenticationService;
use CirclicalUser\Service\PasswordChecker\Zxcvbn;
use PhpSpec\ObjectBehavior;
use Laminas\ServiceManager\ServiceManager;

class AuthenticationServiceFactorySpec extends ObjectBehavior
{
    public function let(ServiceManager $serviceManager, PasswordCheckerInterface $interface)
    {
        $serviceManager->get(PasswordCheckerInterface::class)->willReturn($interface);
    }

    public function it_is_initializable()
    {
        $this->shouldHaveType('CirclicalUser\Factory\Service\AuthenticationServiceFactory');
    }

    public function it_creates_its_service(ServiceManager $serviceManager, AuthenticationMapper $authenticationMapper, UserMapper $userMapper)
    {
        $config = [
            'circlical' => [
                'user' => [
                    'providers' => [
                        'role' => RoleMapper::class,
                    ],
                    'auth' => [
                        'crypto_key' => 'sfZGFm1rCc7TgPr9aly3WOtAfbEOb/VafB8L3velkd0=',
                        'transient' => false,
                    ],
                    'guards' => [
                        'Foo' => [
                            // controller-level-permissions
                            'controllers' => [
                                'Foo\Controller\ThisController' => [
                                    'default' => ['user'],
                                    'actions' => [
                                        'index' => ['user'],
                                        'userList' => ['admin'],
                                    ],
                                ],
                                'Foo\Controller\AdminController' => [
                                    'default' => ['admin'],
                                    'actions' => [
                                        'oddity' => ['user'],
                                        'superodd' => [],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
        $serviceManager->get('config')->willReturn($config);
        $serviceManager->get(AuthenticationMapper::class)->willReturn($authenticationMapper);
        $serviceManager->get(UserMapper::class)->willReturn($userMapper);

        $this->__invoke($serviceManager, AuthenticationService::class)->shouldBeAnInstanceOf(AuthenticationService::class);
    }

    /** Invalid configuration cannot disable the absolute session deadline. */
    public function it_rejects_a_non_positive_maximum_session_age(
        ServiceManager $serviceManager,
        AuthenticationMapper $authenticationMapper,
        UserMapper $userMapper
    ): void {
        $config = $this->minimalConfig();
        $config['circlical']['user']['auth']['max_session_age'] = 0;
        $serviceManager->get('config')->willReturn($config);
        $serviceManager->get(AuthenticationMapper::class)->willReturn($authenticationMapper);
        $serviceManager->get(UserMapper::class)->willReturn($userMapper);
        $this->shouldThrow(\InvalidArgumentException::class)->during('__invoke', [$serviceManager, AuthenticationService::class]);
    }

    /** A mistyped duration fails loudly; digit strings from environment-driven config are accepted. */
    public function it_validates_both_session_durations_consistently(
        ServiceManager $serviceManager,
        AuthenticationMapper $authenticationMapper,
        UserMapper $userMapper
    ): void {
        $serviceManager->get(AuthenticationMapper::class)->willReturn($authenticationMapper);
        $serviceManager->get(UserMapper::class)->willReturn($userMapper);

        foreach (['cookie_duration', 'max_session_age'] as $setting) {
            foreach (['invalid', '30m', '', '-1', -1, 1.5, true, []] as $invalid) {
                $config = $this->minimalConfig();
                $config['circlical']['user']['auth'][$setting] = $invalid;
                $serviceManager->get('config')->willReturn($config);
                $this->shouldThrow(\InvalidArgumentException::class)->during('__invoke', [$serviceManager, AuthenticationService::class]);
            }
        }

        $config = $this->minimalConfig();
        $config['circlical']['user']['auth'] += ['cookie_duration' => '3600', 'max_session_age' => '86400'];
        $serviceManager->get('config')->willReturn($config);
        $this->__invoke($serviceManager, AuthenticationService::class)->getMaxSessionAge()->shouldBe(86400);
    }

    /** Older applications may still register this factory directly under a service key. */
    public function it_deprecates_legacy_keys_and_builds_the_base_service(
        ServiceManager $serviceManager,
        AuthenticationMapper $authenticationMapper,
        UserMapper $userMapper
    ): void {
        $serviceManager->get('config')->willReturn($this->minimalConfig());
        $serviceManager->get(AuthenticationMapper::class)->willReturn($authenticationMapper);
        $serviceManager->get(UserMapper::class)->willReturn($userMapper);

        $notices = [];
        set_error_handler(static function (int $level, string $message) use (&$notices): bool {
            $notices[] = $message;
            return true;
        }, E_USER_DEPRECATED);
        try {
            $this->__invoke($serviceManager, 'auth')->shouldHaveType(AuthenticationService::class);
        } finally {
            restore_error_handler();
        }

        if (count($notices) !== 1 || strpos($notices[0], '"auth"') === false) {
            throw new \RuntimeException('Expected one deprecation identifying the legacy service key.');
        }
    }

    /** On 0.3.x, interface names and other namespaced keys keep resolving to the base service. */
    public function it_deprecates_namespaced_keys_and_builds_the_base_service(
        ServiceManager $serviceManager,
        AuthenticationMapper $authenticationMapper,
        UserMapper $userMapper
    ): void {
        $serviceManager->get('config')->willReturn($this->minimalConfig());
        $serviceManager->get(AuthenticationMapper::class)->willReturn($authenticationMapper);
        $serviceManager->get(UserMapper::class)->willReturn($userMapper);

        $notices = 0;
        set_error_handler(static function () use (&$notices): bool {
            $notices++;
            return true;
        }, E_USER_DEPRECATED);
        try {
            $this->__invoke($serviceManager, 'Example\\MissingLoginService')->shouldHaveType(AuthenticationService::class);
            $this->__invoke($serviceManager, \Countable::class)->shouldHaveType(AuthenticationService::class);
        } finally {
            restore_error_handler();
        }

        if ($notices !== 2) {
            throw new \RuntimeException('Expected one deprecation per legacy service key.');
        }
    }

    /** Without max_session_age, a longer idle window is never cut short by the default absolute limit. */
    public function it_defaults_the_maximum_session_age_to_at_least_the_cookie_duration(
        ServiceManager $serviceManager,
        AuthenticationMapper $authenticationMapper,
        UserMapper $userMapper
    ): void {
        $serviceManager->get(AuthenticationMapper::class)->willReturn($authenticationMapper);
        $serviceManager->get(UserMapper::class)->willReturn($userMapper);
        $cases = [
            [[], AuthenticationService::DEFAULT_MAX_SESSION_AGE],
            [['cookie_duration' => 31536000], 31536000],
            [['cookie_duration' => 3600], AuthenticationService::DEFAULT_MAX_SESSION_AGE],
            [['cookie_duration' => 31536000, 'max_session_age' => 86400], 86400],
        ];
        foreach ($cases as [$auth, $expected]) {
            $config = $this->minimalConfig();
            $config['circlical']['user']['auth'] += $auth;
            $serviceManager->get('config')->willReturn($config);
            $this->__invoke($serviceManager, AuthenticationService::class)->getMaxSessionAge()->shouldBe($expected);
        }
    }

    /** Report an abstract service as an actionable container configuration error. */
    public function it_rejects_an_abstract_authentication_service(
        ServiceManager $serviceManager,
        AuthenticationMapper $authenticationMapper,
        UserMapper $userMapper
    ): void {
        $serviceManager->get('config')->willReturn($this->minimalConfig());
        $serviceManager->get(AuthenticationMapper::class)->willReturn($authenticationMapper);
        $serviceManager->get(UserMapper::class)->willReturn($userMapper);
        $this->shouldThrow(\RuntimeException::class)->during('__invoke', [$serviceManager, AbstractAuthenticationService::class]);
    }

    /** A subclass can separate the password check from the session grant. */
    public function it_defers_the_session_until_a_subclass_finishes_authentication(
        ServiceManager $serviceManager,
        AuthenticationMapper $authenticationMapper,
        UserMapper $userMapper,
        UserInterface $user
    ): void {
        $serviceManager->get('config')->willReturn($this->minimalConfig());
        $serviceManager->get(AuthenticationMapper::class)->willReturn($authenticationMapper);
        $serviceManager->get(UserMapper::class)->willReturn($userMapper);

        $user->getId()->willReturn(42);
        $originalKey = base64_encode(random_bytes(32));
        $oldHash = password_hash('password', PASSWORD_BCRYPT, ['cost' => 4]);
        $record = new Authentication($user->getWrappedObject(), 'admin', $oldHash, $originalKey);
        $authenticationMapper->findByUsername('admin')->willReturn($record);
        $authenticationMapper->update($record)->shouldBeCalled();

        $service = $this->__invoke($serviceManager, DeferredAuthenticationService::class);
        $service->shouldBeAnInstanceOf(DeferredAuthenticationService::class);
        $service->shouldThrow(\LogicException::class)->during('authenticate', ['admin', 'password']);
        $pending = $service->checkPassword('admin', 'password');
        $pending->getHash()->shouldNotBe($oldHash);
        $pending->getSessionKey()->shouldBe($originalKey);
        $service->getIdentity()->shouldReturn(null);

        $service->finishLogin($pending)->shouldBe($user);
        $pending->getSessionKey()->shouldNotBe($originalKey);
        $service->getIdentity()->shouldBe($user);
    }

    public function it_supports_password_checker_array_configs(ServiceManager $serviceManager, AuthenticationMapper $authenticationMapper, UserMapper $userMapper)
    {
        $config = [
            'circlical' => [
                'user' => [
                    'providers' => [
                        'role' => RoleMapper::class,
                    ],
                    'auth' => [
                        'crypto_key' => 'sfZGFm1rCc7TgPr9aly3WOtAfbEOb/VafB8L3velkd0=',
                        'transient' => false,
                    ],

                    'password_strength_checker' => [
                        'implementation' => \CirclicalUser\Service\PasswordChecker\Zxcvbn::class,
                        'config' => [
                            'required_strength' => 3,
                        ],
                    ],

                    'guards' => [
                        'Foo' => [
                            // controller-level-permissions
                            'controllers' => [
                                'Foo\Controller\ThisController' => [
                                    'default' => ['user'],
                                    'actions' => [
                                        'index' => ['user'],
                                        'userList' => ['admin'],
                                    ],
                                ],
                                'Foo\Controller\AdminController' => [
                                    'default' => ['admin'],
                                    'actions' => [
                                        'oddity' => ['user'],
                                        'superodd' => [],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
        $serviceManager->get('config')->willReturn($config);
        $serviceManager->get(AuthenticationMapper::class)->willReturn($authenticationMapper);
        $serviceManager->get(UserMapper::class)->willReturn($userMapper);

        $service = $this->__invoke($serviceManager, AuthenticationService::class);
        $service->shouldBeAnInstanceOf(AuthenticationService::class);
    }

    public function it_wires_the_reset_token_provider_when_reset_tokens_are_enabled(
        ServiceManager $serviceManager,
        AuthenticationMapper $authenticationMapper,
        UserMapper $userMapper,
        UserResetTokenMapper $resetTokenMapper
    ) {
        $config = $this->minimalConfig();
        $config['circlical']['user']['auth']['password_reset_tokens'] = ['enabled' => true];
        $serviceManager->get('config')->willReturn($config);
        $serviceManager->get(AuthenticationMapper::class)->willReturn($authenticationMapper);
        $serviceManager->get(UserMapper::class)->willReturn($userMapper);
        $serviceManager->get(UserResetTokenMapper::class)->shouldBeCalled()->willReturn($resetTokenMapper);

        $this->__invoke($serviceManager, AuthenticationService::class)->shouldBeAnInstanceOf(AuthenticationService::class);
    }

    public function it_does_not_wire_the_reset_token_provider_when_reset_tokens_are_disabled(
        ServiceManager $serviceManager,
        AuthenticationMapper $authenticationMapper,
        UserMapper $userMapper
    ) {
        $config = $this->minimalConfig();
        $config['circlical']['user']['auth']['password_reset_tokens'] = ['enabled' => false];
        $serviceManager->get('config')->willReturn($config);
        $serviceManager->get(AuthenticationMapper::class)->willReturn($authenticationMapper);
        $serviceManager->get(UserMapper::class)->willReturn($userMapper);
        $serviceManager->get(UserResetTokenMapper::class)->shouldNotBeCalled();

        $this->__invoke($serviceManager, AuthenticationService::class)->shouldBeAnInstanceOf(AuthenticationService::class);
    }

    public function it_reads_reset_token_validation_settings_from_the_documented_path(
        ServiceManager $serviceManager,
        AuthenticationMapper $authenticationMapper,
        UserMapper $userMapper
    ) {
        $config = $this->minimalConfig();
        $config['circlical']['user']['auth']['password_reset_tokens'] = [
            'enabled' => false,
            'validate_fingerprint' => false,
            'validate_ip' => true,
        ];
        $serviceManager->get('config')->willReturn($config);
        $serviceManager->get(AuthenticationMapper::class)->willReturn($authenticationMapper);
        $serviceManager->get(UserMapper::class)->willReturn($userMapper);

        $service = $this->__invoke($serviceManager, AuthenticationService::class)->getWrappedObject();
        foreach (['validateIp' => true, 'validateFingerprint' => false] as $property => $expected) {
            $reflection = new \ReflectionProperty(AuthenticationService::class, $property);
            $reflection->setAccessible(true);
            if ($reflection->getValue($service) !== $expected) {
                throw new \RuntimeException("$property was not read from auth.password_reset_tokens");
            }
        }
    }

    public function it_accepts_a_literal_secure_cookie_flag(ServiceManager $serviceManager, AuthenticationMapper $authenticationMapper, UserMapper $userMapper)
    {
        $config = $this->minimalConfig();
        $config['circlical']['user']['auth']['secure_cookies'] = true;
        $serviceManager->get('config')->willReturn($config);
        $serviceManager->get(AuthenticationMapper::class)->willReturn($authenticationMapper);
        $serviceManager->get(UserMapper::class)->willReturn($userMapper);
        $serviceManager->get(UserResetTokenMapper::class)->shouldNotBeCalled();

        $this->__invoke($serviceManager, AuthenticationService::class)->shouldBeAnInstanceOf(AuthenticationService::class);
    }

    public function it_resolves_secure_cookies_through_a_callback(ServiceManager $serviceManager, AuthenticationMapper $authenticationMapper, UserMapper $userMapper)
    {
        $invoked = false;
        $config = $this->minimalConfig();
        $config['circlical']['user']['auth']['secure_cookies'] = function () use (&$invoked) {
            $invoked = true;

            return true;
        };
        $serviceManager->get('config')->willReturn($config);
        $serviceManager->get(AuthenticationMapper::class)->willReturn($authenticationMapper);
        $serviceManager->get(UserMapper::class)->willReturn($userMapper);

        $this->__invoke($serviceManager, AuthenticationService::class)->shouldBeAnInstanceOf(AuthenticationService::class);
        if (!$invoked) {
            throw new \RuntimeException('The secure_cookies callback was not invoked');
        }
    }

    public function it_rejects_secure_cookie_callbacks_that_do_not_return_booleans(ServiceManager $serviceManager)
    {
        $config = $this->minimalConfig();
        $config['circlical']['user']['auth']['secure_cookies'] = function () {
            return 'yes';
        };
        $serviceManager->get('config')->willReturn($config);

        $this->shouldThrow(\RuntimeException::class)->during('__invoke', [$serviceManager, AuthenticationService::class]);
    }

    private function minimalConfig(): array
    {
        return [
            'circlical' => [
                'user' => [
                    'providers' => [],
                    'auth' => [
                        'crypto_key' => 'sfZGFm1rCc7TgPr9aly3WOtAfbEOb/VafB8L3velkd0=',
                        'transient' => false,
                    ],
                ],
            ],
        ];
    }
}

abstract class AbstractAuthenticationService extends AuthenticationService
{
}

/** Exposes the protected extension points only to this specification. */
final class DeferredAuthenticationService extends AuthenticationService
{
    /** This application always requires a second factor, including calls through the controller plugin. */
    public function authenticate(string $username, string $password): UserInterface
    {
        throw new \LogicException('Use the multi-step sign-in flow.');
    }

    /** Verify the password before the application requests its second factor. */
    public function checkPassword(string $username, string $password): AuthenticationRecordInterface
    {
        return $this->verifyCredentials($username, $password);
    }

    /** Simulate a second factor accepted by the application. */
    public function finishLogin(AuthenticationRecordInterface $record): UserInterface
    {
        return $this->establishSession($record);
    }
}
