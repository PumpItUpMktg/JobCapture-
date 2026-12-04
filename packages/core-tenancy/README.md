# pumpitup/core-tenancy

Shared rules for client companies, used by Job Capture and Launchpad:

- `Product` and `EntitlementStatus`: which Pump It Up products an account holds.
- `ClientRole` (Owner, Manager, Tech), `Permission` (the catalog) and `PermissionSet` (role defaults with a
  company's overrides applied).

Storage (the `entitlements` and `role_permissions` tables and their models) stays in each app, so each app keeps
its own migrations. This package has no database code.
