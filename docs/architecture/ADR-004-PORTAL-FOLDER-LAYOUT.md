# ADR-004 — `portal/` folder groups Admin and the user panel

Date: 9 December 2026. Decision by the user. Supplements ADR-001 and ADR-003; they remain in force.

- `admin/`, `website/`, `packages/platform/` and the private `storage/` moved under `portal/`. All stay in one git repository, so a shared-package change and the apps that use it ship in one commit. Composer path repositories (`../packages/platform`) are unchanged because the three folders moved together.
- `mobile/` stays outside `portal/` as an independent project that only calls the REST API; it can later be split into its own repo without touching `portal/`.
- Admin and the user panel still run by separate commands (`tools/run-admin.ps1`, `tools/run-web.ps1`) and are still separate Laravel apps (separate keys, cookies, routes). Admin is the single backend.
- Older documents (ADR-001/003, milestone plans, evidence) still say `admin/` and `website/`; read them as `portal/admin/` and `portal/website/`.
