# Summary

This specification establishes a robust, one click deployment architecture for running the KNC application on Hostinger VPS Docker Manager, utilizing PHP 8.4, MySQL 8.4, and automated environment provisioning.

# Requirements

- **AC-1**: Application containerizes successfully with PHP 8.4 and required extensions (pdo_mysql, mbstring, exif, pcntl, bcmath, gd, intl, zip).
- **AC-2**: Persistent data storage for MySQL database and Laravel uploaded files via Docker volumes.
- **AC-3**: Automated startup provisioning (storage folder creation, key generation, database migration execution, cache clearing).
- **AC-4**: Compatibility with Hostinger VPS Docker Manager template deployment.

# Proposed stack

- **Runtime**: PHP 8.4 FPM on Alpine or Debian base.
- **Web Server**: Nginx inside the container or proxying via Docker network.
- **Database**: MySQL 8.4 with health checks.
- **Orchestration**: Docker Compose compatible with Hostinger's one-click manager.

# Consequences

- Enables seamless deployment on Hostinger VPS Docker Manager.
- Eliminates manual artisan command execution upon first deployment.

# Rationale
Reasoning and options: see [rationale.md](rationale.md).
