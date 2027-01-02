<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class SignupSurveyController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $data = $request->validate([
            'action' => 'required|in:answer,skip',
            'source_id' => 'exclude_if:action,skip|required|integer',
            'detail' => 'nullable|string|max:150',
        ]);

        $source = null;
        if ($data['action'] === 'answer') {
            $source = DB::table('signup_sources')->where('active', true)->find($data['source_id']);
            if (! $source) {
                throw ValidationException::withMessages(['source_id' => 'Choose another option or skip.']);
            }
        }

        $saved = DB::table('signup_surveys')->where('user_id', $request->user()->id)
            ->whereNotNull('shown_at')->whereNull('completed_at')->update([
                'completed_at' => now(),
                'source_id' => $source?->id,
                'source_label' => $source?->label,
                'detail' => $source?->is_other ? ($data['detail'] ?? null) : null,
            ]);
        abort_unless($saved, 409);

        return response()->noContent();
    }
}
