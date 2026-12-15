# Deployment Guide for KNC

This document outlines how to deploy the Fasal Babaji Mina back office application using Docker.

## Requirements
- Docker and Docker Compose
- PHP 8.4 runtime environment (handled by Docker)

## Setup

1. Copy the example environment file:
   ```bash
   cp .env.example .env
   ```

2. Configure your production settings in the `.env` file:
   - Set `DB_PASSWORD` for the database.
   - Ensure `APP_URL` points to your production domain.

3. Start the application:
   ```bash
   docker-compose up -d
   ```

4. The application will automatically:
   - Create required storage directories.
   - Generate an `APP_KEY` if missing.
   - Run database migrations.
   - Clear caches.

5. You can generate a new APP_KEY manually if needed:
   ```bash
   docker exec -it knc-app php artisan key:generate
   ```

6. To run migrations manually:
   ```bash
   docker exec -it knc-app php artisan migrate --force
   ```
