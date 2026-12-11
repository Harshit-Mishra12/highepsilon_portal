<?php

namespace HighEpsilon\Platform\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class NoticeController extends Controller
{
    public function index(Request $request)
    {
        $notices = DB::table('platform_notices')->where('user_id', $request->user()->id)->orderByDesc('id')->paginate(30);

        return view('platform::notices', compact('notices'));
    }

    public function open(Request $request, int $id)
    {
        $notice = DB::table('platform_notices')->where(['id' => $id, 'user_id' => $request->user()->id])->first();
        abort_unless($notice, 404);
        DB::table('platform_notices')->where('id', $id)->whereNull('read_at')->update(['read_at' => now()]);

        // Only relative in-app paths are followed.
        return redirect(str_starts_with((string) $notice->url, '/') && ! str_starts_with((string) $notice->url, '//') ? $notice->url : '/notifications');
    }

    public function readAll(Request $request)
    {
        DB::table('platform_notices')->where('user_id', $request->user()->id)->whereNull('read_at')->update(['read_at' => now()]);

        return back()->with('status', 'All notifications marked as read.');
    }
}
