# Running the apps (separate commands)

One shared backend, three independent clients. Each command runs in its own terminal and can be started or stopped without the others.

| What | Command (from repo root) | URL |
| --- | --- | --- |
| Admin panel + shared backend API | `powershell -File tools/run-admin.ps1` | http://127.0.0.1:8002/login , API `/api/v1` |
| User panel (Lawyer, Client, Law firm) | `powershell -File tools/run-web.ps1` | http://127.0.0.1:8000/ |
| Mobile app (Expo) | `powershell -File tools/run-mobile.ps1 -Android` | Expo on 8091 |
| Queue worker / scheduler (optional) | `powershell -File tools/run-worker.ps1 -Mode queue` or `-Mode schedule` | — |
| All of the above in windows | `powershell -File tools/run-all.ps1 [-Mobile]` | — |

- The backend (`portal/admin/`) owns the database, migrations, queues, scheduler, Reverb and the REST API. The website (`portal/website/`) has no database and only calls `BACKEND_API_URL`; the scripts set it from `-ApiPort` (default 8002), so the Website always needs the Admin command running first.
- Mobile reads `EXPO_PUBLIC_API_URL` (set by the script). `-Android` also runs `adb reverse` so the emulator reaches the host. For a physical phone use `-ApiUrl http://<pc-lan-ip>:8002/api/v1` and start Admin with `-Bind 0.0.0.0`.
- These use `php artisan serve`, so Laragon Apache (8080/8082) is optional. Both profiles use the same MySQL from `portal/admin/.env`.
- Migrations: `cd admin; php artisan migrate`. Never point tests at this database.

## Mobile is its own project

`mobile/` is an independent Expo app with its own `package.json`, dependencies and run command. It shares no code or runtime with `portal/admin/` or `portal/website/` and talks only to the REST API (`API_URL` in `mobile/src/api.ts`, from `EXPO_PUBLIC_API_URL`). It never connects to the database and does not need the Website running. To use it against any backend (local, staging, production) change only that URL, for example `tools/run-mobile.ps1 -ApiUrl https://api.example.com/api/v1`.
