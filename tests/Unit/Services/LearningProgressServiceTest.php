<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Models\Certification;
use App\Models\Chapter;
use App\Models\Enrollment;
use App\Models\Part;
use App\Models\Section;
use App\Models\SectionProgress;
use App\Services\LearningProgressService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * LearningProgressService(学習進捗の集計)の検証。
 *
 * 教材の構成(公開中のみ):
 *   Part A ─ Chapter A1 ─ Section a1-1, a1-2
 *          └ Chapter A2 ─ Section a2-1
 *   Part B ─ Chapter B1 ─ Section b1-1
 * 非公開(下書き)の Part / Chapter / Section は、総数にも完了数にも数えない。
 */
class LearningProgressServiceTest extends TestCase
{
    use RefreshDatabase;

    private Certification $certification;

    /** @var array<string, Section> */
    private array $sections = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->certification = Certification::factory()->published()->create();

        $partA = Part::factory()->published()->forCertification($this->certification)->create();
        $partB = Part::factory()->published()->forCertification($this->certification)->create();
        $chapterA1 = Chapter::factory()->published()->forPart($partA)->create();
        $chapterA2 = Chapter::factory()->published()->forPart($partA)->create();
        $chapterB1 = Chapter::factory()->published()->forPart($partB)->create();

        $this->sections = [
            'a1-1' => Section::factory()->published()->forChapter($chapterA1)->create(),
            'a1-2' => Section::factory()->published()->forChapter($chapterA1)->create(),
            'a2-1' => Section::factory()->published()->forChapter($chapterA2)->create(),
            'b1-1' => Section::factory()->published()->forChapter($chapterB1)->create(),
        ];

        // 数えない教材: 公開中の Chapter 配下の下書き Section / 下書き Chapter / 下書き Part
        Section::factory()->draft()->forChapter($chapterA1)->create();
        $draftChapter = Chapter::factory()->draft()->forPart($partA)->create();
        Section::factory()->published()->forChapter($draftChapter)->create();
        $draftPart = Part::factory()->draft()->forCertification($this->certification)->create();
        $chapterInDraftPart = Chapter::factory()->published()->forPart($draftPart)->create();
        Section::factory()->published()->forChapter($chapterInDraftPart)->create();
    }

    private function enrollmentWithRead(string ...$sectionKeys): Enrollment
    {
        $enrollment = Enrollment::factory()->for($this->certification)->learning()->create();
        foreach ($sectionKeys as $key) {
            SectionProgress::factory()->forEnrollment($enrollment)->forSection($this->sections[$key])->create();
        }

        return $enrollment;
    }

    public function test_summarize_counts_only_published_contents_when_nothing_is_read(): void
    {
        $summary = app(LearningProgressService::class)->summarize($this->enrollmentWithRead());

        $this->assertSame([0, 4, 0.0], [$summary->sectionsCompleted, $summary->sectionsTotal, $summary->sectionCompletionRatio]);
        $this->assertSame([0, 3, 0.0], [$summary->chaptersCompleted, $summary->chaptersTotal, $summary->chapterCompletionRatio]);
        $this->assertSame([0, 2, 0.0], [$summary->partsCompleted, $summary->partsTotal, $summary->partCompletionRatio]);
        $this->assertSame(0.0, $summary->overallCompletionRatio);
    }

    public function test_summarize_completes_chapter_and_part_only_when_all_published_sections_are_read(): void
    {
        // A1 は 2 つとも読了(完了)、A2 は未読(Part A は未完了)、B1 は読了(Chapter B1 も Part B も完了)
        $summary = app(LearningProgressService::class)->summarize($this->enrollmentWithRead('a1-1', 'a1-2', 'b1-1'));

        $this->assertSame([3, 4, 0.75], [$summary->sectionsCompleted, $summary->sectionsTotal, $summary->sectionCompletionRatio]);
        $this->assertSame([2, 3, 0.6667], [$summary->chaptersCompleted, $summary->chaptersTotal, $summary->chapterCompletionRatio]);
        $this->assertSame([1, 2, 0.5], [$summary->partsCompleted, $summary->partsTotal, $summary->partCompletionRatio]);
        // 全体の完了率は Section 単位
        $this->assertSame(0.75, $summary->overallCompletionRatio);
    }

    public function test_summarize_ignores_other_enrollments_progress(): void
    {
        $this->enrollmentWithRead('a1-1', 'a1-2', 'a2-1', 'b1-1'); // 別の受講登録は全部読了

        $summary = app(LearningProgressService::class)->summarize($this->enrollmentWithRead('a2-1'));

        $this->assertSame(1, $summary->sectionsCompleted);
        $this->assertSame(1, $summary->chaptersCompleted);
        $this->assertSame(0, $summary->partsCompleted);
    }

    public function test_summarize_returns_zero_ratios_when_certification_has_no_contents(): void
    {
        $enrollment = Enrollment::factory()->for(Certification::factory()->published())->learning()->create();

        $summary = app(LearningProgressService::class)->summarize($enrollment);

        $this->assertSame([0, 0, 0.0], [$summary->sectionsCompleted, $summary->sectionsTotal, $summary->overallCompletionRatio]);
        $this->assertSame([0, 0.0], [$summary->chaptersTotal, $summary->chapterCompletionRatio]);
        $this->assertSame([0, 0.0], [$summary->partsTotal, $summary->partCompletionRatio]);
    }

    public function test_section_completion_ratios_returns_ratio_per_enrollment(): void
    {
        $half = $this->enrollmentWithRead('a1-1', 'b1-1');
        $none = $this->enrollmentWithRead();
        $noContents = Enrollment::factory()->for(Certification::factory()->published())->learning()->create();

        $ratios = app(LearningProgressService::class)->sectionCompletionRatios(collect([$half, $none, $noContents]));

        $this->assertSame([
            $half->id => 0.5,
            $none->id => 0.0,
            $noContents->id => 0.0,
        ], $ratios);
    }

    public function test_section_completion_ratios_matches_summarize(): void
    {
        $enrollment = $this->enrollmentWithRead('a1-1', 'a1-2', 'b1-1');
        $service = app(LearningProgressService::class);

        $this->assertSame(
            $service->summarize($enrollment)->sectionCompletionRatio,
            $service->sectionCompletionRatios(collect([$enrollment]))[$enrollment->id],
        );
    }

    public function test_section_completion_ratios_returns_empty_array_for_no_enrollments(): void
    {
        $this->assertSame([], app(LearningProgressService::class)->sectionCompletionRatios(collect()));
    }
}
