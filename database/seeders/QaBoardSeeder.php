<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\CertificationStatus;
use App\Enums\QaThreadStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Certification;
use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * 質問掲示板(S-B-01)のデモデータシーダー。
 *
 * - 公開中の資格ごとに 7 件ずつスレッドを入れ、未解決(未回答 / 回答あり)と解決済を混ぜる。
 *   合計が 1 ページ(20 件)を超えるので、ページネーションも確認できる。
 * - 回答数(0 件 / 1〜4 件)と作成日時(0〜60 日前)をばらつかせる。
 * - 固定の受講生(student@)が投稿したスレッドを資格ごとに 1 件以上入れ、編集・削除・解決の動線を確認できるようにする。
 *   そのうち 1 件は回答 0 件(削除できる)、1 件は回答あり(削除ボタンが出ない)にする。
 * - 回答者は、その資格の担当コーチ(固定アカウント)と他の受講生。
 * - 下書き・アーカイブの資格にも 1 件ずつ入れ、管理者モデレーションだけに出ることを確認できるようにする。
 *
 * 依存: UserSeeder → CertificationSeeder(担当割当)の後に走る前提。
 */
final class QaBoardSeeder extends Seeder
{
    private const THREADS_PER_CERTIFICATION = 7;

    /** @var array<int, array{0: string, 1: string}> */
    private const TOPICS = [
        ['過去問の解説の「よって」の部分が理解できません', "解説の 3 行目で急に結論になっていて、途中の考え方が分かりません。\nどの公式を使っているのか教えてください。"],
        ['用語の違いがあいまいです', "似た用語が 2 つ出てきて、どちらを答えればいいか毎回迷います。\n見分け方のコツがあれば知りたいです。"],
        ['計算問題で毎回時間切れになります', "1 問に 5 分以上かかってしまいます。\n解く順番や、省略してよい計算があれば教えてください。"],
        ['模試の正答率が 50% から伸びません', "教材は一通り読み終わりました。\n次に何をすれば点数が上がるか、おすすめの勉強法を知りたいです。"],
        ['教材の図の読み方が分かりません', "セクションの図で、矢印の向きが何を表しているのか分かりませんでした。\n図の見方を教えてください。"],
        ['暗記と理解のバランスについて', "全部を理解しようとすると時間が足りません。\n暗記で済ませてよい範囲はどこまでですか。"],
        ['午後(記述)問題の書き方', "答えは合っているのに部分点しかもらえませんでした。\n記述で気をつけるポイントを教えてください。"],
        ['試験直前の 1 週間の過ごし方', "試験まで 1 週間です。\n新しい範囲に手を出すべきか、復習に絞るべきか迷っています。"],
    ];

    /** @var array<int, string> */
    private const REPLIES = [
        'その部分は前のセクションの公式をそのまま使っています。教材の該当ページをもう一度見てみてください。',
        '私も同じところでつまずきました。具体的な数字を入れて手で計算してみると分かりやすかったです。',
        'よくある質問です。まずは用語の定義を自分の言葉で書き出してみましょう。違いがはっきりします。',
        '時間配分は「解ける問題から先に」が基本です。迷った問題は印を付けて後回しにしましょう。',
        '模試の間違えた問題だけを集めて、もう一度解き直すのがおすすめです。',
        '補足です。公式を覚えるより、なぜそうなるかを一度だけ図に描いておくと忘れにくいです。',
    ];

    public function run(): void
    {
        $fixedStudent = User::query()->where('email', 'student@certify-lms.test')->first();
        $students = User::query()
            ->where('role', UserRole::Student)
            ->where('status', UserStatus::InProgress)
            ->where('email', '!=', 'student@certify-lms.test')
            ->get();

        if ($fixedStudent === null || $students->isEmpty()) {
            $this->command?->warn('QaBoardSeeder: 受講生が存在しません。スキップします。');

            return;
        }

        $certifications = Certification::query()->with('coaches')->orderBy('created_at')->get();
        $sequence = 0;

        foreach ($certifications as $certification) {
            if ($certification->status !== CertificationStatus::Published) {
                // 公開停止中の資格は 1 件だけ(管理者モデレーションでだけ見える)
                $this->createThread($certification, $students->random(), $sequence++, 1, false, $students);

                continue;
            }

            for ($i = 0; $i < self::THREADS_PER_CERTIFICATION; $i++) {
                // 先頭 2 件は固定受講生の投稿(1 件目は回答なし、2 件目は回答あり)
                $author = $i < 2 ? $fixedStudent : $students->random();
                $replyCount = match (true) {
                    $i === 0 => 0,
                    $i === 1 => 2,
                    default => [0, 1, 2, 3, 4][$sequence % 5],
                };
                // 回答があるもののうち 3 件に 1 件を解決済にする
                $resolved = $replyCount > 0 && $sequence % 3 === 0;

                $this->createThread($certification, $author, $sequence++, $replyCount, $resolved, $students);
            }
        }
    }

    /**
     * @param Collection<int, User> $students
     */
    private function createThread(
        Certification $certification,
        User $author,
        int $sequence,
        int $replyCount,
        bool $resolved,
        Collection $students,
    ): void {
        [$title, $body] = self::TOPICS[$sequence % count(self::TOPICS)];
        $createdAt = Carbon::now()->subDays(($sequence * 7) % 60)->subHours($sequence % 24);

        $thread = QaThread::factory()
            ->forCertification($certification)
            ->byUser($author)
            ->create([
                'title' => $title,
                'body' => $body,
                'status' => QaThreadStatus::Open,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ]);

        $responders = $certification->coaches->concat($students->where('id', '!=', $author->id)->take(3))->values();
        $lastAt = $createdAt;

        for ($r = 0; $r < $replyCount && $responders->isNotEmpty(); $r++) {
            $lastAt = $lastAt->copy()->addHours(3 + $r * 5);

            QaReply::factory()
                ->forThread($thread)
                ->byUser($responders[($sequence + $r) % $responders->count()])
                ->create([
                    'body' => self::REPLIES[($sequence + $r) % count(self::REPLIES)],
                    'created_at' => $lastAt,
                    'updated_at' => $lastAt,
                ]);
        }

        // 最終更新日時をデモ用の日時のままにするため、自動のタイムスタンプ更新を止める
        $thread->timestamps = false;
        $thread->forceFill([
            'status' => $resolved ? QaThreadStatus::Resolved : QaThreadStatus::Open,
            'resolved_at' => $resolved ? $lastAt->copy()->addHour() : null,
            'updated_at' => $resolved ? $lastAt->copy()->addHour() : $lastAt,
        ])->save();
    }
}
