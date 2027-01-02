@php($surveyPreview = $surveyPreview ?? false)
@if ($surveyPreview || $surveyOptions->isNotEmpty())
<dialog id="signup-survey" aria-labelledby="signup-question" @if ($surveyPreview) open @endif>
    @if ($surveyPreview)
        <form method="dialog">
    @else
        <form method="post" action="{{ route('signup-survey.store') }}">
        @csrf
    @endif
        <p class="created"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/></svg> Account created</p>
        <h2 id="signup-question">How did you find Software on the Web?</h2>
        <div class="sources" role="radiogroup" aria-labelledby="signup-question">
            @foreach ($surveyOptions as $option)
                <label @if ($option->is_other) class="other" @endif>
                    <input type="radio" name="source_id" value="{{ $option->id }}">
                    <span>{{ $option->label }}</span>
                </label>
            @endforeach
        </div>
        <input hidden disabled type="text" name="detail" aria-label="Other source" placeholder="Where did you find us?" maxlength="150">
        <p role="alert"></p>
        <div class="actions">
            <button type="button">Skip</button>
            <button type="submit" disabled>Continue</button>
        </div>
    </form>
</dialog>
<style>
#signup-survey{margin:auto;width:min(540px,95vw);max-height:92dvh;padding:clamp(16px,4vw,28px);border:1px solid #dde1e7;border-radius:18px;background:white;color:#111827;box-shadow:0 12px 36px #10182818;font:14px system-ui}
#signup-survey::backdrop{background:rgb(15 23 42 / .48)}
#signup-survey h2{font:700 23px/1.25 system-ui;letter-spacing:-.7px;margin:10px 0 20px}
#signup-survey .created{display:flex;align-items:center;gap:7px;font:500 13px system-ui;color:#087653}
#signup-survey .sources{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}
#signup-survey label,#signup-survey input[type=text]{border:1px solid #dde1e7;border-radius:9px;padding:10px;min-height:44px}
#signup-survey label{display:flex;align-items:center;gap:9px;font-weight:500;cursor:pointer;overflow-wrap:anywhere}
#signup-survey .other{grid-column:1/-1}
#signup-survey label:hover,#signup-survey label:has(:checked){background:#f3f4f6;border-color:#111827}
#signup-survey input[type=radio]{appearance:auto;accent-color:#111827;flex:none;margin:0}
#signup-survey input[type=text]{width:100%;margin-top:8px;font-size:16px}
#signup-survey .actions{display:flex;justify-content:space-between;margin-top:22px;align-items:center}
#signup-survey button{font:600 14px system-ui;padding:0 12px;height:44px;border-radius:8px}
#signup-survey button[type=submit]{background:#111827;color:white;padding:0 24px}
#signup-survey button:disabled{opacity:.45}
#signup-survey [role=alert]{color:#b91c1c}
@media(max-width:480px){#signup-survey .sources{grid-template-columns:1fr}}
</style>
<script>
(() => {
    const dialog = document.getElementById('signup-survey');
    const form = dialog.querySelector('form');
    const detail = form.elements.detail;
    const next = form.querySelector('[type=submit]');
    const error = form.querySelector('[role=alert]');
    let saving = false;

    form.addEventListener('change', () => {
        detail.disabled = detail.hidden = !form.querySelector('.other input:checked');
        next.disabled = saving || !form.querySelector('input[type=radio]:checked');
    });

    @if ($surveyPreview)
        function resetPreview(event) {
            event.preventDefault();
            form.reset();
            form.dispatchEvent(new Event('change'));
        }
        form.addEventListener('submit', resetPreview);
        form.querySelector('[type=button]').addEventListener('click', resetPreview);
    @else
    async function save(action) {
        if (saving) return;
        saving = next.disabled = true;
        const data = new FormData(form);
        data.set('action', action);
        try {
            const response = await fetch(form.action, {
                method: 'POST', body: data, headers: {Accept: 'application/json'},
            });
            if (response.status === 204 || response.status === 409) {
                dialog.close();
                return;
            }
            error.textContent = response.status === 422 ? (await response.json()).message : 'Could not save. Try again or skip.';
        } catch {
            error.textContent = 'Could not save. Try again or skip.';
        } finally {
            saving = false;
            next.disabled = !form.querySelector('input[type=radio]:checked');
        }
    }

    function skip() {
        dialog.close();
        save('skip');
    }

    form.addEventListener('submit', event => {
        event.preventDefault();
        save('answer');
    });
    form.querySelector('[type=button]').addEventListener('click', skip);
    dialog.addEventListener('cancel', event => {
        event.preventDefault();
        skip();
    });
    dialog.showModal();
    @endif
})();
</script>
@endif
