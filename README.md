# Recipes Front

Symfony 7.4 application providing the frontend interface for the Recipes project.

This project is separated from the backend and communicates with it through HTTP API requests. It focuses on rendering the user interface, handling user authentication, managing the frontend session, and providing Consumer account management, registration, and email verification.

## Features

* Consumer registration with email verification
* Login form using email and password
* Authentication through the backend API (`/api/login_check`)
* JWT-based authentication
* Server-side session management
* Consumer account profile consultation and identity updates
* Consumer address consultation and updates
* Consumer email address change with current password verification
* Email change confirmation through a dedicated frontend page
* Explicit user action required to confirm an email address change
* Forwarding of signed email change confirmation requests to the backend API through HTTP POST
* Redirection to dedicated success, invalid-link, and error pages after email change confirmation
* Session closed after a confirmed email change, so that the user logs in again with the new address
* Confirmation page served with `Referrer-Policy: no-referrer` and `Cache-Control: no-store`
* Dedicated login messages for accounts that have not been activated or have been disabled
* Redirection to the home page when an authenticated user visits the login page
* Centralized session expiration handling when the JWT expires or the backend rejects an authenticated request with HTTP 401
* Automatic redirection to the login page with a flash notification and restoration of the previous GET page after successful authentication
* Role-based access control for protected frontend pages
* CSRF protection for logout and email change confirmation
* Consumer email verification through a dedicated frontend page
* Explicit user action required to activate a Consumer account
* Forwarding of signed verification requests to the backend API
* Centralized communication with the backend API through Symfony HttpClient
* Handling of invalid credentials, expired verification links, and unavailable backend services
* Preservation of the authenticated session when the backend returns HTTP 403 or HTTP 422

## Tech Stack

* PHP 8.4
* Symfony 7.4
* Twig
* Bootstrap 5 (CDN)
* Font Awesome 7 (CDN)
* Symfony Security
* Symfony Forms
* Symfony HttpClient
* JWT authentication
* Docker / Docker Compose
* Apache
* PHPUnit
* PHPStan
* PHP-CS-Fixer
* Twig CS Fixer
* GrumPHP

See [TECHNICAL.md](TECHNICAL.md) for a detailed description of the architecture and implementation choices.

## Requirements

* Docker
* Docker Compose
* Make

## Installation

* Replace all occurrences of `symfony_docker` with your project name
* Edit the `PROJECT_PORT` variable in `.env` to set the application port
* `make .env.local`
* Edit your `.env.local`
* `make install` or `make reset`

## Environment variables

The frontend uses the following environment variables to communicate with the backend:

```dotenv
# Internal backend API URL (Docker network)
API_BACK_URL=http://recettes_apache/api

# Backend public host used to validate signed Consumer verification URLs
API_BACK_PUBLIC_HOST=localhost:8088
```

`API_BACK_URL` must use an address reachable from inside the frontend PHP container. In the local Docker environment, the backend is reached through its Docker container hostname.

`API_BACK_PUBLIC_HOST` must match the backend host used to generate signed verification URLs. It is forwarded through the `Host` header when submitting Consumer account activation and email change confirmation requests to the backend.

The backend's `DEFAULT_URI` is configured separately in the backend project and must match the canonical URL used to generate signed verification links.

See the backend documentation for its own environment configuration.

## Useful commands

### Find a free port on your machine

```bash
python3 -c "import socket; s=socket.socket(); s.bind(('',0)); print(s.getsockname()[1]); s.close()"
```

### Initialize all components for a web application

```bash
composer require webapp
```

### Compile assets

```bash
php bin/console asset-map:compile
```

## Testing

```bash
php bin/phpunit
php bin/phpunit --filter testIndex
php bin/phpunit --testdox
```

## Code Quality

```bash
vendor/bin/phpstan analyse src --level=9
vendor/bin/php-cs-fixer fix
vendor/bin/twig-cs-fixer lint templates/
vendor/bin/twig-cs-fixer fix templates/
vendor/bin/grumphp run
```

## Docker

The development environment includes:

* PHP 8.4 / PHP-FPM
* Apache