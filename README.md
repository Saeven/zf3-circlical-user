# Authentication, Identity, and RBAC for the Laminas Framework

[![Codacy Badge](https://app.codacy.com/project/badge/Grade/ed8e71ca6eb04fc080c8e64af51629b9)](https://www.codacy.com/gh/Saeven/zf3-circlical-user/dashboard?utm_source=github.com&amp;utm_medium=referral&amp;utm_content=Saeven/zf3-circlical-user&amp;utm_campaign=Badge_Grade)
[![Codacy Badge](https://app.codacy.com/project/badge/Coverage/ed8e71ca6eb04fc080c8e64af51629b9)](https://www.codacy.com/gh/Saeven/zf3-circlical-user/dashboard?utm_source=github.com&utm_medium=referral&utm_content=Saeven/zf3-circlical-user&utm_campaign=Badge_Coverage)
[![Latest Stable Version](https://poser.pugx.org/saeven/zf3-circlical-user/v/stable)](https://packagist.org/packages/saeven/zf3-circlical-user)
[![Total Downloads](https://poser.pugx.org/saeven/zf3-circlical-user/downloads)](https://packagist.org/packages/saeven/zf3-circlical-user)
[![Quality Gate Status](https://sonarcloud.io/api/project_badges/measure?project=Saeven_zf3-circlical-user&metric=alert_status)](https://sonarcloud.io/dashboard?id=Saeven_zf3-circlical-user)
[![Gitter](https://badges.gitter.im/gitterHQ/gitter.svg)](https://gitter.im/Circlical/zf3-circlical-user?utm_source=badge&utm_medium=badge&utm_campaign=pr-badge)

Plug and play authentication, roles, resource, and action control for Laminas.

Quickly Installs:

- cookie based authentication (using halite and its authenticated encryption)
- role-based access control (RBAC) with guards at the controller and action level
- user-based access control to complement RBAC
- resource-based permissions, giving you 'resource' and 'verb' control at the role and user level, e.g. (all administrators can 'add' a server, only Pete can 'delete')

You can see it in action, in this [ready-to-use skeleton](https://github.com/Saeven/laminas-mvc-skeleton).

### Missive

Sure - there are other Authentication, ACL, and User modules out there. This one comes with out-of-the-box support for **Doctrine** - just plug in your user entity and go.

Authentication is persisted using cookies, meaning no session usage at all. This was done because I develop for circumstances where this is preferable, removing any need for complex or error-prone solutions for session management on an EC2 auto-scale group for example.

Lastly, authenticated encryption is handled using the well-trusted [Halite](https://github.com/paragonie/halite), and password hashing is properly done with PHP's new password functions.
[Feedback always solicited on r/php.](https://www.reddit.com/r/PHP/comments/4r84jn/need_reviews_of_cookiebased_authentication_service/). If you are a paranoid fellow like me, this library should serve well!

This library works on a deny-first basis. Everything defined by its parts below, are 'allow' grants.

## User Authentication

The module provides full identity/auth management, starting at the user-level. A design goal was to connect this to registration or login processes with little more than one-liners.

#### Login

Validate your submitted Login form, and then execute this to get your user through the door:

    $user = $this->auth()->authenticate( $emailOrUsername, $password );

Successful authentication sets cookies for subsequent identity checks. Handle
`BadPasswordException` for all invalid credentials, including unknown usernames, unknown
email addresses and accounts without a password record. Applications that previously
caught only `NoSuchUserException` on login should update their exception handling.

#### Application-managed sign-in checks

Extend `CirclicalUser\Service\AuthenticationService` and **override its public `authenticate()`
method**. The default implementation starts a session immediately after a valid password.
The controller plugin forwards `$this->auth()->authenticate($username, $password)` to that
method. Reject one-step login for every account that needs an additional factor. Calling
`parent::authenticate()` for those accounts would skip the extra check.

Register `CirclicalUser\Factory\Service\AuthenticationServiceFactory` under your subclass's
fully qualified class name. Alias the base service and any custom service keys to that class
so the plugin and your application share the same instance. On 0.3.x, registering the factory
directly under any other name, such as `auth` or an interface name, emits an `E_USER_DEPRECATED`
notice and builds the base service. **That fallback has no additional sign-in checks.** Use an
alias for multi-step login. Abstract services are rejected.

Use separate methods in the subclass to start and finish a multi-step login.

1. Call protected `verifyCredentials($username, $password)` in the subclass. It returns the
   authentication record and upgrades the password hash when necessary. It leaves the session
   key, cookies and signed-in identity alone.
2. Let your application choose and verify any additional factors. Bind the pending check to
   the verified account and browser, expire it and consume it once. Never retain the password.
3. Only after all checks pass, call protected `establishSession($record)` for that account.
   Across requests, resolve the record from the server-side challenge. Never use an account ID
   supplied by the browser to select the record.

#### Which methods grant or restore a session?

- `authenticate()` checks the password and starts a session. The plugin delegates to it.
- `create()` registers a new account and signs it in directly, including through the plugin.
  It bypasses `authenticate()`. For registrations that require a second factor, use
  `registerAuthenticationRecord()` and complete the application's verification flow before
  granting a session. Override or disable `create()` if those accounts can reach it.
- `getIdentity()` restores an existing identity from validated cookies and can renew them.
  `hasIdentity()` and the plugin's `requireIdentity()` also call it. These paths do not check
  a password or call `authenticate()` again.

#### Logout

Trash cookies and regenerate the session key for that user, using this command:

     $this->auth()->clearIdentity();

## Pluggable Deny Strategy

Someone trying to do something they shouldn't? It's easy to control what happens with a pluggable DenyStrategy. Create a class that implements DenyStrategyInterface and plug it into your config. This module comes with a default **RedirectStrategy** that will send users to a login page, if the
problem was that there was no auth, and it wasn't an XHTTP request. Easy to use, you'd configure it like so:

    'deny_strategy' => [

        'class' => \CirclicalUser\Strategy\RedirectStrategy::class,

        'options' => [
            'controller' => \Application\Controller\LoginController::class,
            'action' => 'index',
        ],
    ],

Writing your own should be very simple, see provided tests.

## Pluggable Password Strength Checker

You can use the built-in support for [paragonie/passwdqc](https://github.com/paragonie/passwdqc) by uncommenting the password_strength_checker config key. You can also roll your own if you have more complex needs; uncomment the key and specify your own implementation
of [PasswordCheckerInterface](src/CirclicalUser/Provider/PasswordCheckerInterface.php). This will cause the password input routines to throw WeakPasswordExceptions when weak input is received.

Configuration of the password checker can be done two ways:

#### Class without options

    'password_strength_checker' => \CirclicalUser\Service\PasswordChecker\Passwdqc::class,

#### Class with options

    'password_strength_checker' => [
        'implementation' => \CirclicalUser\Service\PasswordChecker\Zxcvbn::class,
        'config' => [
            'required_strength' => 3,
        ],
    ],

## Creating Access For Your Users

Your app needs to be modified to create a distinct auth record for each user. It's very simple.

#### create & authenticate

During user registration routines, you probably want to create the records and also log them in. To accomplish this, you can use the helper or the 'create' method on AccessService.

From a Controller, you can use the auth plugin:

     $this->auth()->create(User $user, string $usernameOrEmail, string $password); // controller helper

or, the AuthenticationService:

    $container->get(AuthenticationService::class)->create($user, $usernameOrEmail, $password);

#### create only

Otherwise, if you simply want to create a user auth record but not log them in, use:

    $container->get(AuthenticationService::class)->registerAuthenticationRecord(User $user, string $username, string $password)

## Roles

Your users belong to hierarchical roles that are configured in the database.  *The default guest user, is group-less.*  
Roles are used to restrict access to **controllers**, **actions**, or **resources**.

## Guards

Guards are conditions on **controllers** & **actions** -- or **middleware** -- that examine **group** or **user** privileges to permit/decline attempted access. It works very similarly to [BjyAuthorize](https://github.com/bjyoungblood/BjyAuthorize)
(a great module I used for years).

Configuring guards is very simple. Your module's config would look like so:

     return [
        'circlical' => [
            'user' => [
                'guards' => [
                    'ModuleName' => [
                        "controllers" => [
                            \Application\Controller\IndexController::class => [
                                'default' => [], // anyone can access
                            ],
                            \Application\Controller\MemberController::class => [
                                'default' => ['user'], // specific role access
                            ],
                            \Application\Controller\AdminController::class => [
                                'default' => ['admin'],
                                'actions' => [  // action-level guards
                                    'list' => [ 'user' ], // role 'user' can access 'listAction' on AdminController
                                ],
                            ],
                            \Application\Controller\ComplexController::class => [
                                'default' => ['user'],
                                'actions' => [  // action-level guards
                                    'save' => [
                                        AccessService::GUARD_ACTION => 'save',      // you can lean on action/resource rules as well
                                        AccessService::GUARD_RESOURCE => 'complex', // which call 'isAllowed' on AccessService
                                    ],
                                    'delete' => [
                                        AccessService::GUARD_ROLE => 'admin',       // it is also possible to override the role requirement
                                        AccessService::GUARD_ACTION => 'save',
                                        AccessService::GUARD_RESOURCE => 'complex',
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ],
     ];   

If you are defining access for [middleware route definitions](https://docs.zendframework.com/zend-mvc/middleware/#mapping-routes-to-middleware), then you don't need to configure the 'actions' section above. Further, the Module is then ignored, so you can place your middleware handler's class in any
module; example:

     return [
        'circlical' => [
            'user' => [
                'guards' => [
                    'Middleware' => [
                        "controllers" => [
                            \Application\Middleware\MiddlewareHandler::class => [
                                'default' => [], // anyone can access
                            ],
                        ],
                    ],
                ],
            ],
        ],
     ];  

## Resources & Permissions

Resources can be:

* simple strings, or
* anything you have that implements [ResourceInterface](src/CirclicalUser/Provider/ResourceInterface.php)

Both these usages are valid from a controller:

    $this->auth()->isAllowed('door','open');

or if an object:

    // server implements ResourceInterface
    $server = $serverMapper->get(142);
    $this->auth()->isAllowed($server,'shutdown');

The AccessService is also similarly usable. See [AccessService tests](bundle/Spec/Service/AccessServiceSpec.php) for more usage examples.

Granting a **role** a **permission** is done through the AccessService

### User Permissions

You can also give individual users, access to specific actions on resources as well. This library provides
**Doctrine** entities and a mapper to make this happen -- but you could wire your own [UserPermissionProviderInterface](src/CirclicalUser/Provider/UserPermissionProviderInterface.php)
very easily. In short, this lets the AccessService use the authenticated user to determine whether or not the logged-in individual can perform an action that supersedes what his role permissions otherwise grant. User Permissions are meant to be more permissive, not restrictive.

### User API Tokens

This module also provides a utility with which to generate UserApiToken objects. See tests for usage.

Adding the mapping for this entity to your User entity is very trivial

    /**
     * @ORM\OneToMany(targetEntity="CirclicalUser\Entity\UserApiToken", mappedBy="user");
     */
    private $api_tokens;

Pulling a token to perform your own logic with it, is done with UserApiTokenMapper, e.g.

    $token = $this->userApiTokenMapper->get('d0cad39b-f269-405e-b3f9-d45b349c0587');

When it is used/consumed, you can tag it:

    $token->tagUse();

Scope (as defined by your application) is defined with bit flags

    $token->addScope(FooApi::SCOPE_QUERY);

# Cookie Security

Under `circlical.user.auth`, `cookie_duration` controls the sliding idle timeout and
`max_session_age` limits total time since sign-in. `cookie_duration` defaults to 2,629,743
seconds. When `max_session_age` is omitted, it is the larger of `cookie_duration` and
2,629,743 seconds, so a longer idle window is never cut short. That also holds when the duration
is changed at runtime with `setAuthenticationCookieDuration()`. Set `max_session_age` to enforce a
fixed limit; an explicit value is never stretched. A `cookie_duration` of `0` means no idle
timeout: the session then lasts until the absolute limit, whatever the activity.
The absolute limit must be positive and also applies to transient cookies. Activity can
renew the idle timeout only until the absolute deadline.

Deploy this change to all servers together. Existing sessions end on the next request,
so users must sign in again. New cookies preserve the original sign-in time across renewals.

You can configure whether or not your cookies should have the secure flag set to 'true' by adjusting the auth/secure_cookies configuration value. This value accepts a boolean or closure if you need to run a discovery method on your server, perhaps, for example, to check if the current request is
coming through SSL.

# Password recovery

With `auth.password_reset_tokens.validate_ip` enabled, both requests must have a valid,
matching `REMOTE_ADDR`. The library ignores forwarding headers. Behind a reverse proxy,
configure the web server to restore the client address only from trusted peers.

The bundled Doctrine mapper claims a validated token before the password changes.
Custom reset providers must implement the same guarantee in `update()` when the token is
marked used. Change only the matching unused row and throw `InvalidResetTokenException` if
the affected row count differs from one. A weak password leaves the token available.
If password storage fails after a successful claim, the user must request a new token.

# Installation

* Working with Doctrine? [Click Here](INSTALL_DOCTRINE.md)
* Want to roll your own Providers? [Click Here](INSTALL_CUSTOM.md)

# Composer Tune-Ups

This package's dependency chain depends on `doctrine/doctrine-module`, which in turn depends on `laminas/laminas-cache`.

Laminas cache is wired in a strange way, and might attempt to install a ton of problematic adapters (depending on your PHP version). It is recommended that you use composer's replace to keep that mess out of your application, like so:

```
  "replace": {    
    "laminas/laminas-cache-storage-adapter-apc": "*",
    "laminas/laminas-cache-storage-adapter-apcu": "*",
    "laminas/laminas-cache-storage-adapter-blackhole": "*",
    "laminas/laminas-cache-storage-adapter-dba": "*",
    "laminas/laminas-cache-storage-adapter-ext-mongodb": "*",
    "laminas/laminas-cache-storage-adapter-filesystem": "*",
    "laminas/laminas-cache-storage-adapter-memcache": "*",
    "laminas/laminas-cache-storage-adapter-memcached": "*",
    "laminas/laminas-cache-storage-adapter-mongodb": "*",
    "laminas/laminas-cache-storage-adapter-redis": "*",
    "laminas/laminas-cache-storage-adapter-session": "*",
    "laminas/laminas-cache-storage-adapter-wincache": "*",
    "laminas/laminas-cache-storage-adapter-xcache": "*",
    "laminas/laminas-cache-storage-adapter-zend-server": "*",
  },
```

`doctrine-module` also installs `laminas/laminas-authentication`, which this library does not use. **On PHP 7.4 to 8.1,
recent Composer versions refuse to install it**, because its fixes for two security advisories need PHP 8.2 or later. If
your application does not use `laminas-authentication`, or the authentication adapter in `doctrine-module`, add this line to
the replace block in your application's `composer.json`:

```
"laminas/laminas-authentication": "*",
```
