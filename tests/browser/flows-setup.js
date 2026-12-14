import { execFileSync } from 'node:child_process';

// Fresh test database with the synthetic demo cast; every demo account gets one throwaway test password.
export default async function setup() {
  const env = { ...process.env, APP_ENV: 'testing', PAYMENTS_DRIVER: 'simulated', MEET_DRIVER: 'none', MAIL_MAILER: 'array', BROADCAST_CONNECTION: 'log', QUEUE_CONNECTION: 'sync' };
  const artisan = (...args) => execFileSync('php', ['-d', 'variables_order=EGPCS', 'artisan', ...args], { cwd: '../../portal/admin', env, stdio: 'inherit' });
  artisan('migrate:fresh', '--force');
  artisan('platform:demo-data');
  artisan('tinker', "--execute=DB::table('users')->update(['password' => Hash::make('FlowTest12345')]);");
}
