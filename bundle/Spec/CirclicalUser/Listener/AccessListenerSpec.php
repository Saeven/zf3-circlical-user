<?php

namespace Spec\CirclicalUser\Listener;

use CirclicalUser\Listener\AccessListener;
use CirclicalUser\Provider\DenyStrategyInterface;
use CirclicalUser\Service\AccessService;
use PhpSpec\ObjectBehavior;
use Prophecy\Argument;
use Laminas\EventManager\EventManagerInterface;
use Laminas\Http\Response;
use Laminas\Mvc\Application;
use Laminas\Mvc\MvcEvent;
use Laminas\Router\RouteMatch;
use Laminas\View\Model\JsonModel;
use Laminas\View\Model\ViewModel;

class AccessListenerSpec extends ObjectBehavior
{
    private const CONTROLLER_INDEX = '\Namespace\Controller\IndexController';
    private const CONTROLLER_ADMIN = '\Namespace\Controller\AdminController';

    private const CONTROLLER_MIDDLEWARE_1 = '\Namespace\Controller\MiddlewareInterface1';
    private const CONTROLLER_MIDDLEWARE_2 = '\Namespace\Controller\MiddlewareInterface2';

    function it_is_initializable()
    {
        $this->shouldHaveType(AccessListener::class);
    }

    function let(AccessService $accessService)
    {
        $accessService->canAccessAction(self::CONTROLLER_INDEX, 'index')->willReturn(true);
        $accessService->canAccessAction(self::CONTROLLER_ADMIN, 'index')->willReturn(false);

        $this->beConstructedWith($accessService);
    }

    public function it_can_attach_to_an_event_manager(EventManagerInterface $events)
    {
        $this->attach($events);
    }

    public function it_can_detach_from_an_event_manager(EventManagerInterface $events)
    {
        $callable = function () {
        };

        $events->attach(Argument::any(), Argument::any())->willReturn($callable);
        $this->attach($events);

        $events->detach(Argument::any())->willReturn(null);
        $this->detach($events);
    }

    public function it_can_permit_access_based_on_controller(MvcEvent $event, RouteMatch $match, $accessService)
    {
        $accessService->requiresAuthentication(self::CONTROLLER_INDEX, 'index')->willReturn(true);
        $accessService->hasUser()->willReturn(true);
        $match->getParam('controller')->willReturn(self::CONTROLLER_INDEX);
        $match->getParam('action')->willReturn('index');
        $match->getParam('middleware')->willReturn(null);
        $event->getRouteMatch()->willReturn($match);
        $this->verifyAccess($event);
    }

    public function it_can_deny_access_based_on_controller(MvcEvent $event, RouteMatch $match, EventManagerInterface $eventManager, Application $application, $accessService)
    {

        $accessService->requiresAuthentication(self::CONTROLLER_ADMIN, 'index')->willReturn(true);
        $accessService->hasUser()->willReturn(true);

        $application->getEventManager()->willReturn($eventManager);

        $event->getTarget()->willReturn($application);
        $match->getParam('controller')->willReturn(self::CONTROLLER_ADMIN);
        $match->getParam('action')->willReturn('index');
        $match->getParam('middleware')->willReturn(null);
        $match->getMatchedRouteName()->willReturn('admin');
        $event->getRouteMatch()->willReturn($match);
        $accessService->getRoles()->willReturn([]);

        $eventManager->triggerEvent($event)->shouldBeCalled();
        $event->setError(AccessService::ACCESS_DENIED)->shouldBeCalled();
        $event->setParam('route', 'admin')->shouldBeCalled();
        $event->setParam('controller', self::CONTROLLER_ADMIN)->shouldBeCalled();
        $event->setParam('action', 'index')->shouldBeCalled();
        $event->setParam('roles', 'none')->shouldBeCalled();
        $event->setName(MvcEvent::EVENT_DISPATCH_ERROR)->shouldBeCalled();


        $this->verifyAccess($event);
    }

    public function it_can_deny_access_based_on_controller_and_set_roles(MvcEvent $event, RouteMatch $match, EventManagerInterface $eventManager, Application $application, $accessService)
    {
        $accessService->requiresAuthentication(self::CONTROLLER_ADMIN, 'index')->willReturn(true);
        $accessService->hasUser()->willReturn(true);

        $application->getEventManager()->willReturn($eventManager);

        $event->getTarget()->willReturn($application);
        $match->getParam('controller')->willReturn(self::CONTROLLER_ADMIN);
        $match->getParam('action')->willReturn('index');
        $match->getParam('middleware')->willReturn(null);
        $match->getMatchedRouteName()->willReturn('admin');
        $event->getRouteMatch()->willReturn($match);
        $accessService->getRoles()->willReturn(['user']);

        $eventManager->triggerEvent($event)->shouldBeCalled();
        $event->setError(AccessService::ACCESS_DENIED)->shouldBeCalled();
        $event->setParam('route', 'admin')->shouldBeCalled();
        $event->setParam('controller', self::CONTROLLER_ADMIN)->shouldBeCalled();
        $event->setParam('action', 'index')->shouldBeCalled();
        $event->setParam('roles', 'user')->shouldBeCalled();
        $event->setName(MvcEvent::EVENT_DISPATCH_ERROR)->shouldBeCalled();


        $this->verifyAccess($event);
    }


    public function it_dispatches_errors_properly(MvcEvent $event, Response $mvcResponse)
    {
        $event->getParams()->willReturn(['a' => 1]);
        $event->getResponse()->willReturn($mvcResponse);
        $event->getError()->willReturn(AccessService::ACCESS_DENIED);

        $event->setResponse(Argument::type(Response::class))->shouldBeCalled();
        $event->setViewModel(Argument::type(ViewModel::class))->shouldBeCalled();


        $this->onDispatchError($event);

    }

    public function it_dispatches_ajax_errors_properly(MvcEvent $event, Response $mvcResponse)
    {
        $_SERVER['HTTP_X_REQUESTED_WITH'] = 'xmlhttprequest';

        $event->getParams()->willReturn(['a' => 1]);
        $event->getResponse()->willReturn($mvcResponse);
        $event->getError()->willReturn(AccessService::ACCESS_DENIED);

        $event->setResponse(Argument::type(Response::class))->shouldBeCalled();
        $event->setViewModel(Argument::type(JsonModel::class))->shouldBeCalled();


        $this->onDispatchError($event);
    }

    public function it_ignores_errors_it_does_not_handle(MvcEvent $event)
    {
        $event->getError()->willReturn(MvcEvent::EVENT_RENDER_ERROR);
        $event->setResponse(Argument::any())->shouldNotBeCalled();
        $this->onDispatchError($event);
    }

    /**
     * Valid route but with no login with no login
     */
    public function it_dispatches_unauthorized(MvcEvent $event, RouteMatch $match, EventManagerInterface $eventManager, Application $application, $accessService)
    {
        $application->getEventManager()->willReturn($eventManager);
        $accessService->requiresAuthentication(self::CONTROLLER_ADMIN, 'index')->willReturn(true);
        $accessService->hasUser()->willReturn(false);

        $event->getTarget()->willReturn($application);
        $match->getParam('controller')->willReturn(self::CONTROLLER_ADMIN);
        $match->getParam('action')->willReturn('index');
        $match->getParam('middleware')->willReturn(null);
        $match->getMatchedRouteName()->willReturn('admin');
        $event->getRouteMatch()->willReturn($match);
        $accessService->getRoles()->willReturn([]);

        $eventManager->triggerEvent($event)->shouldBeCalled();
        $event->setError(AccessService::ACCESS_UNAUTHORIZED)->shouldBeCalled();
        $event->setParam('route', 'admin')->shouldBeCalled();
        $event->setParam('controller', self::CONTROLLER_ADMIN)->shouldBeCalled();
        $event->setParam('action', 'index')->shouldBeCalled();
        $event->setParam('roles', 'none')->shouldBeCalled();
        $event->setName(MvcEvent::EVENT_DISPATCH_ERROR)->shouldBeCalled();


        $this->verifyAccess($event);
    }

    /**
     * zend-mvc recently added middleware support to routing; controllers and actions are not passed in, so we
     * have to examine the middleware param on the routematch to see if we should grant access
     *
     * @param \PhpSpec\Wrapper\Collaborator|MvcEvent              $event
     * @param \PhpSpec\Wrapper\Collaborator|RouteMatch            $match
     * @param \PhpSpec\Wrapper\Collaborator|EventManagerInterface $eventManager
     * @param \PhpSpec\Wrapper\Collaborator|Application           $application
     * @param \PhpSpec\Wrapper\Collaborator                       $accessService
     */
    public function it_denies_unauthorized_mvc_middleware_string_requests(MvcEvent $event, RouteMatch $match, EventManagerInterface $eventManager, Application $application, $accessService)
    {
        $application->getEventManager()->willReturn($eventManager);
        $accessService->canAccessController(self::CONTROLLER_MIDDLEWARE_1)->willReturn(false);
        $accessService->hasUser()->willReturn(false);

        $event->getTarget()->willReturn($application);
        $match->getParam('controller')->willReturn(null);
        $match->getParam('action')->willReturn(null);
        $match->getParam('middleware')->willReturn(self::CONTROLLER_MIDDLEWARE_1);
        $match->getMatchedRouteName()->willReturn('middleware-test');
        $event->getRouteMatch()->willReturn($match);
        $accessService->getRoles()->willReturn([]);

        $eventManager->triggerEvent($event)->shouldBeCalled();
        $event->setError(AccessService::ACCESS_UNAUTHORIZED)->shouldBeCalled();
        $event->setParam('route', 'middleware-test')->shouldBeCalled();
        $event->setParam('controller', self::CONTROLLER_MIDDLEWARE_1)->shouldBeCalled();
        $event->setParam('action', 'none')->shouldBeCalled();
        $event->setParam('roles', 'none')->shouldBeCalled();
        $event->setName(MvcEvent::EVENT_DISPATCH_ERROR)->shouldBeCalled();

        $this->verifyAccess($event);
    }

    /**
     * As of zend-mvc 3.1.0, middleware definitions can also be defined as arrays.  Similar to the previous test, but with
     * an array structure as middleware route definition.
     *
     * @param \PhpSpec\Wrapper\Collaborator|MvcEvent              $event
     * @param \PhpSpec\Wrapper\Collaborator|RouteMatch            $match
     * @param \PhpSpec\Wrapper\Collaborator|EventManagerInterface $eventManager
     * @param \PhpSpec\Wrapper\Collaborator|Application           $application
     * @param \PhpSpec\Wrapper\Collaborator                       $accessService
     */
    public function it_denies_unauthorized_mvc_middleware_array_requests(MvcEvent $event, RouteMatch $match, EventManagerInterface $eventManager, Application $application, $accessService)
    {
        $application->getEventManager()->willReturn($eventManager);
        $accessService->canAccessController(self::CONTROLLER_MIDDLEWARE_1)->willReturn(true);
        $accessService->canAccessController(self::CONTROLLER_MIDDLEWARE_2)->willReturn(false);
        $accessService->hasUser()->willReturn(false);

        $event->getTarget()->willReturn($application);
        $match->getParam('controller')->willReturn(null);
        $match->getParam('action')->willReturn(null);
        $match->getParam('middleware')->willReturn([self::CONTROLLER_MIDDLEWARE_1, self::CONTROLLER_MIDDLEWARE_2]);
        $match->getMatchedRouteName()->willReturn('middleware-test');
        $event->getRouteMatch()->willReturn($match);
        $accessService->getRoles()->willReturn([]);

        $eventManager->triggerEvent($event)->shouldBeCalled();
        $event->setError(AccessService::ACCESS_UNAUTHORIZED)->shouldBeCalled();
        $event->setParam('route', 'middleware-test')->shouldBeCalled();
        $event->setParam('controller', self::CONTROLLER_MIDDLEWARE_2)->shouldBeCalled();
        $event->setParam('action', 'none')->shouldBeCalled();
        $event->setParam('roles', 'none')->shouldBeCalled();
        $event->setName(MvcEvent::EVENT_DISPATCH_ERROR)->shouldBeCalled();

        $this->verifyAccess($event);
    }

    public function it_ignores_events_without_a_route_match(MvcEvent $event, $accessService)
    {
        $event->getRouteMatch()->willReturn(null);
        $accessService->requiresAuthentication(Argument::any(), Argument::any())->shouldNotBeCalled();
        $event->setError(Argument::any())->shouldNotBeCalled();
        $this->verifyAccess($event);
    }

    public function it_lets_public_actions_through_without_checking_the_user(MvcEvent $event, RouteMatch $match, $accessService)
    {
        $accessService->requiresAuthentication(self::CONTROLLER_INDEX, 'public')->willReturn(false);
        $accessService->hasUser()->shouldNotBeCalled();
        $match->getParam('controller')->willReturn(self::CONTROLLER_INDEX);
        $match->getParam('action')->willReturn('public');
        $match->getParam('middleware')->willReturn(null);
        $event->getRouteMatch()->willReturn($match);
        $event->setError(Argument::any())->shouldNotBeCalled();

        $this->verifyAccess($event);
    }

    public function it_lets_middleware_through_when_every_handler_is_accessible(MvcEvent $event, RouteMatch $match, $accessService)
    {
        $accessService->canAccessController(self::CONTROLLER_MIDDLEWARE_1)->willReturn(true);
        $accessService->canAccessController(self::CONTROLLER_MIDDLEWARE_2)->willReturn(true);
        $accessService->hasUser()->shouldNotBeCalled();
        $match->getParam('controller')->willReturn(null);
        $match->getParam('action')->willReturn(null);
        $match->getParam('middleware')->willReturn([self::CONTROLLER_MIDDLEWARE_1, self::CONTROLLER_MIDDLEWARE_2]);
        $event->getRouteMatch()->willReturn($match);
        $event->setError(Argument::any())->shouldNotBeCalled();

        $this->verifyAccess($event);
    }

    public function it_requires_a_controller_action_pair_or_middleware(MvcEvent $event, RouteMatch $match)
    {
        $match->getParam('controller')->willReturn(self::CONTROLLER_INDEX);
        $match->getParam('action')->willReturn(null);
        $match->getParam('middleware')->willReturn(null);
        $event->getRouteMatch()->willReturn($match);

        $this->shouldThrow(\LogicException::class)->during('verifyAccess', [$event]);
    }

    public function it_defers_to_a_deny_strategy_that_handles_the_denial(MvcEvent $event, RouteMatch $match, DenyStrategyInterface $denyStrategy, $accessService)
    {
        $this->beConstructedWith($accessService, $denyStrategy);
        $accessService->requiresAuthentication(self::CONTROLLER_ADMIN, 'index')->willReturn(true);
        $accessService->hasUser()->willReturn(false);
        $match->getParam('controller')->willReturn(self::CONTROLLER_ADMIN);
        $match->getParam('action')->willReturn('index');
        $match->getParam('middleware')->willReturn(null);
        $event->getRouteMatch()->willReturn($match);

        $denyStrategy->handle($event, AccessService::ACCESS_UNAUTHORIZED)->shouldBeCalled()->willReturn(true);
        $event->setError(Argument::any())->shouldNotBeCalled();
        $event->setName(Argument::any())->shouldNotBeCalled();

        $this->verifyAccess($event);
    }

    public function it_flags_the_error_without_triggering_when_the_target_is_not_an_application(
        MvcEvent $event,
        RouteMatch $match,
        DenyStrategyInterface $denyStrategy,
        $accessService
    ) {
        $this->beConstructedWith($accessService, $denyStrategy);
        $accessService->requiresAuthentication(self::CONTROLLER_ADMIN, 'index')->willReturn(true);
        $accessService->hasUser()->willReturn(true);
        $accessService->getRoles()->willReturn(['user', 'editor']);
        $match->getParam('controller')->willReturn(self::CONTROLLER_ADMIN);
        $match->getParam('action')->willReturn('index');
        $match->getParam('middleware')->willReturn(null);
        $match->getMatchedRouteName()->willReturn('admin');
        $event->getRouteMatch()->willReturn($match);
        $event->getTarget()->willReturn(null);

        $denyStrategy->handle($event, AccessService::ACCESS_DENIED)->shouldBeCalled()->willReturn(false);
        $event->setError(AccessService::ACCESS_DENIED)->shouldBeCalled();
        $event->setParam('route', 'admin')->shouldBeCalled();
        $event->setParam('controller', self::CONTROLLER_ADMIN)->shouldBeCalled();
        $event->setParam('action', 'index')->shouldBeCalled();
        $event->setParam('roles', 'user,editor')->shouldBeCalled();
        $event->setName(MvcEvent::EVENT_DISPATCH_ERROR)->shouldBeCalled();

        $this->verifyAccess($event);
    }

    public function it_answers_unauthorized_errors_with_a_401(MvcEvent $event, Response $mvcResponse)
    {
        unset($_SERVER['HTTP_X_REQUESTED_WITH']);
        $event->getParams()->willReturn([]);
        $event->getResponse()->willReturn($mvcResponse);
        $event->getError()->willReturn(AccessService::ACCESS_UNAUTHORIZED);

        $mvcResponse->setStatusCode(401)->shouldBeCalled();
        $event->setResponse($mvcResponse)->shouldBeCalled();
        $event->setViewModel(Argument::that(function ($model) {
            return $model instanceof ViewModel && $model->getTemplate() === 'user/401';
        }))->shouldBeCalled();

        $this->onDispatchError($event);
    }
}
