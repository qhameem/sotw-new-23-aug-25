@php($surveyPreview = $surveyPreview ?? false)
@if ($surveyPreview || $surveyOptions->isNotEmpty())
<dialog id="signup-survey" aria-labelledby="signup-question" @if ($surveyPreview) open @endif>
    @if ($surveyPreview)
        <form method="dialog">
    @else
        <form method="post" action="{{ route('signup-survey.store') }}">
        @csrf
    @endif
        <p class="created"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/></svg> Account created</p>
        <h2 id="signup-question" @unless ($surveyPreview) tabindex="-1" autofocus @endunless>How did you hear about us?</h2>
        <p class="survey-note">Your answer helps us reach more people like you.</p>
        <div class="sources" role="radiogroup" aria-labelledby="signup-question">
            @foreach ($surveyOptions as $option)
                <label data-domain="{{ $option->domain ?? '' }}" @if ($option->is_other) class="other" @endif>
                    <input type="radio" name="source_id" value="{{ $option->id }}">
                    <i aria-hidden="true"></i>
                    <span>{{ $option->label }}</span>
                </label>
            @endforeach
        </div>
        <input hidden disabled type="text" name="detail" aria-label="Other source" placeholder="Where did you find us?" maxlength="150">
        <div class="actions">
            <button type="button">Skip for now</button>
            <p role="alert"></p>
            <button type="submit" disabled>Continue <span aria-hidden="true">→</span></button>
        </div>
    </form>
</dialog>
<style>
#signup-survey{margin:auto;width:min(600px,95vw);max-height:92dvh;padding:0;border:1px solid #e6e6e6;border-radius:16px;background:white;color:#1b1b1b;font:14px/1.25 system-ui,sans-serif;container-type:inline-size;overflow:auto;overscroll-behavior:contain}
#signup-survey::backdrop{background:rgb(15 23 42 / .38)}
#signup-survey form{padding:clamp(16px,4.7cqi,28px)}
#signup-survey .created{display:flex;width:fit-content;align-items:center;gap:8px;border-radius:20px;background:#dff2e0;color:#006b0f !important;padding:4px 11px;font-size:13px}
#signup-survey h2{color:#1b1b1b !important;font:750 22px/1.2 system-ui;letter-spacing:-.75px;margin:16px 0 6px}
#signup-survey h2:focus{outline:none}
#signup-survey .survey-note{color:#666 !important;margin:0 0 22px}
#signup-survey .sources{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px}
#signup-survey label,#signup-survey input[type=text],#signup-survey button[type=submit]{border:1px solid #ccc;border-radius:8px;background:white;color:inherit}
#signup-survey label{position:relative;display:flex;align-items:center;gap:10px;padding:8px clamp(9px,2.7cqi,16px);min-height:44px;cursor:pointer;overflow-wrap:anywhere;line-height:1.18}
#signup-survey label:hover{background:#f7f7f7;border-color:#888}
#signup-survey label:has(:checked){border-color:#222;box-shadow:inset 0 0 0 1px #222;background:#f1f1f1}
#signup-survey label:has(:focus-visible){outline:2px solid #2563eb;outline-offset:2px}
#signup-survey input[type=radio]{position:absolute;opacity:0;width:1px;height:1px}
#signup-survey i{display:grid;place-items:center;flex:0 0 18px;color:#666 !important;font:600 14px system-ui}
#signup-survey i :is(img,svg){width:18px;height:18px;object-fit:contain}
#signup-survey i img{filter:grayscale(1) contrast(.9);opacity:.88}
#signup-survey input[type=text]{width:100%;margin-top:10px;font-size:16px;padding:10px}
#signup-survey .actions{display:flex;align-items:center;flex-wrap:wrap;gap:12px;margin-top:30px}
#signup-survey button{min-height:44px;font-size:14px}
#signup-survey button[type=button]{text-decoration:underline;text-underline-offset:3px;color:#666 !important;margin-right:auto}
#signup-survey button[type=submit]{padding:8px 16px;font-weight:550}
#signup-survey button[type=submit]:enabled{background:#1b1b1b;color:white;border-color:#1b1b1b}
#signup-survey button:disabled{opacity:1;cursor:not-allowed}
#signup-survey [role=alert]{color:#b91c1c !important;font-size:13px}
#signup-survey [role=alert]:empty{display:none}
#signup-survey form:not(:has(:checked)) [role=alert]:empty{display:block}
#signup-survey form:not(:has(:checked)) [role=alert]:empty::before{content:"Pick one, or skip"}
@container (max-width:510px){
    #signup-survey .sources{grid-template-columns:repeat(2,minmax(0,1fr))}
    #signup-survey .actions{margin-top:16px;gap:6px}
    #signup-survey [role=alert]{order:-1;flex-basis:100%;text-align:right}
}
@container (max-width:340px){#signup-survey .sources{grid-template-columns:1fr}}
</style>
<script>
(() => {
    const dialog = document.getElementById('signup-survey');
    const form = dialog.querySelector('form');
    const detail = form.elements.detail;
    const next = form.querySelector('[type=submit]');
    const error = form.querySelector('[role=alert]');
    let saving = false;

    const domains = new Map(Object.entries({
        ...@js(\App\Support\SignupSurvey::sourceDomains($surveyOptions)),
        'google or other search': 'google.com', 'google or search': 'google.com',
        'chatgpt or other ai': 'chatgpt.com', 'x (twitter)': 'x.com', twitter: 'x.com',
        startupbar: 'startupbar.co', 'startup bar': 'startupbar.co', 'hacker news': 'news.ycombinator.com',
        'y combinator': 'ycombinator.com', 'dev.to': 'dev.to', 'google search': 'google.com',
    }));
    const paths = {
        'friend or colleague': 'M2 21v-2a5 5 0 0 1 5-5h4a5 5 0 0 1 5 5v2 M9 3a4 4 0 1 0 0 8 4 4 0 1 0 0-8 M16 3a4 4 0 0 1 0 8 M18 14q4 1 4 6',
        'blog or newsletter': 'M3 4h15v15q0 2 2 2H5q-2 0-2-2z M18 8h4v11q0 2-2 2 M7 8h7 M7 12h7 M7 16h4',
        'software directory': 'M2 5h16 M2 11h6 M2 17h4 M14 10a5 5 0 1 0 0 10 5 5 0 1 0 0-10 M18 19l4 3',
        other: 'M4 12h.1 M12 12h.1 M20 12h.1',
    };
    function updateIcon(label) {
        const icon = label.querySelector('i');
        const name = label.querySelector('span').textContent.trim().toLowerCase();
        const override = label.dataset.domain.toLowerCase();
        const key = label.classList.contains('other') ? 'other' : name;
        const path = !override && Object.hasOwn(paths, key) && paths[key];
        const host = override || domains.get(name) || (name.includes('.') ? name.replace(/^https?:\/\//, '').split('/')[0] : name.replace(/[^a-z0-9]/g, '') + '.com');
        const identity = path || host;
        if (icon.dataset.identity === identity) return;
        icon.dataset.identity = identity;
        if (path) {
            icon.innerHTML = `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="${key === 'other' ? 4 : 2.2}" stroke-linecap="round" stroke-linejoin="round"><path d="${path}"/></svg>`;
            return;
        }
        icon.textContent = Array.from(name)[0]?.toUpperCase() || '';
        if (!/^(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,63}$/.test(host)) return;
        const image = new Image(32, 32);
        image.alt = '';
        image.referrerPolicy = 'no-referrer';
        image.onload = () => {
            if (icon.dataset.identity === identity) icon.replaceChildren(image);
        };
        image.src = 'https://www.google.com/s2/favicons?sz=64&domain=' + encodeURIComponent(host);
    }
    const renderIcons = () => form.querySelectorAll('.sources label').forEach(updateIcon);
    @if ($surveyPreview)
        let iconTimer;
        dialog.addEventListener('sources-updated', () => {
            clearTimeout(iconTimer);
            iconTimer = setTimeout(renderIcons, 350);
        });
    @else
        renderIcons();
    @endif


    form.addEventListener('change', () => {
        error.textContent = '';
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
