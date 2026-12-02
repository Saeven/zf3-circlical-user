<?php

namespace Spec\CirclicalUser\Factory\Validator;

use CirclicalUser\Factory\Validator\PasswordValidatorFactory;
use CirclicalUser\Provider\PasswordCheckerInterface;
use CirclicalUser\Validator\PasswordValidator;
use Laminas\ServiceManager\ServiceManager;
use PhpSpec\ObjectBehavior;

class PasswordValidatorFactorySpec extends ObjectBehavior
{
    function it_is_initializable()
    {
        $this->shouldHaveType(PasswordValidatorFactory::class);
    }

    function it_creates_a_validator_backed_by_the_configured_checker(ServiceManager $serviceManager, PasswordCheckerInterface $checker)
    {
        $serviceManager->get(PasswordCheckerInterface::class)->shouldBeCalled()->willReturn($checker);
        $checker->isStrongPassword('hunter2', [])->willReturn(false);

        $validator = $this->__invoke($serviceManager, PasswordValidator::class, ['user_data' => ['email']]);
        $validator->shouldBeAnInstanceOf(PasswordValidator::class);
        $validator->isValid('hunter2')->shouldBe(false);
    }
}
