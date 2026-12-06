<?php

declare(strict_types=1);

/**
 * ダッシュボード関連の設定。
 *
 * 管理者ダッシュボードの全体 KPI と資格別修了率は全 enrollment を走査する重い集計なので、
 * FetchAdminDashboardAction がキャッシュし、受講状態の遷移(EnrollmentStatusChangeService)で破棄する。
 */
return [
    // 全体 KPI(learning / passed / failed 件数 + 資格別内訳)のキャッシュキー
    'admin_kpi_cache_key' => 'dashboard:admin:kpi',

    // 資格別修了率のキャッシュキー
    'admin_completion_rate_cache_key' => 'dashboard:admin:completion_rate',

    // 上記 2 つのキャッシュの有効期間(秒)。受講状態の遷移では期限を待たずに破棄される
    'admin_cache_ttl' => (int) env('DASHBOARD_ADMIN_CACHE_TTL', 600),
];
