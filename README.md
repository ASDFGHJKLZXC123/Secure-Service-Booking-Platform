# Secure Service Booking Platform

Cross-platform booking platform with staged delivery across customer, provider, and admin workflows.

- `mobile/`: Expo React Native app for customer, provider, and shared account flows
- `backend/`: Laravel API for authentication, roles, booking logic, and admin services

## Project structure

- `mobile/src/config`: frontend environment and API configuration
- `mobile/src/navigation`: route groups and navigation metadata
- `mobile/src/screens`: role-oriented placeholder screens for Stage 1
- `mobile/src/services`: backend API helpers
- `backend/app/Enums`: domain enums such as user roles
- `backend/app/Http/Controllers/Api`: API controllers
- `backend/config`: application configuration including roles
- `backend/routes`: web and API route definitions

## Branch workflow

- `main`: stable integration branch
- `develop`: active integration branch for upcoming work
- `feature/<name>`: isolated feature work
- `fix/<name>`: bug fixes

## Implemented stages

- Stage 1: project foundation, environment setup, roles, API connectivity
- Stage 2: authentication and profile management
- Stage 3: service categories, listings, providers, search, availability
- Stage 4: booking core, slot checks, history, reschedule and cancel
- Stage 5: provider workflow, request handling, calendar blocking, completion
- Stage 6: payment integration with Stripe-ready abstraction and payment history
- Stage 7: notifications, reminders, in-app notification lists
- Stage 8: reviews and ratings for completed bookings only
- Stage 9: admin dashboard, reporting, management, flagged issues
- Stage 10: test hardening, secure token storage, logging, CI, deployment guidance

## Local run commands

Both the backend and mobile app must be running at the same time. Use two separate terminal windows.

### Terminal 1 — Backend

```bash
./scripts/start-dev-mysql.sh
cd backend
php artisan serve --port=8001
```

The API health route is `GET /api/v1/health`. Verify it is running at:

```
http://127.0.0.1:8001/api/v1/health
```

### Terminal 2 — Mobile (iOS Simulator)

```bash
cd mobile
NODE_TLS_REJECT_UNAUTHORIZED=0 npx expo start --ios
```

> `NODE_TLS_REJECT_UNAUTHORIZED=0` is required because Node.js v23's built-in fetch (undici) does not trust the local CA used by `api.expo.dev`, while system tools like curl work fine. This flag is safe for local development only.

When prompted, press `y` to install Expo Go on the simulator. On subsequent runs Expo Go is already installed and the app opens immediately.

The mobile app calls `http://127.0.0.1:8001/api` by default. Set `EXPO_PUBLIC_API_BASE_URL` to override.

#### iOS Simulator commands (while Metro is running)

| Key | Action |
|-----|--------|
| `i` | Open iOS Simulator |
| `r` | Reload the app |
| `j` | Open debugger |
| `m` | Toggle menu |

## Quality and security

- Mobile auth tokens are stored with `expo-secure-store` and fall back to `AsyncStorage` only when secure storage is unavailable.
- API requests sanitize string input by trimming and stripping HTML tags before validation.
- Role-restricted routes are enforced with Laravel middleware and covered by feature tests.
- API requests include `X-Request-Id` and backend logs include request context for monitoring and debugging.
- Backend logging defaults are configured for `daily` file logs plus `stderr`.

## Testing

Run the backend suite:

```bash
cd backend
php artisan test
```

Run the frontend type check:

```bash
cd mobile
npx tsc --noEmit
```

Core flow coverage includes:

- register
- login
- browse services and providers
- create booking
- pay for booking
- manage booking state

## CI/CD

GitHub Actions workflow: [ci.yml](./.github/workflows/ci.yml)

- backend job installs PHP dependencies and runs `php artisan test` on SQLite
- mobile job installs npm dependencies and runs `npx tsc --noEmit`

## Deployment guidance

### Backend

- Deploy the Laravel API to a PHP 8.3 environment with MySQL 8+ or compatible managed MySQL.
- Set production env values: `APP_ENV=production`, `APP_DEBUG=false`, `LOG_CHANNEL=stack`, `LOG_STACK=daily,stderr`.
- Run `composer install --no-dev --optimize-autoloader`, `php artisan migrate --force`, and `php artisan config:cache`.
- Add `* * * * * php /path/to/artisan schedule:run >> /dev/null 2>&1` to cron. The scheduler runs `notifications:send-reminders` every 15 minutes automatically.
- Use HTTPS and a production mailer/payment secret configuration.

### Mobile

- Set `EXPO_PUBLIC_API_BASE_URL` to the deployed API URL.
- Build and run on emulator or real device with Expo tooling or EAS as needed.

### Current status

- Local backend test suite passes.
- Mobile TypeScript build passes.
- Deployment pipeline and environment guidance are prepared.
- Actual remote deployment was not performed from this workspace.
