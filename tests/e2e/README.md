# Privaro Cookie Consent Banner E2E Tests

This directory contains Playwright end-to-end tests for the Privaro Cookie Consent Banner plugin.

## Setup

1. Install dependencies:
   ```bash
   cd tests/e2e
   npm install
   ```

2. Configure environment variables. Create a `.env` file in this directory or set them in your environment:
   ```env
   WP_BASE_URL=http://localhost:8000
   WP_ADMIN_USER=admin
   WP_ADMIN_PASS=password
   ```

## Running Tests

To run all tests:
```bash
npm test
```

To run a specific test file:
```bash
npx playwright test specs/admin.spec.ts
```

To run in headed mode:
```bash
npx playwright test --headed
```

## Scenarios Covered

### Admin
- All 7 settings tabs load correctly.
- Changing banner title and saving.
- Banner preview iframe content and CSS.
- Integration toggles persistence.
- Tools toggles persistence.

### Frontend

Use an EU opt-in site with Statistics and Marketing enabled. To include the disabled-logging regression, turn off consent logging under Tools and run `WP_CONSENT_LOGGING=off npm test -- specs/frontend.spec.ts`.

- First visit and startup with an unrelated malformed cookie.
- Accept and reject choices across visits.
- Statistics-only and marketing-only choices via a menu link.
- Logging cookie cleanup and request suppression when logging is off.
- Revocation and redisplay of the banner.
