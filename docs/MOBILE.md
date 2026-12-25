# Android integration boundary

With API access enabled, GET /api/v1/me uses the current authenticated session after any required MFA. A successful response includes only id, name, employee_id (nullable), timezone and license_allows_changes. The last field describes licensing only. Server-side role and feature checks continue to apply. The endpoint ignores identity parameters, disables caching and returns JSON with HTTP 401 for a missing session. Disabled API access returns 404.

The current mobile experience is the responsive web application. For a future native client add a user-specific sign-in and revocation flow before shipping. Never bundle an organisation integration token or the licensing key in an APK. The existing employee, attendance and leave feeds are administrator-authorised integrations and have wider scope.
