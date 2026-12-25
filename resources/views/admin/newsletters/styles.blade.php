@push('styles')
<style>
.nl{--line:#e1e4e8;max-width:1440px;margin:auto;padding:24px;font:14px/1.5 system-ui;color:#252933}
.nl *{box-sizing:border-box}.nl h2{font-size:18px;font-weight:680;letter-spacing:-.4px;margin:0 0 7px}.nl p,.nl small{color:#626a76}.nl small{font-size:12px}
.nl .card{background:white;border:1px solid var(--line);border-radius:14px;padding:20px;margin-bottom:16px;min-width:0}
.nl .row{display:flex;align-items:center;gap:12px;flex-wrap:wrap}.nl .spread{justify-content:space-between}.nl label{display:block;font-size:13px;font-weight:600;margin-top:14px}
.nl :is(input:not([type=checkbox]),textarea,select){display:block;background:white;font:14px/1.5 system-ui;color:#282b32;padding:10px 12px;border:1px solid #cfd4db;border-radius:8px;width:100%;margin:5px 0;min-width:0}
.nl textarea{resize:vertical}.nl select{padding-right:32px}.nl input[type=date]{width:auto}
.nl .btn{display:inline-flex;align-items:center;justify-content:center;color:#262a32;text-decoration:none;background:white;border-radius:8px;border:1px solid #dadde2;font:600 13px system-ui;padding:10px 14px;cursor:pointer}
.nl .primary{background:#cc321f;color:white;border-color:#cc321f}.nl .btn:hover{filter:brightness(.95)}.nl .btn:disabled{opacity:.55;cursor:default}
.nl .pill{background:#fef0e9;color:#983315;font-weight:600;border-radius:30px;padding:4px 10px;font-size:12px}
.nl .rule{border-top:1px solid var(--line);margin-top:18px;padding-top:16px}.nl .split{display:grid;grid-template-columns:minmax(310px, .85fr) minmax(390px, 1.15fr);gap:18px}
.nl .proof{position:sticky;top:84px;align-self:start;min-width:0}.nl iframe{display:block;background:white;height:68vh;border:1px solid var(--line);border-radius:8px;width:100%;max-width:100%;margin:15px auto 0}
.nl .note{background:#f0f9f5;color:#18593c;padding:14px;border-radius:8px;margin-bottom:15px}.nl .problem{color:#962b1a;background:#fff1ed}
.nl .link{font-weight:650;color:#b32b19;text-decoration:underline}.nl .save{position:sticky;bottom:0;background:#fff;padding:14px 0;border-top:1px solid var(--line)}
@media(max-width:1050px){.nl .split{grid-template-columns:1fr}.nl .proof{position:static}.nl{padding:12px}.nl .card{padding:15px}}
</style>
@endpush
@if(session('notice'))<div class="note" role="status">{{ session('notice') }}</div>@endif
@if($errors->any())<div class="note problem" role="alert">{{ $errors->first() }}</div>@endif
