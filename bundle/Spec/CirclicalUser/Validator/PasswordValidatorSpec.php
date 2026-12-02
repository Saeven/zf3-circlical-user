<?php

namespace Spec\CirclicalUser\Validator;

use CirclicalUser\Provider\PasswordCheckerInterface;
use CirclicalUser\Validator\PasswordValidator;
use Laminas\Validator\AbstractValidator;
use PhpSpec\ObjectBehavior;

class PasswordValidatorSpec extends ObjectBehavior
{
    function let(PasswordCheckerInterface $checker)
    {
        $this->beConstructedWith($checker, null);
    }

    function it_is_initializable()
    {
        $this->shouldHaveType(PasswordValidator::class);
        $this->shouldHaveType(AbstractValidator::class);
    }

    function it_accepts_strong_passwords(PasswordCheckerInterface $checker)
    {
        $checker->isStrongPassword('c0rrect-h0rse-battery', [])->willReturn(true);
        $this->isValid('c0rrect-h0rse-battery')->shouldBe(true);
        $this->getMessages()->shouldBe([]);
    }

    function it_rejects_weak_passwords_with_a_message(PasswordCheckerInterface $checker)
    {
        $checker->isStrongPassword('password', [])->willReturn(false);
        $this->isValid('password')->shouldBe(false);
        $this->getMessages()->shouldHaveKey(PasswordValidator::WEAK_PASSWORD);
    }

    function it_ignores_context_when_no_user_data_fields_are_configured(PasswordCheckerInterface $checker)
    {
        $checker->isStrongPassword('secret', [])->shouldBeCalled()->willReturn(true);
        $this->isValid('secret', ['email' => 'alex@example.com'])->shouldBe(true);
    }

    function it_feeds_configured_string_context_fields_to_the_checker(PasswordCheckerInterface $checker)
    {
        $this->beConstructedWith($checker, ['user_data' => ['email', 'first_name', 'age', 'missing']]);
        $checker->isStrongPassword('alexandre1', ['alex@example.com', 'Alexandre'])->shouldBeCalled()->willReturn(false);

        $this->isValid('alexandre1', [
            'email' => 'alex@example.com',
            'first_name' => 'Alexandre',
            'age' => 40,
        ])->shouldBe(false);
    }

    function it_skips_user_data_when_no_context_is_given(PasswordCheckerInterface $checker)
    {
        $this->beConstructedWith($checker, ['user_data' => ['email']]);
        $checker->isStrongPassword('secret', [])->shouldBeCalled()->willReturn(true);
        $this->isValid('secret')->shouldBe(true);
    }
}
