# Security Policy

CirclicalUser handles authentication, credential storage, and access control for
Laminas applications. We take reports of security issues seriously and appreciate
responsible disclosure.

## Supported Versions

| Version | Supported          |
| ------- | ------------------ |
| 2.x     | :white_check_mark: |
| 1.x     | :white_check_mark: |
| < 1.0   | :x:                |

Supported PHP versions for 2.x match the `php` constraint in `composer.json`
(currently 8.2 – 8.4).

From 1.0 onward, this project follows [semantic versioning](https://semver.org/).
Security fixes ship as patch releases, so staying within `^2.0` is safe.

## Reporting a Vulnerability

**Please do not open a public GitHub issue, discussion, or pull request for
security problems.** Also keep them off Gitter.

Report privately in one of these ways:

1. **Preferred:** use GitHub's private vulnerability reporting:
   https://github.com/Saeven/zf3-circlical-user/security/advisories/new
2. Email the maintainer at the address listed in `composer.json`, with
   `[SECURITY] zf3-circlical-user` in the subject.

Please include:

- The affected version(s) and PHP version
- The component involved (e.g. `AuthenticationService`, `AccessService`,
  password reset flow, a guard or deny strategy)
- Steps to reproduce, or a minimal proof of concept
- The impact you observed or expect (e.g. auth bypass, privilege escalation)
- Any suggested fix, if you have one

## What to Expect

This is a volunteer-maintained project. These are goals, not guarantees:

- **Acknowledgement** within 5 business days
- **Initial assessment** within 14 days
- **Fix and coordinated disclosure:** we will agree a disclosure date with you,
  aiming for 90 days or less from the report

Once a fix ships, we will publish a GitHub Security Advisory (and request a CVE
where appropriate) and credit you unless you prefer to stay anonymous.

## Scope

In scope: vulnerabilities in this library's code, for example:

- Authentication cookie forgery, tampering, replay, or session fixation
- Weaknesses in how Halite encryption keys or ciphertexts are used
- Password hashing or verification flaws, including timing side channels
- Password reset token issues: predictability, reuse, missing expiry, or
  bypass of fingerprint, IP, or attempt-limit checks
- API token (`UserApiToken`) leakage or validation bypass
- RBAC, guard, or resource-permission bypass, or privilege escalation
  (e.g. getting around `PrivilegeEscalationException` checks)
- User enumeration through error messages or response differences

Out of scope:

- Vulnerabilities in dependencies (Laminas, Doctrine, Halite, etc.). Report
  those upstream, but let us know if this library's usage makes them exploitable.
- Insecure configuration in the consuming application, such as a committed
  encryption key, cookies served without HTTPS, or overly broad guard rules
- Missing rate limiting on login endpoints, which the host application owns
- Findings from automated scanners with no demonstrated impact

## Guidance for Integrators

- Generate a unique encryption key per environment and keep it out of
  version control
- Serve your application over HTTPS only
- Keep `paragonie/halite` and this package up to date
- Configure guards deny-first and review grants when you add routes
