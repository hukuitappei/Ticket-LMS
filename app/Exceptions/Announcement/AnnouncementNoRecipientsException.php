<?php

declare(strict_types=1);

namespace App\Exceptions\Announcement;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * お知らせの配信対象に当てはまる受講生が 1 人もいないときの例外(HTTP 422)。
 *
 * 画面から送ったときは、入力したタイトル・本文を残したまま作成画面に戻し、Flash error で理由を出す
 * (Handler の共通処理は入力を残さないので、ここで個別に render する)。
 */
final class AnnouncementNoRecipientsException extends UnprocessableEntityHttpException
{
    public function __construct()
    {
        parent::__construct('配信対象に当てはまる受講中の受講生がいないため、配信しませんでした。');
    }

    public function render(Request $request): ?RedirectResponse
    {
        if ($request->expectsJson()) {
            return null;
        }

        return redirect()->back()->withInput()->with('error', $this->getMessage());
    }
}
