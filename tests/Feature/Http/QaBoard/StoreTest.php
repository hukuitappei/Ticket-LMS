<?php

declare(strict_types=1);

namespace Tests\Feature\Http\QaBoard;

use App\Enums\QaThreadStatus;
use App\Models\Certification;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class StoreTest extends TestCase
{
    use QaBoardTestHelpers;
    use RefreshDatabase;

    public function test_student_can_open_create_form_with_published_certifications(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        Certification::factory()->published()->create(['name' => '公開中の資格']);
        Certification::factory()->draft()->create(['name' => '下書きの資格']);

        $this->actingAs($student)->get(route('qa-board.create'))
            ->assertOk()
            ->assertViewIs('qa-thread.create')
            ->assertSee('公開中の資格')
            ->assertDontSee('下書きの資格');
    }

    public function test_student_can_post_thread_even_without_enrollment(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $certification = Certification::factory()->published()->create();

        $response = $this->actingAs($student)->post(route('qa-board.store'), [
            'certification_id' => $certification->id,
            'title' => '質問のタイトル',
            'body' => "質問の本文\n2 行目",
        ]);

        $thread = QaThread::query()->sole();
        $response->assertRedirect(route('qa-board.show', $thread));
        $response->assertSessionHas('success', '質問を投稿しました。');
        $this->assertSame($student->id, $thread->user_id);
        $this->assertSame($certification->id, $thread->certification_id);
        $this->assertSame(QaThreadStatus::Open, $thread->status);
        $this->assertNull($thread->resolved_at);
    }

    public function test_coach_cannot_create_or_post(): void
    {
        $coach = User::factory()->coach()->create();
        $certification = Certification::factory()->published()->create();
        $this->assignCoach($certification, $coach);

        $this->actingAs($coach)->get(route('qa-board.create'))->assertForbidden();
        $this->actingAs($coach)->post(route('qa-board.store'), [
            'certification_id' => $certification->id,
            'title' => 'コーチの質問',
            'body' => '本文',
        ])->assertForbidden();

        $this->assertDatabaseCount('qa_threads', 0);
    }

    public function test_required_fields_and_lengths(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $certification = Certification::factory()->published()->create();

        $this->actingAs($student)->post(route('qa-board.store'), [])
            ->assertSessionHasErrors(['certification_id', 'title', 'body']);

        $this->actingAs($student)->post(route('qa-board.store'), [
            'certification_id' => $certification->id,
            'title' => Str::repeat('あ', 201),
            'body' => Str::repeat('い', 5001),
        ])->assertSessionHasErrors(['title', 'body']);

        $this->actingAs($student)->post(route('qa-board.store'), [
            'certification_id' => $certification->id,
            'title' => Str::repeat('あ', 200),
            'body' => Str::repeat('い', 5000),
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseCount('qa_threads', 1);
    }

    public function test_unpublished_or_unknown_certification_is_rejected(): void
    {
        $student = User::factory()->student()->inProgress()->create();

        foreach ([Certification::factory()->draft()->create()->id, Certification::factory()->archived()->create()->id, (string) Str::ulid()] as $id) {
            $this->actingAs($student)->post(route('qa-board.store'), [
                'certification_id' => $id,
                'title' => 'タイトル',
                'body' => '本文',
            ])->assertSessionHasErrors('certification_id');
        }

        $this->assertDatabaseCount('qa_threads', 0);
    }

    public function test_graduated_student_cannot_post(): void
    {
        $graduated = User::factory()->student()->graduated()->create();
        $certification = Certification::factory()->published()->create();

        $this->actingAs($graduated)->post(route('qa-board.store'), [
            'certification_id' => $certification->id,
            'title' => 'タイトル',
            'body' => '本文',
        ])->assertForbidden();
    }
}
