# Mobile — release and operations

## 1. Mobile release steps

1. Bundle identifiers, app names, icons, privacy strings (`app.json` already declares camera and when-in-use location text).
2. EAS profiles: development (dev client), preview (internal testers), production (stores) — REL-01.
3. Signing credentials held in EAS or the owner's accounts; never committed.
4. Store listings, privacy policy, data-safety (Google) and privacy nutrition (Apple) forms — REL-04. Re-check current Apple App Review Guidelines and Google Play Payments policy at submission time; do not assume an external checkout route is allowed for every product or surface.
5. Phased rollout, crash reporting, minimum-version gate (API-07).
6. Submission and review times are external; track outcomes honestly and do not claim publication before it happens.


## 2. Environments and configuration

| Environment | API URL | Build | Status |
| --- | --- | --- | --- |
| Local | `http://127.0.0.1:8002/api/v1` (via `adb reverse`) | Expo Go | In use |
| Staging | Set by `EXPO_PUBLIC_API_URL` at build time | EAS preview | Not started (OPS-01) |
| Production | Set by `EXPO_PUBLIC_API_URL` at build time | EAS production | Not started (OI-13) |

No secrets in the app bundle; the API URL is the only per-environment value.

## 3. Versioning and compatibility

Semantic app version plus build number per store. The backend keeps older app versions working within the supported window (API-06); the minimum-version gate (API-07) lets the backend ask users to update. Record the API version each app release requires in the release notes.

## 4. Rollback

A store release cannot be recalled instantly: roll back by halting the phased rollout, shipping a fix build, and keeping the backend compatible with the previous version. Use staged rollout percentages for production.

## 5. Update rule

Update this file and [STATUS.md](STATUS.md) when a build profile, account, store step or environment changes.
