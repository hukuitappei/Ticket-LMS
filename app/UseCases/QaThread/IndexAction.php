<?php

declare(strict_types=1);

namespace App\UseCases\QaThread;

use App\Enums\UserRole;
use App\Models\Certification;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

/**
 * 質問掲示板の一覧(受講生・コーチ・管理者モデレーション共通)。
 *
 * - 見えるスレッドは QaThread::visibleTo で絞る(管理者は公開停止中の資格も含む全件)
 * - 投稿者・資格・回答数はまとめて取得し、件数が増えてもクエリ数が増えないようにする
 * - 新着順(作成日時の新しい順)で 20 件ずつ
 */
final class IndexAction
{
    private const PER_PAGE = 20;

    /**
     * @param array{status: string, certification_id: string, keyword: string} $filters
     *
     * @return array{threads: LengthAwarePaginator<int, QaThread>, certifications: Collection<int, Certification>}
     */
    public function __invoke(User $viewer, array $filters): array
    {
        $threads = QaThread::query()
            ->visibleTo($viewer)
            ->filter($filters)
            ->with(['user', 'certification'])
            ->withCount('replies')
            ->latest()
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return [
            'threads' => $threads,
            'certifications' => $this->filterCertifications($viewer),
        ];
    }

    /**
     * 絞り込みの資格チップ。見えるスレッドの範囲と同じ資格を出す。
     *
     * @return Collection<int, Certification>
     */
    private function filterCertifications(User $viewer): Collection
    {
        $query = Certification::query()->orderBy('name');

        return match ($viewer->role) {
            UserRole::Admin => $query->get(),
            UserRole::Coach => $query->published()->assignedTo($viewer)->get(),
            default => $query->published()->get(),
        };
    }
}
