# Optional React Admin SPA

React is not part of the default HR System delivery because the primary deployment target is shared hosting/cPanel with no Node.js build step. The current UI should remain PHP view partials, Bootstrap CDN, and vanilla JavaScript.

## When React Becomes Reasonable

Consider a separate React admin SPA only if the deployment target changes to VPS, container, or managed platform hosting where these are acceptable:

- Node.js build pipeline.
- Asset compilation during CI/CD.
- API-first backend surface.
- Static asset hosting for compiled bundles.
- More frontend test infrastructure.

## Recommended Shape

- Keep PHP MVC as the server-rendered default.
- Add JSON endpoints under a versioned API namespace.
- Build React as an optional admin surface, not a replacement installer dependency.
- Keep employee self-service and installer usable without React.
- Use the same RBAC permissions and CSRF/session model or move API auth to a deliberate token/OIDC design.

## Avoid For Shared Hosting

- Do not require `npm install` on cPanel.
- Do not require a build step for installation.
- Do not ship large client bundles for basic HR forms and tables.
