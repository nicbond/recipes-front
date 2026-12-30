# TECHNICAL.md

## Stack

See `README.md` for the complete technology stack.

The frontend is a Symfony 7.4 application that renders pages with Twig and communicates with the Recipes backend through HTTP API requests.

The frontend does not have its own Doctrine entities or database persistence for user business data. The backend remains responsible for business data and its persistence.

---

## Development Principles

- Keep controllers focused on HTTP orchestration and page rendering.
- Use dependency injection for application services.
- Centralize backend API communication in `ApiService`.
- Keep frontend models separate from backend data structures.
- Keep authentication responsibilities explicit and separate from API communication.
- Do not duplicate backend business rules in the frontend.
- Use Symfony Forms for browser form handling and validation.
- Handle API errors with clear, user-friendly messages.
- Protect state-changing browser forms with CSRF protection where appropriate.
- Keep cross-cutting request behavior in event subscribers when it must apply consistently across pages.
- Keep templates focused on presentation.
- Keep JavaScript behavior isolated in Stimulus controllers.

The frontend is responsible for the user experience and communication with the backend. It must not reimplement backend business logic.

---

## Architecture Overview

The frontend follows the Symfony HTTP request lifecycle.

```text
HTTP Request
    |
    v
Symfony Kernel
    |
    +-- Request listeners
    |
    +-- RouterListener
    |      Resolves the route and request attributes
    |
    +-- Security firewall listener
    |      Restores the authenticated user from the session
    |
    +-- ExpiredJwtSubscriber
    |      Checks the authenticated user's JWT expiration
    |
    v
Controller
    |
    +-- Form handling
    |
    +-- Application services
    |
    +-- Twig rendering
    |
    +-- ApiService
             |
             v
        Backend HTTP API
```

The frontend is responsible for:

- Receiving browser requests.
- Resolving frontend routes.
- Handling browser forms.
- Managing the authenticated frontend session.
- Calling the backend API when data or an operation is required.
- Transforming API responses into frontend messages or form errors.
- Rendering HTML pages with Twig.

The backend is consumed as an external HTTP API. Its internal implementation is outside the scope of this application.

---

## Frontend / Backend Boundary

The project is split into two independent Symfony applications.

### Frontend responsibilities

- Render the user interface with Twig.
- Handle browser routes and forms.
- Collect and validate submitted form data at the frontend level.
- Send HTTP requests to the backend API.
- Send the JWT when an API operation requires authentication.
- Manage the authenticated user in the Symfony session.
- Detect locally expired JWTs to improve the user experience.
- Handle rejected API authentication and redirect users when necessary.
- Display API validation errors and user-facing notifications.
- Handle confirmation pages and forward confirmation requests to the backend.

### Backend responsibilities

The backend owns the business rules, API security, business data and persistence.

Those implementation details are documented in the backend application's `TECHNICAL.md`, not here.

### Separation rule

The frontend documentation may describe:

- The API endpoint called by the frontend.
- The HTTP method.
- The data sent by the frontend.
- The response or error handled by the frontend.
- The frontend behavior following the API response.

It must not document the backend's internal processing.

For example, when a user changes their email address, this document describes the form, the HTTP request, the handling of the response and the confirmation page. The backend implementation of that operation belongs exclusively to the backend documentation.

---

## Authentication Flow

The frontend login route is:

```text
GET|POST /connexion
Route name: app_login
```

The backend authentication endpoint consumed by the frontend is:

```text
POST /api/login_check
```

The frontend sends the user's email and password to this endpoint. When authentication succeeds, the backend returns a JWT.

### Authentication sequence

```text
User
 |
 v
Login form (LoginType)
 |
 v
ApiFormAuthenticator
 |
 +-- Handles the submitted form
 |
 +-- Calls ApiService::postLogin(email, password)
 |
 v
Backend authentication API
 |
 +-- Authentication failure
 |
 +-- Successful response containing a JWT
               |
               v
       Validate the response
               |
               v
       Read the JWT expiration
               |
               v
       Create ApiUser
               |
               v
       Symfony authenticated session
               |
               v
       Redirect to app_home
```

### Login form and authenticator

`LoginType` defines the login form fields.

`ApiFormAuthenticator` handles authentication through the backend API.

Its responsibilities are:

1. Handle the submitted login form.
2. Retrieve the submitted email and password.
3. Call the backend through `ApiService::postLogin()`.
4. Distinguish invalid credentials, an account that has not been activated, a disabled account and an unavailable authentication service.
5. Check that the response contains a non-empty JWT.
6. Read the JWT `exp` claim.
7. Reject a missing or already expired expiration timestamp.
8. Create an `ApiUser`.
9. Return a `SelfValidatingPassport`, because credential validation is delegated to the backend.
10. Allow Symfony Security to establish the authenticated frontend session.

The frontend must never log or expose the user's password or JWT.

### API error handling during login

Authentication failures must be distinguished from infrastructure failures.

- Invalid credentials must produce a generic authentication error.
- An account that has not been activated must produce a dedicated message asking the user to follow the link received by email. The API signals this case with the `error_code` field of its `401` response (`ACCOUNT_NOT_ACTIVATED`).
- A disabled account must produce a dedicated message asking the user to contact support. The API signals this case with the `error_code` field of its `401` response (`ACCOUNT_DISABLED`).
- An unavailable backend must produce a generic service-unavailable message.
- An unexpected response must produce a generic authentication error.

The frontend relies on `error_code`, never on the API's `message`. The status of an account is only reported for a correct password, so these messages never disclose whether an email address has an account.

The frontend must follow the actual API contract instead of assuming that every authentication failure uses the same HTTP status code.

---

## ApiUser and User Provider

### ApiUser

`ApiUser` represents the authenticated user in the frontend Symfony Security system.

It contains the information needed by the frontend, including:

- User identifier.
- User roles exposed to the frontend.
- JWT.
- JWT expiration timestamp.
- Frontend user data returned by the authentication workflow.

The frontend does not store a separate local copy of the user's password.

The JWT is kept server-side in the Symfony session.

### JWT expiration

The `isTokenExpired()` method checks the stored expiration timestamp:

```php
public function isTokenExpired(): bool
{
    return null === $this->expiresAt || time() >= $this->expiresAt;
}
```

A missing expiration timestamp is treated as expired. This follows a fail-closed approach.

### ApiUserProvider

`ApiUserProvider` supports the frontend's `ApiUser` class.

It participates in restoring the authenticated user through Symfony Security and checks the user's expiration state when the user is refreshed.

Authentication itself is initiated by `ApiFormAuthenticator`, not by loading a user from a local database.

---

## JWT Expiration and ExpiredJwtSubscriber

The frontend uses `ExpiredJwtSubscriber` to handle JWT expiration consistently across incoming main HTTP requests.

File:

```text
src/EventSubscriber/ExpiredJwtSubscriber.php
```

The subscriber listens to `KernelEvents::REQUEST`:

```php
public static function getSubscribedEvents(): array
{
    return [
        KernelEvents::REQUEST => ['checkTokenExpiration', 7],
    ];
}
```

### Why is the priority `7`?

Symfony executes event listeners in descending priority order: a listener with priority `32` runs before one with priority `8`, which runs before one with priority `7`.

In this application, the relevant listener order is:

| Listener | Priority | Purpose |
|---|---:|---|
| `RouterListener::onKernelRequest()` | `32` | Resolves the route and populates request attributes. |
| `TraceableFirewallListener::onKernelRequest()` | `8` | Runs the Security firewall. |
| `ExpiredJwtSubscriber::checkTokenExpiration()` | `7` | Checks the authenticated user's JWT expiration. |

The priority `7` is intentional: it places the expiration check after routing and after the Security firewall listener, while still running during `kernel.request`, before controller execution.

This ordering matters for two reasons:

1. The route is already known. The subscriber can identify the current route and skip login or logout routes.
2. Security has had an opportunity to restore the authenticated user from the session. The subscriber can therefore inspect the current Security token and its `ApiUser`.

The priority is a relative ordering choice. It should be checked when listeners or bundles are added or updated.

Use the following command to inspect the actual listener order:

```bash
php bin/console debug:event-dispatcher kernel.request
```

### What the subscriber does

For each main request, the subscriber:

1. Skips subrequests.
2. Skips excluded routes such as login and logout.
3. Reads the current Security token.
4. Does nothing if there is no authenticated `ApiUser`.
5. Checks the JWT expiration timestamp.
6. If the JWT has expired, delegates session expiration handling.
7. Redirects the user to the login page.

### Session expiration handling

The expiration process is centralized in `SessionExpirationHandler`.

This service is responsible for:

- Clearing the current Security token.
- Invalidating the Symfony session.
- Adding a warning flash message.
- Redirecting the user to the login page.
- Restoring a safe GET target path when appropriate.

The flash message must be added after session invalidation because invalidating the session clears its previous data.

The shared layout or login template must render the relevant `warning` flash messages.

### Scope and security boundary

The subscriber is a frontend user-experience mechanism.

The frontend decodes the JWT payload only to read its `exp` claim. It does not verify the cryptographic signature.

The backend independently validates the JWT when a protected API endpoint is called.

The frontend must also handle an HTTP `401 Unauthorized` response from the API, because a token may be rejected even if the local expiration check has not yet triggered.

---

## Session Expiration and API Unauthorized Responses

Two situations can require the frontend to close an authenticated session:

1. The JWT expiration timestamp has been reached.
2. The backend rejects an authenticated API request with `401 Unauthorized`.

These situations are handled separately but use the same session expiration mechanism.

### ExpiredJwtSubscriber

`ExpiredJwtSubscriber` checks the expiration timestamp locally before the controller is executed.

### ApiUnauthorizedException

`ApiService` throws the frontend's `ApiUnauthorizedException` when an authenticated API request receives `401 Unauthorized`.

This distinction is important:

- The login request does not contain an authenticated JWT. An HTTP `401` during login represents an authentication failure.
- An authenticated API request includes a JWT. An HTTP `401` indicates that the API rejected the authenticated request.

### ApiUnauthorizedSubscriber

`ApiUnauthorizedSubscriber` listens to kernel exceptions and handles `ApiUnauthorizedException`.

It delegates to `SessionExpirationHandler` so that rejected sessions follow the same expiration behavior as locally expired sessions.

The subscriber is configured with a priority that allows it to handle the custom exception before Symfony's default error handling.

### Expected behavior

| Situation | Frontend behavior |
|---|---|
| JWT locally expired | Close the session and redirect to login. |
| Authenticated API request returns `401` | Close the session and redirect to login. |
| API returns `403` | Display an access-denied response. |
| API returns `422` | Display the relevant validation errors. |
| API is unavailable | Display a generic service-unavailable message. |
| API returns an unexpected error | Display a generic error without exposing technical details. |

A `403 Forbidden` or a validation error must not automatically log out the user.

---

## Security Configuration

The frontend uses Symfony Security with its configured `ApiUserProvider` and `ApiFormAuthenticator`.

The login page is publicly accessible.

Protected frontend pages can require `ROLE_CONSUMER`, while public routes remain accessible to anonymous visitors according to the application's `access_control` configuration.

The frontend does not implement backend authorization rules. It relies on the backend API to enforce access to protected operations.

### Logout

The logout endpoint is handled by Symfony Security:

```text
POST /deconnexion
Route name: app_logout
```

Logout is submitted as a POST request with a CSRF token.

The controller action itself is not responsible for performing the logout. The Security firewall intercepts the configured logout route.

CSRF protection should remain enabled for logout and other state-changing browser forms.

---

## Backend API Communication

Backend HTTP calls are centralized in `ApiService`, which uses Symfony HttpClient.

This prevents controllers and other frontend services from having to manage raw HTTP transport details.

### ApiService responsibilities

`ApiService` centralizes:

- Backend base URL usage.
- HTTP request execution.
- Common request headers.
- JSON response negotiation.
- Language negotiation.
- Bearer token forwarding.
- Handling of rejected authenticated requests.

The service adds the following headers:

```text
Accept: application/json
Accept-Language: fr
```

For authenticated requests, it also adds:

```text
Authorization: Bearer <token>
```

The JWT is obtained from the authenticated `ApiUser`.

### API request methods

The frontend uses the appropriate HTTP method for each API operation:

- `GET` to retrieve information.
- `POST` to submit data or initiate an operation.
- `PATCH` to partially update information.

The request payload must match the API contract exposed by the backend.

The frontend must not assume that its internal form model is identical to the backend API representation. Payload preparation belongs in the relevant frontend service.

### API errors

The frontend must handle at least the following situations distinctly:

- Successful API response.
- Invalid credentials.
- Expired or rejected JWT (`401 Unauthorized`).
- Forbidden access (`403 Forbidden`).
- Validation errors (`422 Unprocessable Content`).
- Network error or unavailable backend.
- Unexpected response body or status code.

Do not expose internal exception messages, stack traces, credentials or tokens to the user.

---

## Consumer Registration

The frontend provides the consumer registration interface.

Its responsibility is to collect the information required by the registration API and provide a clear user experience.

### Registration page

The registration page is rendered with Twig and uses Symfony Forms.

The registration form is organized into dedicated form sections:

- Login information.
- Identity information.
- Address information.

The form uses frontend models and form types to represent the information entered by the user.

Relevant frontend components include:

- `RegistrationConsumer`
- `RegistrationType`
- `IdentityType`
- `AddressType`

These classes belong to the frontend application. They are not backend entities.

### Registration submission

When the user submits the registration form, the frontend:

1. Handles the submitted Symfony form.
2. Validates the form data.
3. Prepares the API payload.
4. Sends the registration request through `ApiService`.
5. Handles API validation errors.
6. Displays an appropriate success or error message.
7. Redirects the user to the login page after successful registration.

The frontend prepares the payload explicitly so that the API contract remains clear and independent from the internal form model.

### API validation errors

When the API returns validation violations, the frontend maps them to the corresponding form fields whenever possible.

The frontend must not duplicate backend business constraints. It may perform form-level validation for usability, but the backend remains authoritative.

### Account verification

After successful registration, the frontend informs the user that an account verification step is required.

The verification link is handled by the frontend confirmation page described in the account verification section below.

---

## Consumer Account and Profile

The frontend provides authenticated account pages for consumers.

These pages allow the user to consult and update their personal information through the backend API.

### Account page

The account controller handles the frontend account routes and coordinates the relevant forms and application services.

The frontend account interface includes:

- Personal information.
- Address information.
- Email address management.

The frontend does not persist this business data locally. It retrieves and updates the information through the API.

### Profile retrieval

The frontend requests the consumer profile through:

```text
GET /api/me/profile
```

The response is used to populate the frontend account interface.

The frontend maps the returned data to its own form models.

### Profile update

The frontend submits profile changes through:

```text
PATCH /api/me/profile
```

The frontend:

1. Handles the submitted form.
2. Validates the form.
3. Prepares the request payload.
4. Sends the authenticated API request.
5. Maps returned validation violations to the form.
6. Displays a success or error message.

The frontend is responsible for presenting the data and collecting the changes. The API remains responsible for applying the update.

### Keeping `/api/me` separate from the profile

The frontend uses the authenticated user information for session-related needs.

The detailed consumer profile is retrieved separately through `/api/me/profile`.

This keeps the frontend authentication user distinct from the editable profile form model.

---

## Consumer Email Change

The frontend provides a dedicated form that allows an authenticated consumer to request an email address change.

The frontend handles the user interaction and communicates with the backend API. It does not implement the business process that validates and confirms the change.

### Email change form

The form is represented by:

```text
EmailChange
EmailChangeType
```

It collects:

- The new email address.
- The current password.

The current password is requested as part of the user interaction. It must never be logged or exposed in an error message.

### Request submission

The frontend sends the request to:

```text
PATCH /api/me/email
```

The request payload follows the API contract:

```json
{
    "newEmail": "new-address@example.com",
    "currentPassword": "current-password"
}
```

The frontend service responsible for this operation is:

```text
ConsumerEmailChangeService
```

Its responsibilities are:

- Prepare the request payload.
- Send the authenticated PATCH request through `ApiService`.
- Convert the API responses `422`, `400` and `409` into form violations.
- Return the violations to the account controller.

### API response handling

The frontend handles the result of the request:

| API response | Frontend behavior |
|---|---|
| `204 No Content` | A flash message explains that a confirmation email has been sent to the new address, then the user is redirected to the account page. |
| `400 Bad Request` | The current password is incorrect: the error is displayed under the password field. |
| `409 Conflict` | The new address is unchanged or unavailable: the error is displayed under the new email field. |
| `422 Unprocessable Content` | Each violation is mapped to its form field. |
| `401 Unauthorized` | Handled by the centralized session expiration handling. |
| Other status or transport failure | A generic error is displayed at the top of the form. |

`400` and `409` carry a translated message in the API error body. The frontend displays it under the matching field and relies on the status code to choose the field.

A submitted form that contains errors, including a technical failure, is rendered with HTTP `422`. Turbo only displays the response to a form submission when it is a redirect or a `4xx`/`5xx` response, so a `200` would leave the error invisible. For the same reason, technical failures are added to the form as errors instead of flash messages.

The frontend does not change the authenticated user's email identifier locally.

### Email change confirmation page

The confirmation page is handled by:

```text
ConsumerEmailChangeConfirmationController
```

The frontend uses the following routes:

```text
GET|POST /verification-adresse-email
Route names:
- app_consumer_email_change_confirmation
- app_consumer_email_change_confirmation_submit
```

The confirmation process is deliberately split into two HTTP requests.

**GET request**

When the user opens the confirmation link, the frontend:

1. Reads the expected query parameters. A missing or non-scalar parameter is treated as empty.
2. Checks that all confirmation parameters are present. This is only a presence check: the signature is validated by the API.
3. Renders the confirmation page.
4. Does not call the backend API.

The GET request must not execute the confirmation operation.

This separation prevents email security scanners and link preview services from triggering the email address change simply by opening the link.

The page carries the signed link in its hidden fields. It is sent with `Referrer-Policy: no-referrer` and `Cache-Control: no-store`, so that the link is neither cached nor leaked through the `Referer` header.

**POST request**

The user must explicitly submit the confirmation form.

The frontend:

1. Retrieves the confirmation parameters submitted by the form.
2. Checks that all parameters are present and that the CSRF token is valid; otherwise it redirects to the invalid-link page.
3. Calls `ConsumerEmailChangeConfirmationService`, which forwards the parameters to the API and returns a business result (`EmailChangeConfirmationResult`).
4. Closes the authenticated session when the change is confirmed.
5. Redirects the browser to the page matching the result.

The confirmation service sends the request to:

```text
POST /api/users/confirm-email-change
```

The signed confirmation parameters are forwarded unchanged. The frontend does not validate the signature itself.

**API response handling**

| API response | Result | Frontend behavior |
|---|---|---|
| `204 No Content` | `Confirmed` | Redirect to the confirmation success page. |
| `400`, `404`, `410`, `422` | `Invalid` | Redirect to the invalid or expired link page. |
| Any other status, or a transport failure | `Failed` | Redirect to the generic error page. |

The controller never handles HTTP responses: it only maps a result to a page.

The service logs the HTTP status code of an unexpected response and the class of a transport exception. It never logs the exception message, because it can contain the signed URL.

The frontend must not display a success state unless the API has confirmed that the operation succeeded.

**Session after a confirmed change**

A logged-in consumer's session is no longer usable once the address has changed: the user must log in again with the new address. When the change is confirmed in a browser where a consumer is logged in, the controller clears the security token and invalidates the session, then adds a flash message asking the user to log in again. The message is added after the invalidation, because invalidating the session would clear it.

The link only identifies the account whose address changes. The session is closed whenever any consumer is logged in, without comparing the two: someone who confirms another account's link in a browser where they are logged in is simply logged out.

**Dedicated result pages**

The frontend uses separate Twig templates for the confirmation outcomes:

```text
templates/consumer/account/email/
    change_confirmation.html.twig
    change_confirmation_completed.html.twig
    change_confirmation_invalid.html.twig
    change_confirmation_error.html.twig
```

These pages provide distinct feedback for:

- Successful confirmation.
- Invalid, incomplete, expired or already used confirmation links.
- Unexpected errors or unavailable backend services.

**Post/Redirect/Get**

The confirmation POST action always redirects to a GET route after processing the request.

This follows the Post/Redirect/Get pattern and avoids rendering a response directly from a submitted form.

It also prevents accidental form resubmission when the user refreshes the result page.

**Public Host header**

The frontend uses two backend URL configuration values for different purposes:

- `API_BACK_URL`: internal backend address reachable from the frontend PHP container.
- `API_BACK_PUBLIC_HOST`: public backend host used when forwarding signed confirmation requests.

For confirmation requests, the frontend sends the configured public host in the HTTP `Host` header.

This ensures that the backend receives the expected host context when validating a signed URL.

This header is applied to the relevant confirmation request only. It must not be added globally to every API request.

---

## Account Verification

The frontend provides a verification page for newly registered consumer accounts.

The verification page is handled by:

```text
ConsumerVerificationController
```

Frontend route:

```text
/verification-compte
```

The verification URL contains the parameters required by the backend API.

### Verification page

When the user opens the verification link, the frontend:

1. Reads the query parameters.
2. Displays the verification page.
3. Provides an explicit confirmation action.

The confirmation action is submitted through a POST request protected by a CSRF token.

This explicit action avoids triggering account verification simply because an email security scanner automatically opens the link.

### API request

When the user confirms the action, the frontend forwards the request to:

```text
POST /api/consumers/activate
```

The frontend forwards the required confirmation parameters and uses the configured `API_BACK_PUBLIC_HOST` value in the `Host` header.

The frontend then displays the result returned by the API.

The backend's verification implementation is documented in the backend application's `TECHNICAL.md`.

---

## Forms and Validation

Symfony Forms are used to handle browser form submissions.

Form types define:

- Form fields.
- Field types.
- Labels.
- Required fields.
- Frontend validation constraints.
- Data mapping to frontend models.

Frontend models represent the data collected by the interface. They must not be confused with backend Doctrine entities.

### Validation responsibilities

Frontend validation improves usability by detecting incomplete or incorrectly formatted input before sending a request.

The backend remains responsible for enforcing business constraints.

When the backend returns validation violations, the frontend should map them to the corresponding form fields.

### Translation

User-facing form labels and validation messages should use Symfony's translation system.

Avoid hardcoded messages in controllers and form types when a translation key is appropriate.

---

## Error Handling and User Feedback

The frontend must provide understandable feedback without exposing internal implementation details.

### Form validation errors

When an API operation returns validation violations, the frontend should:

- Identify the relevant property path.
- Map the violation to the corresponding form field.
- Display the translated message.
- Preserve the submitted form data where appropriate.

### Authentication errors

- Invalid credentials: ask the user to check their login details.
- Expired or rejected session: explain that the user must sign in again.
- Forbidden access: display an access-denied message.

### Infrastructure errors

When the backend is unavailable or a transport error occurs, display a generic message explaining that the service is temporarily unavailable.

Technical details may be logged server-side when necessary, but must not be exposed to the user.

---

## Twig and Frontend Rendering

Twig is used to render the frontend pages.

Templates are organized by functional area to keep the application structure understandable.

Controllers should pass the data required by the template rather than embedding presentation logic in PHP.

### Template principles

- Keep templates focused on presentation.
- Reuse shared layouts and partials.
- Avoid duplicating markup.
- Keep business decisions out of Twig.
- Use Symfony translation keys for user-facing text.
- Keep forms consistent across the application.

---

## Stimulus and Frontend JavaScript

Stimulus is used to isolate frontend interactions.

JavaScript behavior should remain in dedicated Stimulus controllers rather than being embedded directly in Twig templates.

Use Stimulus when a user interaction requires browser-side behavior, such as:

- Showing or hiding a password.
- Managing dynamic form interactions.
- Providing immediate visual feedback.
- Enhancing form usability.

Frontend JavaScript must not be used to replace backend validation or security checks.

---

## AssetMapper

AssetMapper is used to manage frontend assets.

It provides asset management without requiring a separate JavaScript bundler for the application's current needs.

Assets are organized under the frontend asset directory and referenced through Symfony's asset system.

Compile assets when required:

```bash
php bin/console asset-map:compile
```

---

## Docker Development Environment

The frontend application runs in Docker Compose with separate Apache and PHP-FPM services.

Useful commands:

```bash
# Start the containers
docker compose up -d

# Display service status
docker compose ps

# Follow PHP logs
docker compose logs -f php

# Open a shell in the PHP container
docker compose exec php sh

# Inspect kernel.request listener order
docker compose exec php php bin/console debug:event-dispatcher kernel.request
```

The Compose service name is `php`. The container name may differ depending on the local environment.

Commands using `docker compose exec` must target the service name defined in the Compose configuration.

---

## Environment Configuration

The frontend uses environment variables to communicate with the backend.

### API_BACK_URL

The internal backend base URL used by the frontend PHP container.

Example:

```dotenv
API_BACK_URL=http://recettes_apache/api
```

This URL must be reachable from inside the frontend PHP container.

### API_BACK_PUBLIC_HOST

The public backend host used when forwarding signed confirmation requests.

Example:

```dotenv
API_BACK_PUBLIC_HOST=localhost:8088
```

It is used for the HTTP `Host` header on the relevant account activation and email change confirmation requests.

The internal API URL and public host serve different purposes and must not be confused.

---

## Troubleshooting

### JWT expiration does not redirect to login

Check:

- The JWT contains a numeric `exp` claim.
- `ApiUser` receives the expiration timestamp.
- `ExpiredJwtSubscriber` is registered as a service.
- The subscriber runs after the router and Security firewall listeners.
- `SessionExpirationHandler` is correctly configured.
- The login template renders the `warning` flash message.

Use a short token lifetime only for local testing, then restore the intended configuration.

### Authenticated API request returns 401

Check:

- The frontend sends the JWT in the `Authorization: Bearer` header.
- The authenticated request uses the expected token.
- `ApiService` handles the `401` response.
- `ApiUnauthorizedSubscriber` is registered.
- `SessionExpirationHandler` performs the session cleanup and redirect.

A `401` during login must remain distinct from a `401` on an authenticated API request.

### Backend API is unavailable

Check:

- The backend container or service is running.
- `API_BACK_URL` is reachable from the frontend PHP container.
- The endpoint path is correct.
- The frontend handles transport exceptions.
- The API response matches the expected contract.

### Confirmation link is rejected

Check:

- The confirmation URL contains the required parameters.
- `API_BACK_PUBLIC_HOST` matches the public backend host expected by the signed URL.
- The frontend forwards the expected `Host` header.
- The request is sent to the correct backend endpoint.
- The confirmation link has not expired or already been used.

### Listener execution order

Run:

```bash
php bin/console debug:event-dispatcher kernel.request
```

Confirm that the router and Security firewall listeners run before `ExpiredJwtSubscriber`.

Do not assume listener priorities remain unchanged after adding or updating bundles.

---

## Design Decisions

- **Frontend/backend separation:** the frontend handles presentation, browser forms and API communication. Backend business logic remains outside the frontend.
- **Centralized API communication:** `ApiService` handles HTTP communication with the backend.
- **Frontend-specific models:** form models represent user input without coupling the frontend to backend persistence entities.
- **Backend as security authority:** credentials and JWT signatures are validated by the backend.
- **Server-side token storage:** the JWT is kept in the Symfony session instead of being exposed to browser JavaScript.
- **Centralized expiration handling:** `ExpiredJwtSubscriber` detects locally expired JWTs and `ApiUnauthorizedSubscriber` handles rejected authenticated API requests.
- **Shared session cleanup:** `SessionExpirationHandler` centralizes session invalidation and redirection.
- **Explicit API payloads:** frontend services prepare API payloads explicitly to keep the API contract understandable and independent from form model implementation.
- **Separation of concerns:** controllers coordinate page flows, form types handle browser forms, frontend services communicate with the API, the authenticator handles login and event subscribers handle cross-cutting authentication behavior.
- **Explicit confirmation actions:** account activation and email address change confirmation require an explicit browser POST request rather than executing an operation when a confirmation link is opened.
- **Post/Redirect/Get:** state-changing confirmation forms redirect to dedicated GET result pages to prevent accidental resubmission and remain compatible with Turbo form handling.
- **Business results instead of HTTP responses:** `ConsumerEmailChangeConfirmationService` returns an `EmailChangeConfirmationResult`, so that the controller knows nothing about the HTTP protocol of the API.
- **Session closed after an email change:** the user logs in again with the new address.
- **Form errors rendered with 422:** a form submission that ends with an error is answered with HTTP `422`, so that Turbo displays it.