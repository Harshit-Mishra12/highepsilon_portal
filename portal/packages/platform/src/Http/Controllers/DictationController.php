<?php

namespace HighEpsilon\Platform\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** PL-03 / M2-AC-31: anonymous record of which browser, platform and language combinations dictation actually worked on. No audio, transcript or user id is stored. */
class DictationController extends Controller
{
    public const OUTCOMES = ['started', 'inserted', 'unsupported', 'permission_denied', 'service_denied', 'network', 'no_speech', 'language_unsupported', 'no_microphone', 'other'];

    public function report(Request $request)
    {
        $data = $request->validate(['outcome' => 'required|in:'.implode(',', self::OUTCOMES), 'language' => 'required|in:en-IN,hi-IN', 'mode' => 'required|in:normal,hinglish']);
        $agent = (string) $request->userAgent();
        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge', str_contains($agent, 'OPR/') => 'Opera', str_contains($agent, 'Firefox/') => 'Firefox',
            str_contains($agent, 'Chrome/') => 'Chrome', str_contains($agent, 'Safari/') => 'Safari', default => 'Other',
        };
        $platform = match (true) {
            str_contains($agent, 'Android') => 'Android', str_contains($agent, 'iPhone') || str_contains($agent, 'iPad') => 'iOS', str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Mac OS') => 'macOS', str_contains($agent, 'Linux') => 'Linux', default => 'Other',
        };
        DB::table('dictation_reports')->insert($data + ['browser' => $browser, 'platform' => $platform, 'created_at' => now()]);

        return response()->json(['ok' => true]);
    }
}
