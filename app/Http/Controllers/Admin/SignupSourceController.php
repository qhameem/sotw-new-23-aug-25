<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SignupSourceController extends Controller
{
    public function index(Request $request): View
    {
        $sources = DB::table('signup_sources')->orderBy('is_other')->orderBy('position')->orderBy('id')->get();
        $request->validate(['source' => ['nullable', 'string', Rule::in($sources->pluck('id')->push('skipped'))]]);
        $shown = DB::table('signup_surveys')->whereNotNull('shown_at')->count();
        $completed = DB::table('signup_surveys')->whereNotNull('completed_at');
        $skipped = (clone $completed)->whereNull('source_id')->count();
        $counts = DB::table('signup_surveys')->whereNotNull('source_id')->groupBy('source_id')
            ->selectRaw('source_id, count(*) as total')->pluck('total', 'source_id');
        $answered = $counts->sum();
        $responses = $completed->join('users', 'users.id', '=', 'signup_surveys.user_id')
            ->select('signup_surveys.*', 'users.name', 'users.email')
            ->when($request->source === 'skipped', fn ($q) => $q->whereNull('source_id'))
            ->when($request->integer('source'), fn ($q, $id) => $q->where('source_id', $id))
            ->orderByDesc('completed_at')->orderByDesc('signup_surveys.id')->paginate(25)->withQueryString();

        return view('admin.signup-sources', compact('shown', 'skipped', 'counts', 'answered', 'sources', 'responses'));
    }

    public function save(Request $request, ?int $source = null): RedirectResponse
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:60', Rule::unique('signup_sources')->ignore($source)],
            'domain' => ['nullable', 'string', 'max:253', 'regex:/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\\.)+[a-z]{2,63}$/i'],
            'position' => 'required|integer|min:0|max:99999',
            'active' => 'required|boolean',
        ], ['domain.regex' => 'Enter a domain like example.com without a path or protocol.']);

        if ($source === null) {
            DB::table('signup_sources')->insert($data);
        } else {
            abort_unless(DB::table('signup_sources')->where('id', $source)->exists(), 404);
            DB::table('signup_sources')->where('id', $source)->update($data);
        }

        return back()->with('status', 'Signup option saved.');
    }
}
