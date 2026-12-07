<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Announcement;

use App\Models\Certification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * `GET /admin/announcements/create`(配信フォーム)の検証。
 *
 * - admin だけが開ける
 * - 対象資格のセレクトは公開状態を問わずすべての資格、対象受講生のセレクトは受講中の受講生だけ
 */
class CreateTest extends TestCase
{
    use RefreshDatabase;

    public function test_coach_and_student_are_forbidden(): void
    {
        $coach = User::factory()->coach()->inProgress()->create();
        $student = User::factory()->student()->inProgress()->create();

        $this->actingAs($coach)->get(route('admin.announcements.create'))->assertForbidden();
        $this->actingAs($student)->get(route('admin.announcements.create'))->assertForbidden();
    }

    public function test_admin_sees_form_with_all_certifications_and_in_progress_students(): void
    {
        $admin = User::factory()->admin()->inProgress()->create();
        Certification::factory()->published()->create(['name' => '公開中の資格']);
        Certification::factory()->draft()->create(['name' => '下書きの資格']);
        Certification::factory()->archived()->create(['name' => 'アーカイブの資格']);
        User::factory()->student()->inProgress()->create(['name' => '受講中の受講生']);
        User::factory()->student()->graduated()->create(['name' => '卒業した受講生']);
        User::factory()->student()->withdrawn()->create(['name' => '退会した受講生']);
        User::factory()->coach()->inProgress()->create(['name' => 'コーチ']);

        $response = $this->actingAs($admin)->get(route('admin.announcements.create'));

        $response->assertOk();
        $response->assertViewIs('announcement.management.create');
        $response->assertSee('公開中の資格');
        $response->assertSee('下書きの資格');
        $response->assertSee('アーカイブの資格');
        $response->assertSee('受講中の受講生');
        $response->assertDontSee('卒業した受講生');
        $response->assertDontSee('退会した受講生');
        $this->assertCount(3, $response->viewData('certifications'));
        $this->assertSame(['受講中の受講生'], $response->viewData('students')->pluck('name')->all());
    }
}
