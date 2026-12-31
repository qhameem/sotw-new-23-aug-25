<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\NewsletterIssue;
use App\Services\EmailOctopusCampaigns;
use App\Services\WeeklyNewsletter;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class NewsletterIssueController extends Controller
{
    public function index()
    {
        return view('admin.newsletters.index', ['issues' => NewsletterIssue::latest('week')->paginate(15)]);
    }

    public function store(Request $request, WeeklyNewsletter $generator)
    {
        $data = $request->validate(['week' => 'required|date_format:Y-m-d']);

        return to_route('admin.newsletters.edit', $generator->generate(Carbon::parse($data['week'])));
    }

    public function edit(NewsletterIssue $issue)
    {
        return view('admin.newsletters.edit', compact('issue'));
    }

    public function update(Request $request, NewsletterIssue $issue)
    {
        $slug = Rule::in(array_keys($issue->candidates));
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:110', 'not_regex:/[\r\n]/'],
            'preheader' => 'required|string|max:175', 'heading' => 'required|string|max:100',
            'intro' => 'required|string|max:600', 'picks' => 'required|array|list|min:1|max:5',
            'picks.*' => 'array:slug,blurb', 'picks.*.slug' => ['required', 'string', 'distinct', $slug],
            'picks.*.blurb' => 'required|string|max:600', 'alternative' => ['required', 'string', $slug],
            'comparison' => 'nullable|string|max:400', 'tip' => 'nullable|string|max:400',
            'closing' => 'required|string|max:400',
        ]);
        $this->change($request, $issue, ['content' => $data, 'approved_by' => null, 'approved_at' => null]);

        return back()->with('notice', 'Draft saved. Review the updated preview before approval.');
    }

    private function change(Request $request, NewsletterIssue $issue, array $values): void
    {
        $request->validate(['revision' => 'required|integer']);
        $issue->getConnection()->transaction(function () use ($issue, $request, $values) {
            $locked = NewsletterIssue::lockForUpdate()->findOrFail($issue->id);
            abort_if($locked->sent_at || $locked->revision !== $request->integer('revision'), 409, 'Issue changed or sent. Reload before editing.');
            $locked->update($values + ['revision' => $locked->revision + 1]);
        });
    }

    public function approve(Request $request, NewsletterIssue $issue)
    {
        abort_if($issue->approved_at, 409);
        $request->validate(['reviewed' => 'accepted']);
        if (collect($issue->content['picks'])->contains(fn ($pick) => blank($pick['blurb']))) {
            throw ValidationException::withMessages(['picks' => 'Write a description for every pick.']);
        }
        $this->change($request, $issue, ['approved_by' => $request->user()->id, 'approved_at' => now()]);

        return back()->with('notice', 'Approved for export. Nothing was sent.');
    }

    public function preview(NewsletterIssue $issue)
    {
        return response($issue->html())->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex');
    }

    public function test(Request $request, NewsletterIssue $issue)
    {
        $user = $request->user();
        if (! in_array(config('mail.mailers.'.config('mail.default').'.transport'), ['smtp', 'ses', 'postmark', 'resend', 'mailgun'], true)) {
            return back()->withErrors(['test' => 'Configure an outgoing mail transport to send a test.']);
        }
        try {
            $sent = Mail::html($issue->html('test'), fn ($m) => $m->to($user->email)->subject('[Preview] '.$issue->content['subject']));
        } catch (\Symfony\Component\Mailer\Exception\TransportExceptionInterface $e) {
            report($e);

            return back()->withErrors(['test' => 'The mail transport could not confirm acceptance. Check the delivery logs before retrying.']);
        }

        return $sent ? back()->with('notice', 'Test submitted to '.$user->email) : back()->withErrors(['test' => 'Test not sent.']);
    }

    public function export(NewsletterIssue $issue)
    {
        abort_unless($issue->approved_at && ! $issue->sent_at, 403);

        return response($issue->html('export'))->header('Content-Disposition', 'attachment; filename="sotw-'.$issue->week->toDateString().'.html"')->header('Cache-Control', 'private, no-store');
    }

    public function sync(Request $request, NewsletterIssue $issue, EmailOctopusCampaigns $campaigns)
    {
        abort_unless($issue->approved_at, 403);
        $data = $request->validate(['campaign_id' => ['nullable', 'uuid']]);
        try {
            $campaigns->sync($issue, $data['campaign_id'] ?? null);
        } catch (\Illuminate\Http\Client\HttpClientException|\UnexpectedValueException $e) {
            return back()->withErrors(['campaign_id' => 'Could not load reports. Check the campaign ID, API key and report availability.']);
        }

        return back()->with('notice', 'Sent campaign verified. Archive and reports updated.');
    }

    public function archive()
    {
        return view('newsletter.archive', ['issues' => NewsletterIssue::whereNotNull('sent_at')->latest('sent_at')->paginate(12)]);
    }

    public function published(NewsletterIssue $issue)
    {
        abort_unless($issue->sent_at, 404);

        return view('newsletter.published', compact('issue'));
    }
}
