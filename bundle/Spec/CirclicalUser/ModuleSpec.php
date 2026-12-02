<?php

namespace Spec\CirclicalUser;

use CirclicalUser\Listener\AccessListener;
use CirclicalUser\Module;
use PhpSpec\ObjectBehavior;
use Laminas\EventManager\EventInterface;
use Laminas\EventManager\EventManager;
use Laminas\Mvc\Application;
use Laminas\Mvc\MvcEvent;
use Laminas\ServiceManager\ServiceLocatorInterface;

class ModuleSpec extends ObjectBehavior
{
    function it_is_initializable()
    {
        $this->shouldHaveType('CirclicalUser\Module');
    }

    public function it_gets_its_config()
    {
        $this->getConfig()->shouldBeArray();
    }

    public function it_has_a_bootstrap_method(
        MvcEvent $event,
        Application $application,
        ServiceLocatorInterface $serviceLocator,
        AccessListener $listener,
        EventManager $eventManager
    ) {
        Module::overrideIsConsole(false);
        $application->getEventManager()->willReturn($eventManager);
        $serviceLocator->get(AccessListener::class)->willReturn($listener);
        $application->getServiceManager()->willReturn($serviceLocator);

        $event->getApplication()->willReturn($application);
        $listener->attach($eventManager)->shouldBeCalled();

        $this->onBootstrap($event);
    }

    public function it_aborts_bootstrap_on_console(
        MvcEvent $event,
        Application $application,
        ServiceLocatorInterface $serviceLocator,
        AccessListener $listener,
        EventManager $eventManager
    ) {
        Module::overrideIsConsole(true);
        $application->getEventManager()->willReturn($eventManager);
        $serviceLocator->get(AccessListener::class)->willReturn($listener);
        $application->getServiceManager()->willReturn($serviceLocator);
        $event->getApplication()->willReturn($application);

        $listener->attach($eventManager)->shouldNotBeCalled();

        $this->onBootstrap($event);
    }

    public function it_detects_the_console_from_the_sapi_when_not_overridden()
    {
        Module::overrideIsConsole(null);
        $this->isConsole()->shouldBe(PHP_SAPI === 'cli');
        Module::overrideIsConsole(null);
    }

    public function it_ignores_bootstrap_events_that_are_not_mvc_events(EventInterface $event)
    {
        Module::overrideIsConsole(false);
        $event->getTarget()->shouldNotBeCalled();
        $this->onBootstrap($event);
        Module::overrideIsConsole(null);
    }
}
