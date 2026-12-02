<?php

namespace Spec\CirclicalUser\Factory\Service;

use CirclicalUser\Mapper\AuthenticationMapper;
use CirclicalUser\Mapper\RoleMapper;
use CirclicalUser\Mapper\UserMapper;
use CirclicalUser\Mapper\UserResetTokenMapper;
use CirclicalUser\Provider\PasswordCheckerInterface;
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
