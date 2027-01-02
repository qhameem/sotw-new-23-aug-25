<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Socialite\Facades\Socialite;
use Spatie\Permission\Models\Role;

function surveyGoogleLogin(string $email): User
{
    $profile = (new \Laravel\Socialite\Two\User)->map(['id' => 'survey-test', 'email' => $email, 'name' => 'Example']);
    Socialite::shouldReceive('driver->user')->once()->andReturn($profile);
    test()->withSession(['url.intended' => '/about'])->get(route('auth.google.callback'))->assertRedirect('/about');

    return User::whereEmail($email)->firstOrFail();
}

it('shows the survey once, saves first visit and protects the original answer', function () {
    $this->withHeaders(['Accept' => 'text/html', 'Referer' => 'https://example.org/private?a=b'])
        ->get('/register?utm_source=launch')->assertOk();
    $user = surveyGoogleLogin('survey@example.org');
    $this->get(route('about'))->assertOk()->assertSee('id="signup-survey"', false)->assertSee('ChatGPT or other AI');
    $this->get(route('about'))->assertDontSee('id="signup-survey"', false);
    $other = DB::table('signup_sources')->where('is_other', true)->value('id');
    $this->postJson('/signup-survey', ['action' => 'answer', 'source_id' => $other, 'detail' => 'Local event'])->assertNoContent();
    $this->postJson('/signup-survey', ['action' => 'skip'])->assertConflict();
    $this->assertDatabaseHas('signup_surveys', ['user_id' => $user->id, 'detail' => 'Local event']);
    $admin = User::factory()->create();
    $admin->assignRole(Role::findOrCreate('admin'));
    $this->actingAs($admin)->get('/admin/signup-sources')->assertOk()->assertSee('Local event')
        ->assertSee('example.org')->assertDontSee('private?a=b')->assertSee('utm_source: launch')->assertSee('100%')->assertSee($user->email);
});

it('allows only admins to manage options and rejects hidden choices', function () {
    $this->get('/admin/signup-sources')->assertRedirect(route('login'));
    $user = User::factory()->create();
    $this->actingAs($user)->get('/admin/signup-sources')->assertForbidden();
    $this->post('/admin/signup-sources')->assertForbidden();
    $admin = User::factory()->create();
    $admin->assignRole(Role::findOrCreate('admin'));
    $data = ['label' => 'Conference', 'position' => 1, 'active' => 1];
    $this->actingAs($admin)->post('/admin/signup-sources', $data)->assertRedirect();
    $id = DB::table('signup_sources')->where('label', 'Conference')->value('id');
    $this->patch('/admin/signup-sources/'.$id, ['active' => 0] + $data)->assertRedirect();
    auth()->logout();
    $user = surveyGoogleLogin('survey@example.org');
    $this->get(route('about'))->assertOk()->assertDontSee('Conference');
    $this->postJson('/signup-survey', ['action' => 'answer', 'source_id' => $id])->assertUnprocessable();
    $this->postJson('/signup-survey', ['action' => 'skip'])->assertNoContent();
    $this->actingAs($admin)->get('/admin/signup-sources?source=skipped')->assertOk()->assertSee($user->email)->assertSee('0%');
});

it('excludes existing accounts', function () {
    $user = User::factory()->create()->fresh();
    surveyGoogleLogin($user->email);
    $this->get(route('about'))->assertDontSee('id="signup-survey"', false);
    $this->postJson('/signup-survey', ['action' => 'skip'])->assertConflict();
});

it('renders an isolated preview without enrolling admins or posting answers', function () {
    $admin = User::factory()->create();
    $admin->assignRole(Role::findOrCreate('admin'));
    DB::table('signup_sources')->update(['active' => false]);
    $this->actingAs($admin)->get('/admin/signup-sources')->assertOk()
        ->assertSee('Live preview')->assertSee('method="dialog"', false)
        ->assertSee('No visible options')->assertDontSee('action="'.route('signup-survey.store').'"', false);
    $this->assertDatabaseCount('signup_surveys', 0);
});

it('matches published domains and validates optional icon overrides', function () {
    $admin = User::factory()->create();
    $admin->assignRole(Role::findOrCreate('admin'));
    $this->actingAs($admin);
    $data = ['label' => 'Example Tool', 'position' => 4, 'active' => 1];
    $this->postJson('/admin/signup-sources', $data + ['domain' => 'invalid/path'])
        ->assertJsonValidationErrors('domain');
    $this->post('/admin/signup-sources', $data)->assertRedirect();
    App\Models\Product::factory()->create([
        'name' => 'Example Tool', 'link' => 'https://example.org/docs', 'approved' => true, 'is_published' => true,
    ]);
    $this->get('/admin/signup-sources')->assertOk()->assertSee('example.org')->assertSee('How did you hear about us?');
    $id = DB::table('signup_sources')->where('label', 'Example Tool')->value('id');
    $this->patch('/admin/signup-sources/'.$id, $data + ['domain' => 'brand.example.org'])->assertRedirect();
    $this->get('/admin/signup-sources')->assertOk()->assertSee('data-domain="brand.example.org"', false);
});
