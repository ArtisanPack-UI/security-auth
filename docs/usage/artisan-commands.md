---
title: Artisan Commands
---

# Artisan Commands

One shipped command: `security:lockout`. `--user` takes an ID or an email address.

## `security:lockout list`

```bash
php artisan security:lockout list
php artisan security:lockout list --user=user@example.com
php artisan security:lockout list --ip=198.51.100.1
```

Lists active lockouts.

## `security:lockout lock`

```bash
php artisan security:lockout lock --user=user@example.com --duration=60 --reason="Suspicious login pattern"
php artisan security:lockout lock --ip=198.51.100.1 --duration=240 --reason="Credential stuffing"
php artisan security:lockout lock --user=42 --permanent --reason="Account banned"
```

`--duration` is in minutes and defaults to 60. `--permanent` ignores it.

## `security:lockout unlock`

```bash
php artisan security:lockout unlock --user=user@example.com
php artisan security:lockout unlock --ip=198.51.100.1
php artisan security:lockout unlock --all
```

Ends every active lockout of that person or address. New failed attempts can lock them again.

To reset the counter of failed attempts, call `clearFailedAttempts()` on the [lockout manager](account-lockout.md).

## Exit codes

- `0` on success, also when there was nothing to unlock
- `1` when the person isn't found, or the action or options are wrong
