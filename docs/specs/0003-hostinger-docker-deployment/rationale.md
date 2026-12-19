# Rationale and Decision Record

## Context
The previous deployment encountered runtime errors related to APP_KEY generation and persistent storage configuration on Hostinger VPS. The existing Docker setup lacked specific health checks and automated provisioning necessary for "one click" deployment in the managed environment.

## Options considered
1. **Manual deployment**: Risky and prone to human error (the current source of 500 errors).
2. **Automated Provisioning Entrypoint**: Automates the generation of keys, permissions, and database migrations on container start. (Chosen)

## Rationale
The entrypoint-based automation ensures that the environment is correctly provisioned regardless of the initial state of the Hostinger container, directly addressing the "no application encryption key" and "storage directory" errors.

## References
- AGENTS.md project instructions.
- Docker documentation for entrypoint best practices.
