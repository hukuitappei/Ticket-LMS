<?php

declare(strict_types=1);

namespace App\Exceptions\QaBoard;

use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * 回答が付いている質問スレッドを、投稿者が削除しようとしたときの例外(HTTP 409)。
 * 画面から送ったときは Handler の共通処理で直前の画面に戻し、Flash error で理由を出す。
 */
final class QaThreadHasRepliesException extends ConflictHttpException
{
    public function __construct()
    {
        parent::__construct('回答が付いているスレッドは削除できません。');
    }
}
