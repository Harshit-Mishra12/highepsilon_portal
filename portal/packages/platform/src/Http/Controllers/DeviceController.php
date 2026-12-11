<?php

namespace HighEpsilon\Platform\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** PUSH-01: register and revoke the caller's phone or browser push token. A token moves to whoever registers it last (shared devices). */
class DeviceController extends Controller
{
    public function register(Request $request)
    {
        $data = $request->validate(['token' => 'required|string|min:8|max:512', 'platform' => 'required|in:android,ios,web', 'app_version' => 'nullable|string|max:30']);
        $now = now();
        DB::table('device_tokens')->upsert([[
            'user_id' => $request->user()->id, 'personal_access_token_id' => $request->user()->currentAccessToken()?->id ?? null, 'platform' => $data['platform'], 'token' => $data['token'],
            'app_version' => $data['app_version'] ?? null, 'last_seen_at' => $now, 'revoked_at' => null, 'created_at' => $now, 'updated_at' => $now,
        ]], ['token'], ['user_id', 'personal_access_token_id', 'platform', 'app_version', 'last_seen_at', 'revoked_at', 'updated_at']);

        return response()->json(['registered' => true], 201);
    }

    public function revoke(Request $request)
    {
        $data = $request->validate(['token' => 'required|string|max:512']);
        $n = DB::table('device_tokens')->where(['user_id' => $request->user()->id, 'token' => $data['token']])->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);

        return response()->json(['revoked' => $n > 0]);
    }
}
