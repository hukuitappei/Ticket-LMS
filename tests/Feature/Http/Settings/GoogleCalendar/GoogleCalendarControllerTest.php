<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Settings\GoogleCalendar;

use App\Exceptions\GoogleCalendar\GoogleCalendarException;
use App\Models\GoogleCalendarCredential;
use App\Models\User;
use App\Services\Contracts\GoogleCalendarClientContract;
use App\UseCases\GoogleCalendar\RedirectAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * Google カレンダー連携の画面操作（連携の開始 / Google からの戻り / 解除）の検証。
 * Google との通信は GoogleCalendarClientContract を差し替えて、実際には行わない。
 *
 * - 連携の開始: state をセッションに保存して同意画面へ送る。戻り先はサイト内のパスだけを受け付ける
 * - 戻り: state が一致したときだけ連携を保存する（不一致・セッションなしは 403）。交換の失敗・同意画面でのキャンセルは保存しない
 * - 解除: Google 側の許可を取り消して連携を削除する（取り消しに失敗しても削除する）
 * - コーチ以外は 403。面談設定タブに連携状態が出る
 */
class GoogleCalendarControllerTest extends TestCase
{
    use RefreshDatabase;

    private User $coach;

    protected function setUp(): void
    {
        parent::setUp();

        $this->coach = User::factory()->coach()->inProgress()->create();
    }

    public function test_connect_saves_state_in_session_and_redirects_to_google(): void
    {
        $this->mock(GoogleCalendarClientContract::class, function (MockInterface $mock) {
            $mock->shouldReceive('authorizationUrl')->once()
                ->withArgs(fn (string $state) => strlen($state) === 40)
                ->andReturn('https://accounts.google.com/o/oauth2/auth?fake=1');
        });

        $response = $this->actingAs($this->coach)
            ->get(route('settings.google-calendar.redirect', ['redirect_path' => '/settings/availability']));

        $response->assertRedirect('https://accounts.google.com/o/oauth2/auth?fake=1');
        $saved = session(RedirectAction::SESSION_KEY);
        $this->assertSame(40, strlen($saved['state']));
        $this->assertSame('/settings/availability', $saved['redirect_path']);
    }

    public function test_connect_ignores_redirect_path_to_external_site(): void
    {
        $this->mock(GoogleCalendarClientContract::class, function (MockInterface $mock) {
            $mock->shouldReceive('authorizationUrl')->andReturn('https://accounts.google.com/o/oauth2/auth');
        });

        foreach (['//evil.example.com', 'https://evil.example.com', '/\\evil.example.com'] as $path) {
            $this->actingAs($this->coach)
                ->get(route('settings.google-calendar.redirect', ['redirect_path' => $path]));

            $this->assertSame(RedirectAction::DEFAULT_REDIRECT_PATH, session(RedirectAction::SESSION_KEY)['redirect_path'], $path);
        }
    }

    public function test_callback_with_matching_state_saves_credential(): void
    {
        $this->mock(GoogleCalendarClientContract::class, function (MockInterface $mock) {
            $mock->shouldReceive('exchangeCode')->once()->with('auth-code')->andReturn([
                'access_token' => 'access-1',
                'refresh_token' => 'refresh-1',
                'expires_at' => now()->addHour(),
                'calendar_id' => 'coach@gmail.com',
            ]);
        });

        $response = $this->actingAs($this->coach)
            ->withSession([RedirectAction::SESSION_KEY => ['state' => 'valid-state', 'redirect_path' => '/settings/availability']])
            ->get(route('settings.google-calendar.callback', ['state' => 'valid-state', 'code' => 'auth-code']));

        $response->assertRedirect('/settings/availability');
        $response->assertSessionHas('success', 'Googleカレンダーと連携しました。');
        $this->assertDatabaseHas('google_calendar_credentials', [
            'user_id' => $this->coach->id,
            'calendar_id' => 'coach@gmail.com',
            'access_token' => 'access-1',
            'refresh_token' => 'refresh-1',
        ]);
        // state は一度きり
        $this->assertNull(session(RedirectAction::SESSION_KEY));
    }

    public function test_callback_overwrites_existing_credential_when_reconnecting(): void
    {
        GoogleCalendarCredential::factory()->forCoach($this->coach)->create(['calendar_id' => 'old@gmail.com']);
        $this->mock(GoogleCalendarClientContract::class, function (MockInterface $mock) {
            $mock->shouldReceive('exchangeCode')->andReturn([
                'access_token' => 'access-2',
                'refresh_token' => 'refresh-2',
                'expires_at' => now()->addHour(),
                'calendar_id' => 'new@gmail.com',
            ]);
        });

        $this->actingAs($this->coach)
            ->withSession([RedirectAction::SESSION_KEY => ['state' => 'valid-state', 'redirect_path' => '/settings/availability']])
            ->get(route('settings.google-calendar.callback', ['state' => 'valid-state', 'code' => 'auth-code']));

        $this->assertSame(1, GoogleCalendarCredential::where('user_id', $this->coach->id)->count());
        $this->assertSame('new@gmail.com', $this->coach->fresh()->googleCredential->calendar_id);
    }

    public function test_callback_with_mismatched_state_is_forbidden(): void
    {
        $this->mock(GoogleCalendarClientContract::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('exchangeCode');
        });

        $response = $this->actingAs($this->coach)
            ->withSession([RedirectAction::SESSION_KEY => ['state' => 'valid-state', 'redirect_path' => '/settings/availability']])
            ->get(route('settings.google-calendar.callback', ['state' => 'forged-state', 'code' => 'auth-code']));

        $response->assertForbidden();
        $this->assertDatabaseCount('google_calendar_credentials', 0);
    }

    public function test_callback_without_started_connection_is_forbidden(): void
    {
        $this->mock(GoogleCalendarClientContract::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('exchangeCode');
        });

        $response = $this->actingAs($this->coach)
            ->get(route('settings.google-calendar.callback', ['state' => 'any-state', 'code' => 'auth-code']));

        $response->assertForbidden();
        $this->assertDatabaseCount('google_calendar_credentials', 0);
    }

    public function test_callback_shows_error_when_token_exchange_fails(): void
    {
        $this->mock(GoogleCalendarClientContract::class, function (MockInterface $mock) {
            $mock->shouldReceive('exchangeCode')->andThrow(new GoogleCalendarException('invalid_grant'));
        });

        $response = $this->actingAs($this->coach)
            ->withSession([RedirectAction::SESSION_KEY => ['state' => 'valid-state', 'redirect_path' => '/settings/availability']])
            ->get(route('settings.google-calendar.callback', ['state' => 'valid-state', 'code' => 'bad-code']));

        $response->assertRedirect(route('settings.availability.index'));
        $response->assertSessionHas('error', 'Googleカレンダーとの連携に失敗しました。時間をおいて再度お試しください。');
        $this->assertDatabaseCount('google_calendar_credentials', 0);
    }

    public function test_callback_when_coach_canceled_on_consent_screen(): void
    {
        $this->mock(GoogleCalendarClientContract::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('exchangeCode');
        });

        $response = $this->actingAs($this->coach)
            ->withSession([RedirectAction::SESSION_KEY => ['state' => 'valid-state', 'redirect_path' => '/settings/availability']])
            ->get(route('settings.google-calendar.callback', ['state' => 'valid-state', 'error' => 'access_denied']));

        $response->assertRedirect('/settings/availability');
        $response->assertSessionHas('info', 'Googleカレンダーとの連携を中止しました。');
        $this->assertDatabaseCount('google_calendar_credentials', 0);
    }

    public function test_destroy_revokes_and_deletes_credential(): void
    {
        GoogleCalendarCredential::factory()->forCoach($this->coach)->create();
        $this->mock(GoogleCalendarClientContract::class, function (MockInterface $mock) {
            $mock->shouldReceive('revoke')->once();
        });

        $response = $this->actingAs($this->coach)->delete(route('settings.google-calendar.destroy'));

        $response->assertRedirect(route('settings.availability.index'));
        $response->assertSessionHas('success', 'Googleカレンダーとの連携を解除しました。');
        $this->assertDatabaseMissing('google_calendar_credentials', ['user_id' => $this->coach->id]);
    }

    public function test_destroy_deletes_credential_even_when_revoke_fails(): void
    {
        GoogleCalendarCredential::factory()->forCoach($this->coach)->create();
        $this->mock(GoogleCalendarClientContract::class, function (MockInterface $mock) {
            $mock->shouldReceive('revoke')->andThrow(new GoogleCalendarException('network error'));
        });

        $this->actingAs($this->coach)->delete(route('settings.google-calendar.destroy'));

        $this->assertDatabaseMissing('google_calendar_credentials', ['user_id' => $this->coach->id]);
    }

    public function test_destroy_only_deletes_own_credential(): void
    {
        $otherCoach = User::factory()->coach()->inProgress()->create();
        GoogleCalendarCredential::factory()->forCoach($this->coach)->create();
        GoogleCalendarCredential::factory()->forCoach($otherCoach)->create();
        $this->mock(GoogleCalendarClientContract::class, function (MockInterface $mock) {
            $mock->shouldReceive('revoke');
        });

        $this->actingAs($this->coach)->delete(route('settings.google-calendar.destroy'));

        $this->assertDatabaseHas('google_calendar_credentials', ['user_id' => $otherCoach->id]);
    }

    public function test_non_coach_is_forbidden(): void
    {
        $this->mock(GoogleCalendarClientContract::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('authorizationUrl');
            $mock->shouldNotReceive('exchangeCode');
            $mock->shouldNotReceive('revoke');
        });

        foreach ([User::factory()->student()->inProgress()->create(), User::factory()->admin()->create()] as $user) {
            $this->actingAs($user)->get(route('settings.google-calendar.redirect'))->assertForbidden();
            $this->actingAs($user)->get(route('settings.google-calendar.callback', ['state' => 's', 'code' => 'c']))->assertForbidden();
            $this->actingAs($user)->delete(route('settings.google-calendar.destroy'))->assertForbidden();
        }
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('settings.google-calendar.redirect'))->assertRedirect(route('login'));
    }

    public function test_meeting_tab_shows_connection_state(): void
    {
        $this->actingAs($this->coach)->get(route('settings.availability.index'))
            ->assertOk()
            ->assertSee('Googleカレンダーと連携する');

        GoogleCalendarCredential::factory()->forCoach($this->coach)->create(['calendar_id' => 'coach@gmail.com']);

        // 1 回目の表示で読み込んだ「未連携」の状態がモデルに残らないよう、DB から読み直したコーチでログインする
        $this->actingAs($this->coach->fresh())->get(route('settings.availability.index'))
            ->assertOk()
            ->assertSee('coach@gmail.com')
            ->assertSee('連携を解除');
    }
}
