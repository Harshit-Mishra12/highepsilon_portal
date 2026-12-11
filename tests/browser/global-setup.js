import { execFileSync } from 'node:child_process';

// Rebuilds the isolated Admin test database so every run starts from a known schema.
export default async function globalSetup() {
  execFileSync('php', ['artisan', 'migrate:fresh', '--force'], { cwd: '../../portal/admin', env: { ...process.env, APP_ENV: 'testing' }, stdio: 'inherit' });
}
