@if(!$issue->sent_at)
<div class="card"><h2>Review before sending</h2>
<p>Only your saved revision is used for tests and export.</p>
<form action="{{ $action('test') }}" method="post" class="rule">@csrf
<button :disabled="dirty" class="btn">Email a test to {{ auth()->user()->email }}</button>
</form>
@unless($issue->approved_at)
<form class="rule" method="post" action="{{ $action('approve') }}">@csrf
<input type="hidden" name="revision" value="{{ $issue->revision }}">
<label style="margin:0 0 12px"><input type="checkbox" name="reviewed" required> I reviewed the saved copy, pricing and links.</label>
<button class="btn primary" :disabled="dirty">Approve for export</button>
<p style="margin-top:10px">Approval unlocks HTML export. It does not email subscribers.</p>
</form>
@endunless
</div>
@endif
@if($issue->approved_at)
<div class="card"><h2>EmailOctopus</h2>
@if(!$issue->sent_at)
<p>Import the HTML in the custom editor. Use these exact campaign details and select only the newsletter list. Review the test in EmailOctopus before scheduling.</p>
<div class="rule"><small>Campaign name</small><div>{{ $issue->campaignName() }}</div>
<small>Subject</small><div>{{ $c['subject'] }}</div>
<small>Preview text</small><div>{{ $c['preheader'] }}</div></div>
<div class="row rule" x-show="!dirty"><a href="{{ $action('export') }}" class="btn primary">Download HTML</a>
<a class="link" target="_blank" rel="noopener" href="https://dashboard.emailoctopus.com/campaigns">Open EmailOctopus &nearr;</a></div>
@endif
<form class="rule" method="post" action="{{ $action('sync') }}">@csrf
<label>Campaign ID<input name="campaign_id" placeholder="Leave blank to find a matching campaign" value="{{ $issue->campaign_id ?: old('campaign_id') }}" @readonly($issue->sent_at)></label>
@if(!$issue->sent_at)<p style="margin-bottom:10px">After sending, verify the campaign to publish the issue in the archive and start daily report updates.</p>@endif
<button class="btn" :disabled="dirty">{{ $issue->sent_at?'Refresh reports':'Verify sent campaign & publish' }}</button>
</form>
</div>
@endif
@if($issue->report)
@php($stats=$issue->report['summary'])
<div class="card"><h2>Campaign performance</h2>
<p>Updated {{ $issue->synced_at->diffForHumans() }}</p>
@foreach(['sent'=>'Sent','opened.unique'=>'Unique opens','clicked.unique'=>'Unique clicks','bounced.hard'=>'Hard bounces','bounced.soft'=>'Soft bounces','unsubscribed'=>'Unsubscribes','complained'=>'Complaints'] as $field=>$label)
<div class="row spread rule">{{ $label }} <strong>{{ number_format(data_get($stats,$field,0)) }}</strong></div>
@endforeach
<h2 class="rule">Link clicks</h2>
@foreach($issue->report['links'] as $link)
<div class="rule" style="overflow-wrap:anywhere">{{ parse_url($link['url'],PHP_URL_PATH) }}<p>{{ $link['clicked_unique'] }} unique · {{ $link['clicked_total'] }} total</p></div>
@endforeach
</div>
@endif
