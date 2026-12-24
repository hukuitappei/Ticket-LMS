# Certify LMS

マルチ資格対応の資格学習プラットフォームです。受講生は資格ごとの教材で学習し、演習問題・模擬試験で理解度を確かめながら、コーチの面談サポートを受けて資格取得を目指せます。

> プロジェクト構造・ドメインモデル・コードの読み進め方は [ONBOARDING.md](./ONBOARDING.md) を参照してください。

## 主な機能

| ロール | 機能 |
|---|---|
| 受講生（student） | 教材閲覧 / 演習問題・苦手分野ドリル / 模擬試験（分野別ヒートマップ・合格可能性スコア）/ 面談予約 / チャット / 学習時間・進捗・ストリーク管理 / 修了証の受領 |
| コーチ（coach） | 教材・演習問題・模試の管理 / 担当受講生の進捗フォロー / 面談対応・面談メモ / チャット |
| 管理者（admin） | ユーザー招待・管理 / 資格・資格分類マスタ管理 / 資格へのコーチ割当 / 面談回数の付与 / 全体ダッシュボード |

## 動作環境

- Docker Desktop / Docker Compose
- 開発環境は Laravel Sail で構築します（PHP コンテナ・MySQL・Mailpit・phpMyAdmin を起動）

## 環境構築手順

### 1. リポジトリの clone

```bash
git clone <このリポジトリの URL>
cd <リポジトリ名>
```

### 2. 環境変数ファイルの作成

```bash
cp .env.example .env
```

`.env.example` は Sail 向けに設定済みのため、コピーするだけでローカル開発を始められます（外部サービス連携のキーは後述）。

### 3. 依存パッケージのインストール（初回のみ）

`vendor/` がまだ無いため、初回のみ Docker 経由で Composer を実行します。

```bash
docker run --rm \
    -u "$(id -u):$(id -g)" \
    -v "$(pwd):/var/www/html" \
    -w /var/www/html \
    laravelsail/php84-composer:latest \
    composer install --ignore-platform-reqs
```

### 4. Sail エイリアスの設定（推奨）

```bash
alias sail='./vendor/bin/sail'
```

以降のコマンドはこのエイリアス前提で記載します（未設定の場合は `./vendor/bin/sail` に読み替えてください）。

### 5. コンテナの起動

```bash
sail up -d
```

### 6. アプリケーションの初期化

```bash
sail artisan key:generate
sail artisan storage:link
sail artisan migrate:fresh --seed
```

`storage:link` は教材画像・プロフィール画像の配信に必要です。`migrate:fresh --seed` でテーブル作成とデモデータ投入が行われます（いつでも再実行してデータを初期状態に戻せます）。

### 7. フロントエンドのビルド

```bash
sail npm install
sail npm run build
```

Blade / CSS / JS を編集しながら開発する場合は、`build` の代わりに `sail npm run dev` を起動したままにしてください（Vite のホットリロードが効きます）。

### 8. キュー worker の起動

通知（チャット・Q&A 回答・面談の予約／キャンセル／リマインダー・管理者お知らせ）と招待メールは、キュー（DB の `jobs` テーブル）に積まれ、worker が送信します。別のターミナルで worker を起動したままにしてください。

```bash
sail artisan queue:work --sleep=3
```

- worker を起動していない間は、通知もメールも届きません（ジョブは `jobs` テーブルに残り、起動すると順に送られます）
- 一時的な失敗（メールサーバーの瞬断など）は、10 秒 → 60 秒と間隔を空けて最大 3 回まで自動でリトライします
- 3 回とも失敗したジョブは `failed_jobs` テーブルに記録されます。原因を直したあと、次のコマンドで確認・再投入できます

```bash
sail artisan queue:failed           # 失敗したジョブの一覧
sail artisan queue:retry all        # すべて再投入（ID を指定すると 1 件だけ）
sail artisan queue:forget {id}      # 再投入せずに削除
```

- アプリのコードを変更したら、worker を再起動してください（`Ctrl+C` で止めて再実行、または `sail artisan queue:restart`）。起動中の worker は古いコードのまま動き続けます

### 9. 動作確認

http://localhost:8000 にアクセスし、下記の[ログインアカウント](#ログインアカウント)でログインできればセットアップ完了です。

## 開発環境 URL

| 用途 | URL |
|---|---|
| アプリケーション | http://localhost:8000 |
| phpMyAdmin（DB 確認） | http://localhost:8080 |
| Mailpit（メール確認） | http://localhost:8025 |

アプリケーションが送信するメール（招待メールなど）はすべて Mailpit に届きます。実際のメールは送信されません。メールはキュー経由で送るので、[キュー worker](#8-キュー-worker-の起動) を起動しておく必要があります。

## ログインアカウント

`migrate:fresh --seed` 後、以下の固定アカウントが使えます（パスワードはすべて `password`）。

| ロール | メールアドレス | 備考 |
|---|---|---|
| 管理者 | admin@certify-lms.test | 全機能にアクセス可能 |
| コーチ | coach@certify-lms.test | IT 系資格の担当 |
| コーチ | coach2@certify-lms.test | ビジネス系資格の担当 |
| 受講生 | student@certify-lms.test | 受講中の資格・学習履歴・面談などのデモデータ付き |

このほか、ライフサイクル（招待中 / 受講中 / 卒業 / 退会）を網羅したデモユーザーが投入されます。

> 本サービスは**招待制**です。公開の会員登録画面はありません。新規ユーザーを作るには、管理者でログイン → ユーザー管理から招待 → Mailpit で招待メールの URL を開く → オンボーディング登録、という流れになります。

## テスト

```bash
sail artisan test                  # 全テスト実行
sail artisan test --filter=Xxx    # クラス名・メソッド名で絞り込み
```

## コード整形

Laravel Pint を使用しています。コミット前に実行してください。

```bash
sail bin pint --dirty    # 変更ファイルのみ整形
sail bin pint --test     # 整形漏れの確認（CI 相当のチェック）
```

## 使用技術

- PHP 8.5 / Laravel 10
- MySQL 8.4
- Laravel Fortify（認証）/ Laravel Sanctum（API 認証）
- Blade + Tailwind CSS + Vite（JavaScript は素の JS、フレームワーク不使用）
- PHPUnit / Laravel Pint
- league/commonmark（教材本文の Markdown レンダリング）
- Pusher（チャットのリアルタイム配信）
- Docker（Laravel Sail）

## 環境変数

`.env.example` をコピーするだけで、すべての機能がローカルで動作します（メールは Mailpit に配信されます）。

- `PUSHER_*` — チャットのリアルタイム配信に使用します。有効にする場合は Pusher のキーを取得して設定し、`BROADCAST_DRIVER=pusher` に変更してください。未設定（既定の `BROADCAST_DRIVER=log`）でもメッセージの送受信自体は動作し、相手画面へのリアルタイム反映のみ行われません
- `QUEUE_CONNECTION` — 通知・メールを送るキューの接続先です（既定 `database`。DB の `jobs` テーブルを使い、worker が送信します）。`sync` にするとキューを使わず、リクエストの中でその場で送信します（worker は不要になりますが、送信が終わるまで画面が応答しません）
- `GOOGLE_CLIENT_ID` / `GOOGLE_CLIENT_SECRET` / `GOOGLE_REDIRECT_URI` — コーチの Google カレンダー連携に使用します。未設定でも、Google カレンダー連携以外の機能（面談の予約・キャンセルを含む）は動作します。有効にする場合は、次の手順で OAuth クライアントを作成して設定してください
  1. [Google Cloud Console](https://console.cloud.google.com/) でプロジェクトを作成し、「API とサービス」→「ライブラリ」で **Google Calendar API** を有効にする
  2. OAuth 同意画面を作成する（ユーザーの種類は「外部」、公開ステータスは「テスト」のままでよい）。連携に使う Google アカウントを**テストユーザー**に追加する
  3. 「認証情報」→「OAuth クライアント ID」を作成する。アプリケーションの種類は「ウェブ アプリケーション」、承認済みのリダイレクト URI に `GOOGLE_REDIRECT_URI` と同じ値（既定は `${APP_URL}/settings/google-calendar/callback`。ローカルでは `http://localhost:8000/settings/google-calendar/callback`）を登録する
  4. 表示されたクライアント ID とクライアント シークレットを `.env` の `GOOGLE_CLIENT_ID` / `GOOGLE_CLIENT_SECRET` に設定する（シークレットはコミットしない）

  連携の動きと運用上の注意:
  - 連携済のコーチが Google カレンダーで予定を持つ時刻は、受講生の予約画面の空き枠から外れます。予約が成立するとコーチのプライマリカレンダーに予定を登録し、キャンセルされると削除します
  - Google との通信に失敗したときは、連携していないときと同じ動き（LMS の予約だけで空き枠を判定し、予約・キャンセルはそのまま成立）に切り替え、`storage/logs` に warning を残します
  - 初期データでは、コーチ花子（`coach2@certify-lms.test`）が連携済（本物ではないトークンのため、Google への問い合わせは失敗してフォールバックします）、コーチ太郎（`coach@certify-lms.test`）が未連携です
  - **トークン（`google_calendar_credentials` テーブルの access_token / refresh_token）は暗号化せずに保存しています。本番運用では、Eloquent の `encrypted` キャストなどで暗号化して保存することを推奨します**
- `DASHBOARD_ADMIN_CACHE_TTL` — 管理者ダッシュボードの集計（全体 KPI・資格別修了率）をキャッシュする秒数です（既定 600 秒）。受講状態が変わったとき（受講登録・合格・不合格・再開など）は期限を待たずに破棄され、次の表示で集計し直します

新しい環境変数やセットアップ手順を追加した場合は、`.env.example` と本 README に追記し、チームの誰でも環境を再現できる状態を保ってください。
