# CirclicalUser: Authentication, RBAC, and Access Control for Laminas MVC

[![Latest Stable Version](https://poser.pugx.org/saeven/zf3-circlical-user/v/stable)](https://packagist.org/packages/saeven/zf3-circlical-user)
[![Total Downloads](https://poser.pugx.org/saeven/zf3-circlical-user/downloads)](https://packagist.org/packages/saeven/zf3-circlical-user)
[![PHP Version](https://img.shields.io/packagist/dependency-v/saeven/zf3-circlical-user/php)](https://packagist.org/packages/saeven/zf3-circlical-user)
[![License: MPL-2.0](https://img.shields.io/badge/license-MPL--2.0-blue.svg)](LICENSE.md)
[![Codacy Grade](https://app.codacy.com/project/badge/Grade/ed8e71ca6eb04fc080c8e64af51629b9)](https://www.codacy.com/gh/Saeven/zf3-circlical-user/dashboard)
[![Codacy Coverage](https://app.codacy.com/project/badge/Coverage/ed8e71ca6eb04fc080c8e64af51629b9)](https://www.codacy.com/gh/Saeven/zf3-circlical-user/dashboard)
[![Quality Gate Status](https://sonarcloud.io/api/project_badges/measure?project=Saeven_zf3-circlical-user&metric=alert_status)](https://sonarcloud.io/dashboard?id=Saeven_zf3-circlical-user)

**CirclicalUser** is a drop-in **user authentication, role-based access control (RBAC), and
permissions module for Laminas MVC** (formerly Zend Framework 3). It gives your PHP 8 application
secure cookie-based login, controller and action guards, resource-level ACL permissions, password
reset, and API tokens, with first-class **Doctrine ORM** support out of the box.

```php
// Log a user in
$user = $this->auth()->authenticate($emailOrUsername, $password);

// Check a permission on any resource
if ($this->auth()->isAllowed($server, 'shutdown')) { /* ... */ }
```

See it running in the [ready-to-use Laminas MVC skeleton](https://github.com/Saeven/laminas-mvc-skeleton).

## Contents

- [Features](#features)
- [Requirements](#requirements)
- [Installation](#installation)
- [Authentication: login, logout, and registration](#authentication-login-logout-and-registration)
- [Multi-step sign-in (2FA)](#multi-step-sign-in-2fa)
- [Password reset (forgot password)](#password-reset-forgot-password)
- [Password strength checking](#password-strength-checking)
- [Roles](#roles)
- [Guards: controller, action, and middleware access control](#guards-controller-action-and-middleware-access-control)
- [Resources and permissions (ACL)](#resources-and-permissions-acl)
- [User API tokens](#user-api-tokens)
- [View helpers](#view-helpers)
- [Deny strategies](#deny-strategies)
- [Cookie security](#cookie-security)
- [Composer tune-ups](#composer-tune-ups)
- [FAQ](#faq)
- [Security](#security)
- [License](#license)

## Features

- **Session-less, cookie-based authentication** encrypted with
  [Halite](https://github.com/paragonie/halite) (libsodium authenticated encryption). There's no
  server-side session store to share, so it works out of the box behind load balancers and in
  auto-scaling groups.
- **Secure password storage** using PHP's native `password_hash()` / `password_verify()`, with
  automatic rehashing when the algorithm changes.
- **Multi-step sign-in hooks**, so your application can require a second factor between the password
  check and the session.
- **Role-based access control (RBAC)** with hierarchical roles stored in your database.
- **Guards** at the controller, action, and middleware level, configured in plain PHP arrays.
- **Resource and action permissions (ACL)** for roles and individual users, e.g. *all
  administrators can `add` a server, but only Pete can `delete` one*.
- **Password reset tokens** with expiry, attempt limits, and optional browser-fingerprint and IP
  validation.
- **User API tokens** with bit-flag scopes and usage tracking.
- **Pluggable password strength checking** (zxcvbn support included).
- **Pluggable deny strategies**, so you decide what happens when access is refused.
- **Doctrine ORM entities and mappers included**, or bring your own storage via provider interfaces.
- **Deny-first by design:** everything you configure is an *allow* grant.

## Requirements

| CirclicalUser | PHP             | Laminas MVC | Doctrine ORM |
| ------------- | --------------- | ----------- | ------------ |
| 2.x           | 8.2 – 8.4       | ^3.3        | ^2.10        |
| 1.x           | 8.0.12 – 8.4    | ^3.3        | ^2.10        |

Halite `~5.1 | ~5.2` (and therefore `ext-sodium`) is required.

## Installation

```bash
composer require saeven/zf3-circlical-user
```

Then follow the guide for your setup:

- **Using Doctrine ORM?** Follow the [Doctrine installation guide](INSTALL_DOCTRINE.md). This is
  the quickest path: point the module at your `User` entity and you're done.
- **Using your own storage?** Follow the [custom providers guide](INSTALL_CUSTOM.md).

A sample Doctrine `User` entity is available in [`bundle/User.php.sample`](bundle/User.php.sample).

### Upgrading from 1.x to 2.0

- PHP 8.2 or later is required.
- `authenticate()` throws `BadPasswordException` for every invalid login. It no longer throws
  `NoSuchUserException` or `UserWithoutAuthenticationRecordException`.
- Every user is signed out once, because the session cookie payload has changed. Deploy to all
  servers together.
- Custom reset token providers must claim tokens atomically in `update()`. See
  [Password reset](#password-reset-forgot-password).
- With `validate_ip` enabled, reset tokens bind to `REMOTE_ADDR` and forwarding headers are ignored.

## Authentication: login, logout, and registration

The `auth()` controller plugin covers the common flows in one line each.

### Login

Validate your login form, then:

```php
$user = $this->auth()->authenticate($emailOrUsername, $password);
```

On success, encrypted authentication cookies are set, and later requests resolve the identity
automatically:

```php
$user = $this->auth()->getIdentity();      // ?UserInterface
$user = $this->auth()->requireIdentity();  // throws UserRequiredException if logged out
```

Handle `BadPasswordException` for all invalid credentials, including unknown usernames, unknown email
addresses and accounts without a password record. Applications that caught `NoSuchUserException` or
`UserWithoutAuthenticationRecordException` on login should update their exception handling.

### Logout

Clears the cookies and rotates the user's session key, invalidating any other copies of the
cookie:

```php
$this->auth()->clearIdentity();
```

### Registration

Each user needs an authentication record. To create one **and** log the user in, for example at
the end of a sign-up flow:

```php
// From a controller
$this->auth()->create($user, $usernameOrEmail, $password);

// Or from a service
$container->get(AuthenticationService::class)->create($user, $usernameOrEmail, $password);
```

To create the authentication record **without** logging the user in:

```php
$container->get(AuthenticationService::class)
    ->registerAuthenticationRecord($user, $username, $password);
```

## Multi-step sign-in (2FA)

Extend `CirclicalUser\Service\AuthenticationService` and **override its public `authenticate()`
method**. The default implementation starts a session immediately after a valid password, and the
controller plugin's `$this->auth()->authenticate()` forwards to it. Reject one-step login for every
account that needs an additional factor. Calling `parent::authenticate()` for those accounts would
skip the extra check.

Register `CirclicalUser\Factory\Service\AuthenticationServiceFactory` under your subclass's fully
qualified class name. Alias the base service and any custom service keys to that class, so the plugin
and your application share the same instance. Registering the factory directly under any other name,
such as `auth` or an interface name, emits an `E_USER_DEPRECATED` notice and builds the base service.
**That fallback has no additional sign-in checks.** Abstract services are rejected.

Use separate methods in the subclass to start and finish a multi-step login:

1. Call protected `verifyCredentials($username, $password)`. It returns the authentication record and
   upgrades the password hash when necessary. It leaves the session key, cookies and signed-in
   identity alone.
2. Let your application choose and verify any additional factors. Bind the pending check to the
   verified account and browser, expire it and consume it once. Never retain the password.
3. Only after all checks pass, call protected `establishSession($record)` for that account. Across
   requests, resolve the record from the server-side challenge. Never use an account ID supplied by
   the browser to select the record.

### Which methods grant or restore a session?

- `authenticate()` checks the password and starts a session. The plugin delegates to it.
- `create()` registers a new account and signs it in directly, including through the plugin. It
  bypasses `authenticate()`. For registrations that require a second factor, use
  `registerAuthenticationRecord()` and complete your verification flow before granting a session.
  Override or disable `create()` if those accounts can reach it.
- `getIdentity()` restores an existing identity from validated cookies and can renew them.
  `hasIdentity()` and the plugin's `requireIdentity()` also call it. These paths do not check a
  password or call `authenticate()` again.

## Password reset (forgot password)

Password reset is disabled by default. Enable it in config:

```php
'auth' => [
    'password_reset_tokens' => [
        'enabled' => true,
        'validate_fingerprint' => true, // token must be redeemed from the same browser
        'validate_ip' => false,         // token must be redeemed from the same IP
    ],
],
```

Then issue a token and email it to the user:

```php
$token = $authenticationService->createRecoveryToken($user);

$link = sprintf(
    'https://example.com/reset?id=%d&token=%s',
    $token->getId(),
    urlencode($token->getToken())
);
```

When the user follows the link:

```php
$authenticationService->changePasswordWithRecoveryToken($user, $tokenId, $tokenString, $newPassword);
```

Tokens expire after an hour and are single-use. Outstanding tokens are invalidated whenever a new
one is issued. Too many requests throw `TooManyRecoveryAttemptsException`.

With `validate_ip` enabled, both requests must have a valid, matching `REMOTE_ADDR`. Forwarding
headers are ignored. Behind a reverse proxy, configure the web server to restore the client address
only from trusted peers.

The bundled Doctrine mapper claims a validated token before the password changes. Custom reset
providers must implement the same guarantee in `update()` when the token is marked used: change only
the matching unused row, and throw `InvalidResetTokenException` if the affected row count differs from
one. A weak password leaves the token available. If password storage fails after a successful claim,
the user must request a new token.

## Password strength checking

Set `password_strength_checker` to make password creation and reset throw a
`WeakPasswordException` on weak input. A [zxcvbn](https://github.com/bjeavons/zxcvbn-php) checker
is included:

```bash
composer require bjeavons/zxcvbn-php
```

```php
'password_strength_checker' => [
    'implementation' => \CirclicalUser\Service\PasswordChecker\Zxcvbn::class,
    'config' => [
        'required_strength' => 3,
    ],
],
```

To use your own rules, implement
[`PasswordCheckerInterface`](src/Provider/PasswordCheckerInterface.php) and pass the class name:

```php
'password_strength_checker' => \Application\Security\MyPasswordChecker::class,
```

## Roles

Users belong to **hierarchical roles** stored in your database. Roles restrict access to
**controllers**, **actions**, and **resources**. Guests (no authenticated user) have no role.

You can optionally configure a **super-admin role** that passes every check:

```php
'access' => [
    'superadmin' => [
        'role_name' => 'superadmin',
        'throw_exception_when_missing' => false,
    ],
],
```

## Guards: controller, action, and middleware access control

Guards check a user's roles (or permissions) before a controller action or middleware runs. If
you've used [BjyAuthorize](https://github.com/bjyoungblood/BjyAuthorize), this will feel familiar.

```php
use CirclicalUser\Service\AccessService;

return [
    'circlical' => [
        'user' => [
            'guards' => [
                'Application' => [
                    'controllers' => [
                        \Application\Controller\IndexController::class => [
                            'default' => [], // anyone, including guests
                        ],
                        \Application\Controller\MemberController::class => [
                            'default' => ['user'], // the 'user' role only
                        ],
                        \Application\Controller\AdminController::class => [
                            'default' => ['admin'],
                            'actions' => [
                                'list' => ['user'], // 'user' may access listAction
                            ],
                        ],
                        \Application\Controller\ComplexController::class => [
                            'default' => ['user'],
                            'actions' => [
                                // Defer to resource permissions (calls AccessService::isAllowed)
                                'save' => [
                                    AccessService::GUARD_ACTION => 'save',
                                    AccessService::GUARD_RESOURCE => 'complex',
                                ],
                                // Override the role requirement and check a permission
                                'delete' => [
                                    AccessService::GUARD_ROLE => 'admin',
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
```

### Middleware guards

For [middleware routes](https://docs.laminas.dev/laminas-mvc/middleware/), omit `actions`. The
module key is ignored, so you can put the handler under any key:

```php
'guards' => [
    'Middleware' => [
        'controllers' => [
            \Application\Middleware\MiddlewareHandler::class => [
                'default' => [],
            ],
        ],
    ],
],
```

## Resources and permissions (ACL)

A resource is either a **string**, or any object implementing
[`ResourceInterface`](src/Provider/ResourceInterface.php).

```php
// String resource
$this->auth()->isAllowed('door', 'open');

// Object resource ($server implements ResourceInterface)
$server = $serverMapper->get(142);
$this->auth()->isAllowed($server, 'shutdown');
```

Grant **role** permissions through `AccessService`:

```php
$accessService->grantRoleAccess($adminRole, $server, 'shutdown');
```

### User permissions

You can also grant individual users access to specific actions on resources. User permissions
**add** to what a user's roles allow; they never take access away.

```php
$accessService->grantUserAccess($server, 'shutdown');
$accessService->revokeUserAccess($server, 'shutdown');
```

Doctrine entities and a mapper are included. You can also implement
[`UserPermissionProviderInterface`](src/Provider/UserPermissionProviderInterface.php) yourself.
See the [`AccessService` specs](bundle/Spec/CirclicalUser/Service/AccessServiceSpec.php) for more
examples.

## User API tokens

Issue API tokens tied to a user, with your own bit-flag scopes. Map the relationship on your `User`
entity:

```php
use CirclicalUser\Entity\UserApiToken;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\OneToMany(targetEntity: UserApiToken::class, mappedBy: 'user', cascade: ['all'])]
private Collection $apiTokens;
```

Then use it:

```php
$token = new UserApiToken($user, FooApi::SCOPE_QUERY);

// Look up a token from a request
$token = $userApiTokenMapper->get('d0cad39b-f269-405e-b3f9-d45b349c0587');

$token->hasScope(FooApi::SCOPE_QUERY);
$token->addScope(FooApi::SCOPE_WRITE);
$token->tagUse(); // records last-used time and usage count
```

## View helpers

```php
<?php if ($this->hasRole('admin')): ?>
    <a href="/admin">Admin</a>
<?php endif; ?>

<?php if ($this->canAccessController(\Application\Controller\ReportController::class)): ?>
    <a href="/reports">Reports</a>
<?php endif; ?>
```

`hasRole()` also accepts an array of role names.

## Deny strategies

A deny strategy decides what happens when access is refused. The included `RedirectStrategy`
sends unauthenticated, non-XHR requests to your login page:

```php
'deny_strategy' => [
    'class' => \CirclicalUser\Strategy\RedirectStrategy::class,
    'options' => [
        'controller' => \Application\Controller\LoginController::class,
        'action' => 'index',
    ],
],
```

To write your own, implement [`DenyStrategyInterface`](src/Provider/DenyStrategyInterface.php).

## Cookie security

| Config key                 | Purpose                                                                 |
| -------------------------- | ----------------------------------------------------------------------- |
| `auth.crypto_key`          | Base64 Halite key. **Generate a unique key per environment.**           |
| `auth.secure_cookies`      | `Secure` flag. Accepts a bool, or a closure for runtime detection.      |
| `auth.samesite_policy`     | `Strict`, `Lax` (default), or `None` (requires secure cookies).         |
| `auth.transient`           | `true` to expire cookies when the browser session ends.                 |
| `auth.cookie_duration`     | Sliding idle timeout in seconds. Default 2,629,743; `0` disables it.    |
| `auth.max_session_age`     | Absolute limit in seconds since sign-in. Activity can't extend it.      |

When `max_session_age` is omitted, it is the larger of `cookie_duration` and 2,629,743 seconds, so a
longer idle window is never cut short, even when changed at runtime with
`setAuthenticationCookieDuration()`. An explicit value is never stretched. It must be positive, and
also applies to transient cookies. With a `cookie_duration` of `0`, only the absolute limit ends the
session.

**Upgrading from 1.x:** the session cookie payload has changed, so every user is signed out once.
Deploy to all servers together.

Generate a key with:

```php
echo base64_encode(\ParagonIE\Halite\KeyFactory::generateEncryptionKey()->getRawKeyMaterial());
```

## Composer tune-ups

`doctrine/doctrine-module` pulls in `laminas/laminas-cache`, which can install many storage
adapters you don't need. You can exclude them with Composer's `replace`. Since this module
handles authentication, you can usually exclude `laminas/laminas-authentication` too:

```json
"replace": {
    "laminas/laminas-authentication": "*",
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
    "laminas/laminas-cache-storage-adapter-zend-server": "*"
}
```

## FAQ

### Does this work with Zend Framework 3?

CirclicalUser targets **Laminas**, the successor to Zend Framework. The package name still
includes `zf3` for historical reasons. If you're migrating from ZF3, use the
[Laminas migration tool](https://docs.laminas.dev/migration/) first.

### How does it compare to laminas-authentication, LmcUser, or BjyAuthorize?

`laminas-authentication` provides authentication adapters only. LmcUser (formerly ZfcUser)
focuses on user registration and login. BjyAuthorize provides ACL guards. CirclicalUser does
authentication, RBAC guards, resource permissions, password reset, and API tokens in a single
module, with Doctrine entities included.

### Does it use PHP sessions?

No. Identity is carried in encrypted, authenticated cookies, so you don't need a shared session
store such as Redis or sticky sessions behind a load balancer.

### Can I use it without Doctrine?

Yes. Implement the provider interfaces in [`src/Provider`](src/Provider) and wire them up in
config. See [INSTALL_CUSTOM.md](INSTALL_CUSTOM.md).

### Does it support PHP 8.4?

Yes. Version 2.x supports PHP 8.2 through 8.4.

## Security

Please report vulnerabilities privately. See [SECURITY.md](SECURITY.md) for supported versions and
how to report.

## License

[Mozilla Public License 2.0](LICENSE.md).
